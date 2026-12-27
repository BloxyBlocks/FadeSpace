<?php

declare(strict_types=1);

namespace App\Infrastructure\Tenancy;

use App\Application\Tenancy\Ports\TenantStore;
use App\Domain\Tenancy\PlanGate;
use Illuminate\Support\ServiceProvider;

final class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
        $this->app->singleton(PlanGate::class);
        $this->app->bind(TenantStore::class, EloquentTenantStore::class);
    }
}
