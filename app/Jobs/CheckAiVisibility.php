<?php

namespace App\Jobs;

use App\Ai\AiException;
use App\Ai\Visibility;
use App\Jobs\Concerns\ThrottlesAi;
use App\Models\AiQuery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Asks one engine one watched question (one AI call), throttled to the provider's per-minute limit. */
class CheckAiVisibility implements ShouldQueue
{
    use Queueable, ThrottlesAi;

    public int $timeout = 55;

    public function __construct(public int $queryId, public string $engine) {}

    public function handle(): void
    {
        $query = AiQuery::with('project')->find($this->queryId);
        if ($query === null || ! $query->active || $query->project === null) {
            return;
        }
        try {
            Visibility::check($query, $this->engine, throwWhenRateLimited: true);
        } catch (AiException) {
            $this->releaseRateLimited();
        }
    }
}
