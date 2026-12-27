<?php

declare(strict_types=1);

use App\Infrastructure\Observability\RequestContext;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use App\Infrastructure\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

it('resuelve el tenant por el dominio y lo propaga al contexto', function (): void {
    $tenant = createTenant(['domain' => 'alfa.fadespace.test']);
    createTenantUser($tenant, [
        'role' => 'admin',
        'commission_type' => null,
        'commission_rate' => null,
        'phone' => '+573000000001',
    ]);

    $this->withTenantHost('alfa.fadespace.test')
        ->postJson('/api/v1/auth/login', [
            'phone' => '+573000000001',
            'password' => 'incorrecta',
        ])
        ->assertUnauthorized()
        ->assertJsonPath('code', 'INVALID_CREDENTIALS');

    expect(app(TenantContext::class)->id()?->value())->toBe($tenant->id)
        ->and(app(RequestContext::class)->tenantId())->toBe($tenant->id);
});

it('responde 404 para un dominio sin tenant', function (): void {
    $this->withTenantHost('noexiste.fadespace.test')
        ->postJson('/api/v1/auth/login', [
            'phone' => '+573000000001',
            'password' => 'password',
        ])
        ->assertNotFound()
        ->assertJsonPath('code', 'TENANT_NOT_FOUND');
});

it('bloquea un tenant suspendido', function (): void {
    $tenant = createTenant([
        'domain' => 'suspendido.fadespace.test',
        'status' => App\Domain\Tenancy\TenantStatus::Suspended->value,
    ]);

    $this->withTenantHost($tenant->domain)
        ->postJson('/api/v1/auth/login', [
            'phone' => '+573000000001',
            'password' => 'password',
        ])
        ->assertForbidden()
        ->assertJsonPath('code', 'TENANT_SUSPENDED');
});

it('ignora cabeceras del cliente que intentan cambiar el tenant', function (): void {
    $alpha = createTenant(['domain' => 'alfa.fadespace.test']);
    $beta = createTenant(['domain' => 'beta.fadespace.test']);

    createTenantUser($alpha, [
        'role' => 'admin',
        'commission_type' => null,
        'commission_rate' => null,
        'email' => 'admin@alfa.test',
        'phone' => '+573000000001',
    ]);

    $this->withTenantHost('alfa.fadespace.test')
        ->withHeader('X-Tenant-Id', $beta->id)
        ->postJson('/api/v1/auth/login', [
            'phone' => '+573000000001',
            'password' => 'password',
        ])
        ->assertCreated()
        ->assertJsonPath('tenant.id', $alpha->id);
});

it('cachea la resolución dominio -> tenant durante el TTL', function (): void {
    $tenant = createTenant(['domain' => 'cache.fadespace.test']);
    createTenantUser($tenant, [
        'role' => 'admin',
        'commission_type' => null,
        'commission_rate' => null,
        'email' => 'admin@cache.test',
        'phone' => '+573000000001',
    ]);

    $payload = ['phone' => '+573000000001', 'password' => 'password'];

    $this->withTenantHost('cache.fadespace.test')
        ->postJson('/api/v1/auth/login', $payload)
        ->assertCreated();

    DB::table('tenants')->where('id', $tenant->id)->update(['domain' => 'movido.fadespace.test']);

    $this->withTenantHost('cache.fadespace.test')
        ->postJson('/api/v1/auth/login', $payload)
        ->assertCreated();

    Cache::flush();

    $this->withTenantHost('cache.fadespace.test')
        ->postJson('/api/v1/auth/login', $payload)
        ->assertNotFound();
});

it('no resuelve tenants sin dominio válido', function (): void {
    $this->withTenantHost('localhost')
        ->postJson('/api/v1/auth/login', [
            'phone' => '+573000000001',
            'password' => 'password',
        ])
        ->assertNotFound()
        ->assertJsonPath('code', 'TENANT_NOT_FOUND');

    expect(User::query()->withoutGlobalScopes()->count())->toBe(0);
});
