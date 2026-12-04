<?php

namespace App\Jobs;

use App\Ai\AiException;
use App\Ai\QualityReview;
use App\Jobs\Concerns\ThrottlesAi;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/** One page of a bulk AI quality review: one AI call per job, throttled to the provider's per-minute limit. */
class ReviewPageQuality implements ShouldQueue
{
    use Queueable, ThrottlesAi;

    public int $timeout = 55;

    public function __construct(public int $projectId, public string $url, public ?int $userId = null) {}

    public function handle(): void
    {
        $project = Project::find($this->projectId);
        if ($project === null) {
            return;
        }
        try {
            $result = QualityReview::review($project, $this->url, $this->userId ? User::find($this->userId) : null, throwWhenRateLimited: true);
        } catch (AiException) {
            $this->releaseRateLimited();

            return;
        }
        if (is_string($result)) {
            Log::info('AI quality review skipped', ['url' => $this->url, 'reason' => $result]);
        }
    }
}
