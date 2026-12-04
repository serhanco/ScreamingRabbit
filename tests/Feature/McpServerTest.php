<?php

namespace Tests\Feature;

use App\Filament\Pages\McpConnection;
use App\Mcp\ScreamingRabbitServer;
use App\Mcp\Tools\CrawlIssuesTool;
use App\Mcp\Tools\ListProjectsTool;
use App\Mcp\Tools\ProjectOverviewTool;
use App\Mcp\Tools\StartCrawlTool;
use App\Models\Crawl;
use App\Models\CrawlPage;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class McpServerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_personal_key_opens_the_endpoint_and_shows_only_the_users_projects(): void
    {
        $admin = User::factory()->create(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']);
        $page = Livewire::actingAs($admin)->test(McpConnection::class)->callAction('makeToken');
        $token = $page->get('token');
        $this->assertStringStartsWith('sr_', $token);
        $this->assertSame(hash('sha256', $token), $admin->fresh()->mcp_token);

        $call = fn (?string $key, array $body) => $this->withHeaders(array_filter(['Authorization' => $key ? 'Bearer '.$key : null, 'Accept' => 'application/json, text/event-stream']))
            ->postJson('/mcp', $body);
        $call(null, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertStatus(401);
        $call('sr_wrong', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertStatus(401);

        Project::factory()->create(['name' => 'Klinik', 'base_url' => 'https://klinik.com']);
        $response = $call($token, ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'list-projects-tool', 'arguments' => []]]);
        $response->assertOk();
        $this->assertStringContainsString('klinik.com', $response->getContent());
        $this->assertNotNull($admin->fresh()->mcp_token_used_at);

        Livewire::actingAs($admin)->test(McpConnection::class)->callAction('revoke');
        $call($token, ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list'])->assertStatus(401);
    }

    public function test_tools_read_crawl_data_and_respect_project_access(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create(['is_primary' => false, 'role' => 'viewer']);
        $project = Project::factory()->create(['base_url' => 'https://klinik.com']);
        $crawl = Crawl::create(['project_id' => $project->id, 'status' => 'completed', 'settings' => [], 'finished_at' => now(), 'health_score' => 71]);
        $page = CrawlPage::create(['crawl_id' => $crawl->id, 'url' => 'https://klinik.com/a/', 'url_hash' => sha1('https://klinik.com/a/'), 'state' => 'done', 'status_code' => 200, 'content_type' => 'text/html']);
        DB::table('crawl_issues')->insert(['crawl_id' => $crawl->id, 'page_id' => $page->id, 'rule' => 'title_missing', 'severity' => 'high']);

        ScreamingRabbitServer::actingAs($admin)->tool(ProjectOverviewTool::class, ['project_id' => $project->id])
            ->assertOk()->assertSee('"health_score":71')->assertSee('title_missing');
        ScreamingRabbitServer::actingAs($admin)->tool(CrawlIssuesTool::class, ['project_id' => $project->id, 'rule' => 'title_missing'])
            ->assertOk()->assertSee('klinik.com');

        ScreamingRabbitServer::actingAs($member)->tool(ListProjectsTool::class)->assertOk()->assertDontSee('klinik.com');
        ScreamingRabbitServer::actingAs($member)->tool(ProjectOverviewTool::class, ['project_id' => $project->id])->assertHasErrors();
        ScreamingRabbitServer::actingAs($member)->tool(StartCrawlTool::class, ['project_id' => $project->id])->assertHasErrors();
    }
}
