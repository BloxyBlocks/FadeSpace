<?php

declare(strict_types=1);

namespace App\Infrastructure\Identity;

use App\Application\Identity\Ports\AccessTokenIssuer;
use App\Application\Identity\Ports\FutureAppointmentReassigner;
use App\Application\Identity\Ports\PasswordHasher;
use App\Application\Identity\Ports\StaffStore;
use App\Http\Policies\StaffPolicy;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

final class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(StaffStore::class, EloquentStaffStore::class);
        $this->app->bind(PasswordHasher::class, LaravelPasswordHasher::class);
        $this->app->bind(AccessTokenIssuer::class, SanctumAccessTokenIssuer::class);
        $this->app->bind(FutureAppointmentReassigner::class, NullFutureAppointmentReassigner::class);
    }

    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(TenantAwarePersonalAccessToken::class);

        Gate::policy(User::class, StaffPolicy::class);

        RateLimiter::for('staff-login', function (Request $request): Limit {
            $tenant = $request->attributes->get('tenant_id');
            $phone = $request->input('phone');

            $key = sprintf(
                '%s|%s|%s',
                is_string($tenant) ? $tenant : 'unknown',
                (string) $request->ip(),
                is_string($phone) ? strtolower(trim($phone)) : '',
            );

            return Limit::perMinute(5)->by($key);
        });
    }
}
