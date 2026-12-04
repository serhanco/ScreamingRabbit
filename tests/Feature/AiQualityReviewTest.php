<?php

namespace Tests\Feature;

use App\Ai\AiException;
use App\Ai\Driver;
use App\Ai\QualityReview;
use App\Filament\Resources\Projects\Pages\ProjectAiQuality;
use App\Jobs\ReviewPageQuality;
use App\Models\AiRequest;
use App\Models\AiReview;
use App\Models\Crawl;
use App\Models\CrawlPage;
use App\Models\Project;
use App\Models\Setting;
use App\Models\User;
use App\Reports\CrawlReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class AiQualityReviewTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $admin;

    private Crawl $crawl;

    private array $prompts = [];

    private string|AiException $reply = '';

    private const URL = 'https://klinik.com/implant/';

    private const HTML = <<<'HTML'
        <html><head><title>Implant</title><script type="application/ld+json">{"@type":"MedicalClinic","name":"Klinik"}</script></head>
        <body><nav>Menü Ana sayfa</nav><main><h1>Diş implantı tedavisi</h1><h2>İmplant ne kadar sürer?</h2>
        <p>İmplant tedavisi genellikle üç ile altı ay sürer.</p><img src="/wp-content/uploads/implant-vida.jpg" alt="resim"></main>
        <footer>Telif hakkı</footer></body></html>
        HTML;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']);
        $this->project = Project::factory()->create(['base_url' => 'https://klinik.com']);
        $this->crawl = Crawl::create(['project_id' => $this->project->id, 'status' => 'completed', 'settings' => [], 'finished_at' => now()]);
        CrawlPage::create(['crawl_id' => $this->crawl->id, 'url' => self::URL, 'url_hash' => sha1(self::URL), 'state' => 'done', 'status_code' => 200, 'content_type' => 'text/html',
            'title' => 'Implant', 'h1' => 'Diş implantı tedavisi', 'word_count' => 300, 'schema_types' => 'MedicalClinic']);
        DB::table('gsc_queries')->insert(['project_id' => $this->project->id, 'page_hash' => sha1(self::URL), 'page' => self::URL, 'query' => 'implant kaç ayda biter', 'clicks' => 3, 'impressions' => 900, 'position' => 7.2]);
        Http::fake(['klinik.com/*' => Http::response(self::HTML)]);

        Setting::put('ai_key_anthropic', 'sk-test');
        $test = $this;
        $this->app->instance('ai.driver.anthropic', new class($test) implements Driver
        {
            public function __construct(private AiQualityReviewTest $test) {}

            public function complete(string $model, string $system, string $prompt, int $maxTokens, string $tier, array $images = []): array
            {
                return $this->test->answer($prompt);
            }
        });
    }

    public function answer(string $prompt): array
    {
        $this->prompts[] = $prompt;
        if ($this->reply instanceof AiException) {
            throw $this->reply;
        }

        return ['text' => $this->reply, 'input_tokens' => 2000, 'output_tokens' => 400, 'model' => 'claude-haiku-5-5'];
    }

    private function goodReply(): string
    {
        return "```json\n".json_encode(['score' => 62, 'summary' => 'Kısa ama doğrudan cevap veriyor.', 'findings' => [
            ['area' => 'alt_text', 'severity' => 'low', 'problem' => 'Görselin alt metni "resim".', 'why' => 'Ekran okuyucular için anlamsız.', 'suggestion' => 'Örnek: "Titanyum implant vidası".'],
            ['area' => 'title_meta', 'severity' => 'high', 'problem' => 'Başlık tek kelime.', 'why' => 'Sorgu "implant kaç ayda biter" başlıkta yok.', 'suggestion' => 'Diş İmplantı Tedavisi Ne Kadar Sürer? | Klinik'],
            ['area' => 'bilinmeyen', 'severity' => 'çok', 'problem' => 'İçerik 300 kelime.', 'why' => '', 'suggestion' => 'Aşamaları ekleyin.'],
            ['area' => 'content', 'severity' => 'low', 'problem' => ''],
        ]])."\n```";
    }

    public function test_the_review_sees_the_page_and_its_queries_and_is_saved_sorted(): void
    {
        $this->reply = $this->goodReply();

        $review = QualityReview::review($this->project, self::URL, $this->admin);

        $this->assertInstanceOf(AiReview::class, $review);
        $prompt = $this->prompts[0];
        $this->assertStringContainsString('implant kaç ayda biter | 3 | 900 | 7.2', $prompt);
        $this->assertStringContainsString('H2: İmplant ne kadar sürer?', $prompt);
        $this->assertStringContainsString('İmplant tedavisi genellikle üç ile altı ay sürer.', $prompt);
        $this->assertStringContainsString('implant-vida.jpg | resim', $prompt);
        $this->assertStringContainsString('"@type":"MedicalClinic"', $prompt);
        $this->assertStringNotContainsString('Menü Ana sayfa', $prompt, 'navigation is left out');
        $this->assertSame(62, $review->score);
        $this->assertSame(['high', 'medium', 'low'], array_column($review->findings, 'severity'), 'empty findings dropped, unknown values normalized, most severe first');
        $this->assertSame('content', $review->findings[1]['area']);
        $this->assertFalse($review->in_report);

        // A new review replaces the page's earlier one.
        QualityReview::review($this->project, self::URL, $this->admin);
        $this->assertSame(1, AiReview::count());
    }

    public function test_bad_answers_errors_and_other_sites_are_explained(): void
    {
        $this->reply = 'Bu sayfa harika.';
        $this->assertSame('AI cevabı okunamadı; tekrar deneyin.', QualityReview::review($this->project, self::URL));
        $this->assertSame('unusable', AiRequest::sole()->status);

        $this->reply = new AiException('Anthropic: API anahtarı geçersiz.');
        $this->assertSame('Anthropic: API anahtarı geçersiz.', QualityReview::review($this->project, self::URL));

        $this->assertSame('Adres bu projenin sitesinde olmalı.', QualityReview::review($this->project, 'https://baska.com/'));
        $this->assertSame(0, AiReview::count());
    }

    public function test_bulk_reviews_most_seen_pages_first_and_skips_recent_ones(): void
    {
        $other = 'https://klinik.com/dolgu/';
        CrawlPage::create(['crawl_id' => $this->crawl->id, 'url' => $other, 'url_hash' => sha1($other), 'state' => 'done', 'status_code' => 200, 'content_type' => 'text/html']);
        DB::table('gsc_page_days')->insert(['project_id' => $this->project->id, 'day' => now()->subDays(2)->toDateString(), 'page' => $other, 'page_hash' => sha1($other),
            'clicks' => 5, 'impressions' => 4000, 'position' => 4]);
        $this->assertSame([$other, self::URL], QualityReview::candidates($this->project, 10));

        $this->reply = $this->goodReply();
        QualityReview::review($this->project, $other);
        $this->assertSame([self::URL], QualityReview::candidates($this->project, 10));

        Queue::fake();
        Livewire::actingAs($this->admin)->test(ProjectAiQuality::class, ['record' => $this->project->id])
            ->callAction('bulk', ['count' => 5])
            ->assertNotified('1 sayfa sıraya alındı');
        Queue::assertPushed(ReviewPageQuality::class, fn (ReviewPageQuality $job) => $job->url === self::URL);
    }

    public function test_the_page_reviews_one_url_and_ticked_reviews_reach_the_client_report(): void
    {
        $this->reply = $this->goodReply();
        Livewire::actingAs($this->admin)->test(ProjectAiQuality::class, ['record' => $this->project->id])
            ->callAction('review', ['url' => self::URL])
            ->assertHasNoActionErrors()
            ->assertSee('Diş İmplantı Tedavisi Ne Kadar Sürer? | Klinik');

        $this->assertStringNotContainsString('uzman yorumu', (new CrawlReport($this->crawl))->html());

        $review = AiReview::sole();
        Livewire::actingAs($this->admin)->test(ProjectAiQuality::class, ['record' => $this->project->id])
            ->callAction('toggleReport', [], ['review' => $review->id]);
        $this->assertTrue($review->fresh()->in_report);

        $html = (new CrawlReport($this->crawl))->html();
        $this->assertStringContainsString('Sayfa kalitesi: uzman yorumu', $html);
        $this->assertStringContainsString('Başlık tek kelime.', $html);
    }

    public function test_a_rate_limited_job_is_released_for_later(): void
    {
        $this->reply = new AiException('Gemini istek sınırına takıldı.', rateLimited: true);
        $this->expectException(AiException::class);
        QualityReview::review($this->project, self::URL, throwWhenRateLimited: true);
    }
}
