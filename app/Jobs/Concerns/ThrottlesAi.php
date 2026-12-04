<?php

namespace App\Jobs\Concerns;

use Illuminate\Queue\Middleware\RateLimited;

/**
 * For queued jobs that make one AI call each. Free provider tiers allow only a few requests a minute (Gemini's free
 * tier is about 10 per minute per project), so these jobs share the "ai" limiter (AppServiceProvider, default 8 a
 * minute) and wait their turn instead of failing. A job whose call still gets "too many requests" calls
 * releaseRateLimited() and is tried again a few minutes later, for up to 3 hours.
 */
trait ThrottlesAi
{
    /** Unlimited attempts (waiting for the limiter counts as one); retryUntil() and $maxExceptions end the job. */
    public int $tries = 0;

    /** A real error (not a wait) fails the job at once. */
    public int $maxExceptions = 1;

    public function middleware(): array
    {
        return [new RateLimited('ai')];
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addHours(3);
    }

    /** Puts the job back on the queue after a "too many requests" answer: 1, 2, 4 … up to 15 minutes later. */
    protected function releaseRateLimited(): void
    {
        $this->release(min(60 * 2 ** max(0, $this->attempts() - 1), 900));
    }
}
