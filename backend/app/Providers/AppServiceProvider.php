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
        // Login and password-reset attempts per IP (account lockout protects each account on top).
        RateLimiter::for('login', fn (Request $request) => Limit::perMinutes(15, config('management.login_attempts_per_15_minutes'))
            ->by($request->ip())
            ->response(fn () => response()->json(['error' => 'Too many login attempts. Try again later.'], 429)));
    }
}
