<?php

declare(strict_types=1);

use App\Domain\Shared\TenantId;
use App\Infrastructure\Persistence\Eloquent\Models\Tenant;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use App\Infrastructure\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Integration');

/**
 * @param  array<string, mixed>  $attributes
 */
function createTenant(array $attributes = []): Tenant
{
    return Tenant::factory()->create($attributes);
}

function setTenantContext(Tenant $tenant): void
{
    app(TenantContext::class)->set(TenantId::fromString($tenant->id));
}

/**
 * @param  array<string, mixed>  $attributes
 */
function createTenantUser(Tenant $tenant, array $attributes = []): User
{
    setTenantContext($tenant);

    return User::factory()->create($attributes);
}
