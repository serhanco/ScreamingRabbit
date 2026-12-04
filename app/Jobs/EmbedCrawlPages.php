<?php

namespace App\Jobs;

use App\Ai\AiException;
use App\Ai\Semantic;
use App\Jobs\Concerns\ThrottlesAi;
use App\Models\Crawl;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** One embedding request (up to 100 pages) of a semantic analysis; queues the next one, then builds the clusters. */
class EmbedCrawlPages implements ShouldQueue
{
    use Queueable, ThrottlesAi;

    public int $timeout = 55;

    public function __construct(public int $crawlId) {}

    public function handle(): void
    {
        $crawl = Crawl::find($this->crawlId);
        if ($crawl === null || $crawl->semantic_state !== 'running') {
            return;
        }
        try {
            $count = Semantic::embedNext($crawl);
        } catch (AiException $e) {
            if ($e->rateLimited) {
                $this->releaseRateLimited();

                return;
            }
            $crawl->update(['semantic_state' => 'error', 'semantic' => ['error' => $e->getMessage()]]);

            return;
        }
        $count > 0 ? self::dispatch($this->crawlId) : Semantic::analyse($crawl);
    }
}
