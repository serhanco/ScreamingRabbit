<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\WpChange;
use App\Tasks\ImpactMeter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WpChangeImpactTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_applied_title_change_gets_its_28_day_search_impact(): void
    {
        $project = Project::factory()->create();
        $url = 'https://klinik.com/implant/';
        $applied = now()->subDays(40)->startOfDay();
        $change = WpChange::create(['project_id' => $project->id, 'url' => $url, 'field' => 'title', 'before' => 'Eski', 'after' => 'Yeni', 'status' => 'applied', 'applied_at' => $applied]);
        WpChange::create(['project_id' => $project->id, 'url' => $url, 'field' => 'title', 'before' => 'a', 'after' => 'b', 'status' => 'proposed']);
        foreach ([[-10, 2, 200], [10, 6, 200]] as [$offset, $clicks, $impressions]) {
            DB::table('gsc_page_days')->insert(['project_id' => $project->id, 'day' => $applied->copy()->addDays($offset)->toDateString(), 'page' => $url, 'page_hash' => sha1($url),
                'clicks' => $clicks, 'impressions' => $impressions, 'position' => 5]);
        }
        DB::table('gsc_page_days')->insert(['project_id' => $project->id, 'day' => now()->subDays(2)->toDateString(), 'page' => 'x', 'page_hash' => sha1('x'), 'clicks' => 0, 'impressions' => 0, 'position' => 0]);

        $this->assertSame(1, ImpactMeter::run($project));

        $this->assertSame('Tıklama 2 → 6 (+%200) · CTR %1 → %3', ImpactMeter::label($change->fresh()->impact));
        $this->assertSame(0, ImpactMeter::run($project), 'measured once');
    }
}
