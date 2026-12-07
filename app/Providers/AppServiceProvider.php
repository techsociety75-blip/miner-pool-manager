<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Pool changes: 10 per minute per user (and per IP as a second key).
        RateLimiter::for('pool-updates', fn (Request $request) => [
            Limit::perMinute(10)->by('user:'.$request->user()?->id),
            Limit::perMinute(30)->by('ip:'.$request->ip()),
        ]);

        // Brute-force protection: per email+IP, and per IP overall.
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(20)->by($request->ip()),
        ]);

        // A 6-digit code has 1,000,000 options: keep guessing very slow.
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)
            ->by(($request->session()->get('login.id') ?? $request->user()?->id ?? 'guest').'|'.$request->ip()));

        RateLimiter::for('register', fn (Request $request) => Limit::perHour(10)->by($request->ip()));

        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(5)->by('user:'.$request->user()?->id));
    }
}
