<?php

namespace App\Providers;

use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Reading;
use App\Models\Sensor;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Policies\TenantResourcePolicy;
use App\Support\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TenantContext::class);
    }

    public function boot(): void
    {
        foreach ([Sensor::class, Reading::class, AlertRule::class, Alert::class, WebhookEndpoint::class, WebhookDelivery::class] as $model) {
            Gate::policy($model, TenantResourcePolicy::class);
        }

        // Tenant-level (not model-level) abilities
        Gate::define('manage-tenant', fn ($user) => app(TenantContext::class)->isOwner());
        Gate::define('view-tenant', fn ($user) => app(TenantContext::class)->role() !== null);

        // Defence in depth: a worker never starts a job with a leftover tenant context.
        Queue::looping(fn () => app(TenantContext::class)->clear());

        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(config('coldchain.rate_limits.api_per_minute'))
            ->by($r->user()?->id ?: $r->ip()));

        RateLimiter::for('login', fn (Request $r) => Limit::perMinute(5)->by(strtolower((string) $r->input('email')).'|'.$r->ip()));

        RateLimiter::for('readings', function (Request $r) {
            $key = $r->bearerToken() ?: $r->header('X-API-Key') ?: 'none';

            return [
                Limit::perMinute(config('coldchain.rate_limits.readings_per_minute'))->by('key:'.hash('sha256', $key)),
                Limit::perMinute(config('coldchain.rate_limits.readings_per_ip'))->by('ip:'.$r->ip()), // also slows key guessing
            ];
        });
    }
}
