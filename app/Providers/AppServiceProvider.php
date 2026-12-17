<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Settings::class);
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();
        Password::defaults(fn () => Password::min(12)->letters()->mixedCase()->numbers());
        // Setiap nama izin langsung dapat dipakai pada @can dan middleware can:.
        foreach (array_keys(config('vfa.permissions')) as $permission) {
            Gate::define($permission, fn (User $user) => $user->is_active && $user->hasPermission($permission));
        }
        RateLimiter::for('verify', fn (Request $r) => Limit::perMinute(20)->by($r->ip()));
        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(120)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('assistant', fn (Request $r) => Limit::perMinute(15)->by($r->user()->id));
    }
}
