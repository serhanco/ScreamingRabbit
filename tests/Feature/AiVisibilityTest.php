<?php

namespace Tests\Feature;

use App\Ai\AiException;
use App\Ai\Driver;
use App\Ai\Visibility;
use App\Filament\Resources\Projects\Pages\ProjectAiVisibility;
use App\Jobs\CheckAiVisibility;
use App\Models\AiQuery;
use App\Models\AiQueryCheck;
use App\Models\Project;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class AiVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $admin;

    public array $search = [];

    public string|AiException $reply = '';

    public array $prompts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']);
        $this->project = Project::factory()->create(['base_url' => 'https://www.klinik.com', 'gsc_property' => 'sc-domain:klinik.com',
            'ai_visibility' => ['brands' => ['Klinik Dent'], 'competitors' => ['rakip.com', 'https://www.diger.com/'], 'days' => 7]]);
        Setting::put('ai_key_gemini', 'g-test');
        Setting::put('ai_model_gemini_cheap', 'gemini-3.5-flash-lite');
        Setting::put('ai_model_gemini_strong', 'gemini-3.8-flash');
        Http::fake(['vertexaisearch.cloud.google.com/*' => Http::response('', 302, ['Location' => 'https://blog.klinik.com/implant'])]);

        $test = $this;
        $this->app->instance('ai.driver.gemini', new class($test) implements Driver
        {
            public function __construct(private AiVisibilityTest $test) {}

            public function complete(string $model, string $system, string $prompt, int $maxTokens, string $tier, array $images = []): array
            {
                $this->test->prompts[] = $system."\n".$prompt;
                if ($this->test->reply instanceof AiException) {
                    throw $this->test->reply;
                }

                return ['text' => $this->test->reply, 'input_tokens' => 10, 'output_tokens' => 10, 'model' => $model];
            }

            public function search(string $model, string $prompt): array
            {
                if ($this->test->reply instanceof AiException) {
                    throw $this->test->reply;
                }

                return $this->test->search + ['queries' => [], 'input_tokens' => 50, 'output_tokens' => 100, 'model' => $model];
            }
        });
    }

    public function test_a_grounded_answer_records_citation_position_brand_and_competitors(): void
    {
        $query = $this->project->aiQueries()->create(['query' => 'İstanbul en iyi implant kliniği']);
        $this->search = ['text' => 'Öne çıkanlar: Rakip Ağız ve Klinik Dent.', 'sources' => [
            ['uri' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/a', 'title' => 'rakip.com'],
            ['uri' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/b', 'title' => 'İmplant rehberi'],
            ['uri' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/c', 'title' => 'sozluk.com'],
        ]];

        $check = Visibility::check($query, 'google');

        $this->assertTrue($check->cited);
        $this->assertSame(2, $check->position, 'the second source redirects to blog.klinik.com');
        $this->assertTrue($check->mentioned);
        $this->assertSame(['rakip.com'], $check->competitors);
        $this->assertSame(['rakip.com', 'blog.klinik.com', 'sozluk.com'], array_column($check->sources, 'domain'));
        $this->assertNotNull($query->fresh()->checked_at);
        $this->assertSame('gemini-2.5-flash', $check->model);
    }

    public function test_the_model_engine_measures_mentions_and_errors_are_kept(): void
    {
        $query = $this->project->aiQueries()->create(['query' => 'implant kaç ayda biter']);
        $this->reply = 'Genelde 3-6 ay sürer. Detaylar için www.klinik.com sitesine bakabilirsiniz.';

        $check = Visibility::check($query, 'model');
        $this->assertTrue($check->mentioned);
        $this->assertTrue($check->cited, 'the domain in the answer counts as cited');
        $this->assertStringContainsString('Today is', $this->prompts[0]);

        $this->reply = new AiException('Gemini Google Search destekli cevabı reddetti.');
        $failed = Visibility::check($query, 'google');
        $this->assertSame('Gemini Google Search destekli cevabı reddetti.', $failed->error);

        $this->reply = new AiException('Sınır', rateLimited: true);
        $this->expectException(AiException::class);
        Visibility::check($query, 'google', throwWhenRateLimited: true);
    }

    public function test_due_questions_are_queued_per_engine_once_a_period(): void
    {
        Queue::fake();
        $new = $this->project->aiQueries()->create(['query' => 'a']);
        $this->project->aiQueries()->create(['query' => 'b', 'checked_at' => now()->subDays(2)]);
        $this->project->aiQueries()->create(['query' => 'c', 'active' => false]);

        $this->assertSame(1, Visibility::runDue());
        Queue::assertPushed(CheckAiVisibility::class, 2);
        Queue::assertPushed(CheckAiVisibility::class, fn ($job) => $job->queryId === $new->id && $job->engine === 'google');
        $this->assertSame(0, Visibility::runDue(), 'nothing is due until next week');
    }

    public function test_the_summary_compares_with_competitors_and_the_previous_period(): void
    {
        $a = $this->project->aiQueries()->create(['query' => 'a']);
        $b = $this->project->aiQueries()->create(['query' => 'b']);
        $make = fn (AiQuery $q, bool $cited, array $competitors, $when) => AiQueryCheck::create(['ai_query_id' => $q->id, 'project_id' => $this->project->id, 'engine' => 'google',
            'cited' => $cited, 'mentioned' => $cited, 'competitors' => $competitors, 'sources' => [['domain' => $cited ? 'klinik.com' : 'rakip.com', 'title' => '', 'uri' => '']], 'checked_at' => $when]);
        $make($a, false, ['rakip.com'], now()->subDays(8));
        $make($b, false, ['rakip.com'], now()->subDays(8));
        $make($a, true, [], now());
        $make($b, false, ['rakip.com'], now());

        $google = Visibility::summary($this->project)['engines']['google'];
        $this->assertSame([2, 1, 0], [$google['total'], $google['cited'], $google['cited_before']]);
        $this->assertSame(['rakip.com' => 1, 'diger.com' => 0], $google['competitors']);
        $this->assertSame(['klinik.com' => 1, 'rakip.com' => 1], $google['top_domains']);

        $crawl = \App\Models\Crawl::create(['project_id' => $this->project->id, 'status' => 'completed', 'settings' => [], 'finished_at' => now()]);
        $html = (new \App\Reports\CrawlReport($crawl))->html();
        $this->assertStringContainsString('Yapay zekâ cevaplarında siteniz', $html);
        $this->assertStringContainsString('1 (%50) · önceki %0', $html);
    }

    public function test_the_page_adds_questions_from_search_console_and_shows_results(): void
    {
        DB::table('gsc_queries')->insert([
            ['project_id' => $this->project->id, 'page_hash' => sha1('x'), 'page' => 'x', 'query' => 'implant', 'clicks' => 9, 'impressions' => 5000, 'position' => 3],
            ['project_id' => $this->project->id, 'page_hash' => sha1('x'), 'page' => 'x', 'query' => 'implant nasıl yapılır', 'clicks' => 1, 'impressions' => 100, 'position' => 8],
        ]);
        $this->assertSame(['implant nasıl yapılır', 'implant'], Visibility::suggestions($this->project));

        Livewire::actingAs($this->admin)->test(ProjectAiVisibility::class, ['record' => $this->project->id])
            ->callAction('suggest', ['queries' => ['implant nasıl yapılır']])
            ->assertNotified('1 soru eklendi')
            ->callAction('add', ['queries' => "implant nasıl yapılır\nEn iyi implant kliniği?"])
            ->assertNotified('1 soru eklendi');
        $this->assertSame(['implant nasıl yapılır', 'En iyi implant kliniği?'], AiQuery::orderBy('id')->pluck('query')->all());

        $this->search = ['text' => 'Klinik Dent önerilir.', 'sources' => [['uri' => 'https://x', 'title' => 'klinik.com']]];
        Visibility::check(AiQuery::first(), 'google');
        Livewire::actingAs($this->admin)->test(ProjectAiVisibility::class, ['record' => $this->project->id])
            ->assertSee('%100')
            ->assertSee('kaynak (#1)');
    }
}
