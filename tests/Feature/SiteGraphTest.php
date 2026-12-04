<?php

namespace Tests\Feature;

use App\Crawler\SiteGraph;
use App\Filament\Resources\Crawls\Pages\CrawlArchitecture;
use App\Models\Crawl;
use App\Models\CrawlPage;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class SiteGraphTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_graph_keeps_the_strongest_pages_their_links_and_a_url_tree(): void
    {
        $project = Project::factory()->create(['base_url' => 'https://klinik.com']);
        $crawl = Crawl::create(['project_id' => $project->id, 'status' => 'completed', 'settings' => [], 'finished_at' => now()]);
        $page = fn (string $path, int $score, int $status = 200) => CrawlPage::create(['crawl_id' => $crawl->id, 'url' => 'https://klinik.com'.$path, 'url_hash' => sha1('https://klinik.com'.$path),
            'state' => 'done', 'status_code' => $status, 'content_type' => 'text/html', 'link_score' => $score, 'depth' => substr_count($path, '/') - 1]);
        $home = $page('/', 100);
        $blog = $page('/blog/', 60);
        $post = $page('/blog/implant/', 30, 404);
        $page('/etiket/x/', 1);
        DB::table('crawl_links')->insert([
            ['crawl_id' => $crawl->id, 'from_page_id' => $home->id, 'to_hash' => $blog->url_hash],
            ['crawl_id' => $crawl->id, 'from_page_id' => $blog->id, 'to_hash' => $post->url_hash],
            ['crawl_id' => $crawl->id, 'from_page_id' => $blog->id, 'to_hash' => $blog->url_hash],
        ]);
        DB::table('crawl_issues')->insert(['crawl_id' => $crawl->id, 'page_id' => $post->id, 'rule' => 'broken', 'severity' => 'high']);

        $graph = SiteGraph::build($crawl, 3);

        $this->assertSame(['/', '/blog/', '/blog/implant/'], array_column($graph['nodes'], 'path'));
        $this->assertSame(4, $graph['total']);
        $this->assertSame([['source' => $home->id, 'target' => $blog->id], ['source' => $blog->id, 'target' => $post->id]], $graph['links'], 'self links are dropped');
        $this->assertSame(1, $graph['nodes'][2]['high']);
        $this->assertSame('blog', $graph['tree']['children'][0]['name']);
        $this->assertSame(404, $graph['tree']['children'][0]['children'][0]['page']['status']);

        Livewire::actingAs(User::factory()->create(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']))
            ->test(CrawlArchitecture::class, ['record' => $crawl->id])
            ->assertOk()->assertSee('Link grafiği');
    }
}
