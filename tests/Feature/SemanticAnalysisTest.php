<?php

namespace Tests\Feature;

use App\Filament\Resources\Crawls\Pages\ViewCrawl;
use App\Models\Crawl;
use App\Models\CrawlPage;
use App\Models\Project;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SemanticAnalysisTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_are_embedded_in_batches_and_grouped_into_topics(): void
    {
        Setting::put('ai_key_gemini', 'g');
        $project = Project::factory()->create(['base_url' => 'https://klinik.com']);
        $crawl = Crawl::create(['project_id' => $project->id, 'status' => 'completed', 'settings' => [], 'finished_at' => now()]);
        $titles = ['İmplant tedavisi', 'İmplant fiyatları', 'İmplant bakımı', 'İmplant ağrısı', 'Diş beyazlatma', 'Beyazlatma fiyatı', 'Beyazlatma sonrası', 'Kripto para yatırımı'];
        foreach ($titles as $i => $title) {
            CrawlPage::create(['crawl_id' => $crawl->id, 'url' => "https://klinik.com/{$i}/", 'url_hash' => sha1((string) $i), 'state' => 'done', 'status_code' => 200,
                'content_type' => 'text/html', 'title' => $title]);
        }
        // A fake embedder: implant pages point one way, whitening another, the crypto page somewhere else; two pages are the same topic.
        $calls = 0;
        $this->app->instance('ai.embedder', function (array $texts) use (&$calls) {
            $calls++;

            $map = ['İmplant tedavisi' => [1, 0, 0, 0], 'İmplant fiyatları' => [1, 0, 0, 0], 'İmplant bakımı' => [0.9, 0, 0, 0.44], 'İmplant ağrısı' => [0.9, 0.44, 0, 0],
                'Diş beyazlatma' => [0, 0, 1, 0], 'Beyazlatma fiyatı' => [0, 0.45, 1, 0], 'Beyazlatma sonrası' => [0, 0, 1, 0.45], 'Kripto para yatırımı' => [0, 1, 0, 0]];

            return array_map(fn (string $t) => $map[$t], $texts);
        });

        $user = User::factory()->create(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']);
        Livewire::actingAs($user)->test(ViewCrawl::class, ['record' => $crawl->id])->callAction('semantic');

        $crawl->refresh();
        $this->assertSame('done', $crawl->semantic_state);
        $this->assertSame(1, $calls, 'eight pages fit in one request');
        $s = $crawl->semantic;
        $this->assertSame(8, $s['pages']);
        $this->assertEquals([['a' => 'https://klinik.com/0/', 'b' => 'https://klinik.com/1/', 'similarity' => 1]], $s['duplicates']);
        $this->assertSame(['https://klinik.com/7/'], array_column($s['off_topic'], 'url'));
        $this->assertSame(2, count($s['clusters']));
        $this->assertStringContainsString('implant', $s['clusters'][0]['label']);

        Livewire::actingAs($user)->test(ViewCrawl::class, ['record' => $crawl->id])->assertSee('Aynı konuyu işleyen sayfalar (1)');
    }
}
