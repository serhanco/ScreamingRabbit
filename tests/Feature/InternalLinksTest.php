<?php

namespace Tests\Feature;

use App\Filament\Resources\Projects\Pages\ProjectInsights;
use App\Google\InternalLinks;
use App\Models\Crawl;
use App\Models\CrawlPage;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class InternalLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_about_the_topic_that_do_not_link_yet_are_suggested_as_sources(): void
    {
        $project = Project::factory()->create(['base_url' => 'https://klinik.com', 'gsc_property' => 'sc-domain:klinik.com']);
        $crawl = Crawl::create(['project_id' => $project->id, 'status' => 'completed', 'settings' => [], 'finished_at' => now()]);
        $page = fn (string $path, string $title, int $score = 10) => CrawlPage::create(['crawl_id' => $crawl->id, 'url' => 'https://klinik.com'.$path, 'url_hash' => sha1('https://klinik.com'.$path),
            'state' => 'done', 'status_code' => 200, 'content_type' => 'text/html', 'title' => $title, 'link_score' => $score]);
        $target = $page('/implant/', 'İmplant Tedavisi');
        $good = $page('/blog/implant-bakimi/', 'İmplant sonrası bakım ve tedavi süreci', 40);
        $linked = $page('/blog/implant-agri/', 'İmplant tedavisi ağrılı mı?');
        $page('/blog/dis-beyazlatma/', 'Diş beyazlatma');
        DB::table('crawl_links')->insert(['crawl_id' => $crawl->id, 'from_page_id' => $linked->id, 'to_hash' => $target->url_hash]);
        DB::table('gsc_queries')->insert([
            ['project_id' => $project->id, 'page_hash' => $target->url_hash, 'page' => $target->url, 'query' => 'implant tedavisi', 'clicks' => 3, 'impressions' => 700, 'position' => 9.4],
            ['project_id' => $project->id, 'page_hash' => $target->url_hash, 'page' => $target->url, 'query' => 'implant', 'clicks' => 50, 'impressions' => 9000, 'position' => 2.1],
        ]);

        $suggestions = InternalLinks::suggest($project);

        $this->assertCount(1, $suggestions);
        $this->assertSame('implant tedavisi', $suggestions[0]['query']);
        $this->assertSame([$good->url], array_column($suggestions[0]['sources'], 'url'), 'the page already linking and the off-topic page are left out');
        $this->assertSame(['implant', 'tedavisi'], InternalLinks::words('İMPLANT ve Tedavisi'));

        Livewire::actingAs(User::factory()->create(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']))
            ->test(ProjectInsights::class, ['record' => $project->id])
            ->assertSee('İç link önerileri (1)')
            ->assertSee($good->url);
    }
}
