<?php

namespace Tests\Feature;

use App\Google\Sheets;
use App\Jobs\ExportCrawlToSheets;
use App\Models\Crawl;
use App\Models\CrawlPage;
use App\Models\GoogleConnection;
use App\Models\Project;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SheetsExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_crawl_is_written_to_a_new_spreadsheet_in_steps(): void
    {
        Setting::put('google_client_id', 'c');
        Setting::put('google_client_secret', 's');
        $user = User::factory()->create();
        $project = Project::factory()->create(['name' => 'Klinik']);
        $crawl = Crawl::create(['project_id' => $project->id, 'status' => 'completed', 'settings' => [], 'finished_at' => now()]);
        $page = CrawlPage::create(['crawl_id' => $crawl->id, 'url' => 'https://k.com/=SUM(1)', 'url_hash' => sha1('x'), 'state' => 'done', 'status_code' => 200, 'in_sitemap' => true]);
        DB::table('crawl_issues')->insert(['crawl_id' => $crawl->id, 'page_id' => $page->id, 'rule' => 'title_missing', 'severity' => 'high']);

        $this->assertStringContainsString('Google Sheets izni', Sheets::start($crawl, $user), 'a connection made before the Sheets permission is not used');
        GoogleConnection::create(['user_id' => $user->id, 'email' => 'a@b.c', 'refresh_token' => 'r', 'scopes' => 'openid https://www.googleapis.com/auth/drive.file']);

        $appended = [];
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok']),
            'sheets.googleapis.com/v4/spreadsheets' => Http::response(['spreadsheetId' => 'abc', 'spreadsheetUrl' => 'https://docs.google.com/spreadsheets/d/abc/edit']),
            'sheets.googleapis.com/v4/spreadsheets/abc/*' => function (Request $request) use (&$appended) {
                $appended[] = [urldecode(parse_url($request->url(), PHP_URL_PATH)), $request['values']];

                return Http::response([]);
            },
        ]);

        $this->assertNull(Sheets::start($crawl, $user));

        $this->assertSame('done', $crawl->fresh()->sheet_state, 'the sync queue ran every step');
        $this->assertSame('https://docs.google.com/spreadsheets/d/abc/edit', $crawl->fresh()->sheet_url);
        $this->assertCount(2, $appended);
        $this->assertStringContainsString('Sayfalar!A1:append', $appended[0][0]);
        $this->assertSame('https://k.com/=SUM(1)', $appended[0][1][0][0]);
        $this->assertSame('Evet', $appended[0][1][0][4]);
        $this->assertStringContainsString('Sorunlar!A1:append', $appended[1][0]);
        $this->assertSame('Yüksek', $appended[1][1][0][0]);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'valueInputOption=RAW'));
    }

    public function test_auto_export_runs_after_a_crawl_when_switched_on(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $project = Project::factory()->create(['owner_id' => $user->id, 'crawl_settings' => ['sheets_auto' => true]]);
        GoogleConnection::create(['user_id' => $user->id, 'email' => 'a@b.c', 'refresh_token' => 'r', 'scopes' => 'drive.file']);
        $crawl = Crawl::create(['project_id' => $project->id, 'status' => 'completed', 'settings' => []]);
        $this->assertNull(Sheets::start($crawl));
        Queue::assertPushed(ExportCrawlToSheets::class);
    }
}
