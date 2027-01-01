<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('portal', fn (User $user) => $user->status === 'active'
            && $user->tokenCan('portal') && $user->tokenCan('role:'.$user->role)
            && $user->tokenCan('version:'.$user->session_version));
        Gate::define('view-assignment-directory', fn (User $user) => $user->role === 'admin');
        Gate::define('approve-students', fn (User $user) => $user->role === 'admin' && $user->status === 'active');
        RateLimiter::for('portal-api', fn ($r) => Limit::perMinute(60)->by($r->user()?->id ?? $r->ip()));
        RateLimiter::for('credentials', fn ($r) => Limit::perMinute(10)->by($r->ip()));
    }
}
