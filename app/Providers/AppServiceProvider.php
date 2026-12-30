<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        \Illuminate\Support\Facades\Gate::define("review-students", fn ($user) => $user->role === "admin" && $user->status === "active");
        \Illuminate\Support\Facades\Gate::define("manage-repairs", fn ($user) => $user->role === "admin" && $user->status === "active");
        RateLimiter::for('api', fn ($request) => Limit::perMinute(60)->by($request->user()?->id ?? $request->ip()));
    }
}
