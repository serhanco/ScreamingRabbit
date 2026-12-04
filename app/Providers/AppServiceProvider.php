<?php

namespace App\Providers;

use App\Models\Setting;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Queued AI jobs (App\Jobs\Concerns\ThrottlesAi) share this limit so free provider tiers are not exceeded.
        RateLimiter::for('ai', fn () => Limit::perMinute(max(1, (int) (Setting::get('ai_jobs_per_minute') ?: 8))));
    }
}
