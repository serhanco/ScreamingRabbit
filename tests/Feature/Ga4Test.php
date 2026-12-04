<?php

namespace Tests\Feature;

use App\Google\Analytics;
use App\Models\Crawl;
use App\Models\GoogleConnection;
use App\Models\Project;
use App\Models\Setting;
use App\Models\User;
use App\Reports\CrawlReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Ga4Test extends TestCase
{
    use RefreshDatabase;

    private function row(array $dims, array $metrics): array
    {
        return ['dimensionValues' => array_map(fn ($v) => ['value' => $v], $dims), 'metricValues' => array_map(fn ($v) => ['value' => (string) $v], $metrics)];
    }

    public function test_ai_sources_are_recognised(): void
    {
        $this->assertSame('chatgpt', Analytics::aiSource('chatgpt.com'));
        $this->assertSame('perplexity', Analytics::aiSource('www.perplexity.ai'));
        $this->assertSame('gemini', Analytics::aiSource('gemini.google.com'));
        $this->assertNull(Analytics::aiSource('google'));
        $this->assertNull(Analytics::aiSource('notchatgpt.com.tr'));
    }

    public function test_a_property_is_synced_and_summarised_with_ai_visits(): void
    {
        Setting::put('google_client_id', 'c');
        Setting::put('google_client_secret', 's');
        $user = User::factory()->create();
        GoogleConnection::create(['user_id' => $user->id, 'email' => 'a@b.c', 'refresh_token' => 'r']);
        $this->actingAs($user);
        $project = Project::factory()->create(['base_url' => 'https://www.klinik.com/']);
        $project->update(['ga4_property' => 'properties/42']);
        $this->assertSame($user->id, $project->fresh()->ga4_user_id, 'whoever picks the property links it');

        $recent = now()->subDays(3)->format('Ymd');
        $old = now()->subDays(40)->format('Ymd');
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok']),
            'analyticsdata.googleapis.com/*' => function (Request $request) use ($recent, $old) {
                $this->assertStringContainsString('properties/42:runReport', $request->url());

                return $request['dimensions'][0]['name'] === 'date'
                    ? Http::response(['rows' => [$this->row([$recent, 'google'], [100, 60, 4]), $this->row([$recent, 'chatgpt.com'], [7, 6, 2]), $this->row([$old, 'chatgpt.com'], [3, 1, 0])]])
                    : Http::response(['rows' => [$this->row(['/implant/', 'google'], [80, 50, 3]), $this->row(['/implant/', 'chatgpt.com'], [7, 6, 2]), $this->row(['(not set)', 'x'], [1, 0, 0])]]);
            },
        ]);

        Analytics::runAll();

        $project->refresh();
        $this->assertTrue($project->ga4_synced_on->isToday());
        $page = DB::table('ga4_pages')->sole();
        $this->assertSame(['https://www.klinik.com/implant/', 87, 7], [$page->page, (int) $page->sessions, (int) $page->ai_sessions]);
        $this->assertSame(sha1('https://www.klinik.com/implant/'), $page->page_hash);

        $summary = Analytics::summary($project);
        $this->assertSame([107, 6, 7, 3], [$summary['sessions'], $summary['key_events'], $summary['ai_sessions'], $summary['ai_sessions_before']]);
        $this->assertSame([['label' => 'ChatGPT', 'sessions' => 7, 'key_events' => 2]], $summary['ai_by_source']);

        $crawl = Crawl::create(['project_id' => $project->id, 'status' => 'completed', 'settings' => [], 'finished_at' => now()]);
        $this->assertStringContainsString('Yapay zekâ asistanlarından gelen ziyaret', (new CrawlReport($crawl))->html());

        Http::assertSentCount(3);
        Analytics::runAll();
        Http::assertSentCount(3, 'once a day');
    }

    public function test_a_missing_permission_is_explained(): void
    {
        Setting::put('google_client_id', 'c');
        Setting::put('google_client_secret', 's');
        $user = User::factory()->create();
        GoogleConnection::create(['user_id' => $user->id, 'email' => 'a@b.c', 'refresh_token' => 'r']);
        $this->actingAs($user);
        $project = Project::factory()->create();
        $project->update(['ga4_property' => 'properties/42']);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok']),
            'analyticsdata.googleapis.com/*' => Http::response(['error' => ['status' => 'PERMISSION_DENIED', 'message' => 'Request had insufficient authentication scopes.']], 403),
        ]);

        $this->assertFalse(Analytics::sync($project));
        $this->assertStringContainsString('Analytics izni yok', $project->fresh()->ga4_error);
    }
}
