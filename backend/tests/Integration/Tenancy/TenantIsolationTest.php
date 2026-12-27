<?php

declare(strict_types=1);

use App\Domain\Tenancy\Exceptions\TenantNotResolved;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use App\Infrastructure\Tenancy\TenantCache;
use App\Infrastructure\Tenancy\TenantChannelAuthorizer;
use App\Infrastructure\Tenancy\TenantContext;
use Tests\Support\RecordingTenantJob;

beforeEach(function (): void {
    RecordingTenantJob::$seen = [];

    $this->alpha = createTenant(['domain' => 'alfa.fadespace.test']);
    $this->beta = createTenant(['domain' => 'beta.fadespace.test']);

    $this->alphaAdmin = createTenantUser($this->alpha, [
        'name' => 'Admin Alfa',
        'phone' => '+573000000001',
        'email' => 'admin@alfa.test',
        'role' => 'admin',
        'commission_type' => null,
        'commission_rate' => null,
    ]);

    $this->betaBarber = createTenantUser($this->beta, [
        'name' => 'Barbero Beta',
        'phone' => '+573000000002',
        'email' => 'barbero@beta.test',
    ]);

    app(TenantContext::class)->forget();
});

it('falla cerrado cuando una consulta no tiene tenant en contexto', function (): void {
    expect(fn () => User::query()->count())
        ->toThrow(TenantNotResolved::class);
});

it('aísla las lecturas Eloquent por tenant', function (): void {
    setTenantContext($this->alpha);
    expect(User::query()->pluck('id')->all())->toBe([$this->alphaAdmin->id]);

    setTenantContext($this->beta);
    expect(User::query()->pluck('id')->all())->toBe([$this->betaBarber->id]);
});

it('ignora un tenant_id explícito del cliente al escribir', function (): void {
    setTenantContext($this->alpha);

    $created = User::query()->create([
        'tenant_id' => $this->beta->id,
        'name' => 'Intruso',
        'phone' => '+573000000003',
        'password' => 'password',
        'role' => 'barber',
    ]);

    expect($created->tenant_id)->toBe($this->alpha->id)
        ->and(User::query()->withoutGlobalScopes()->whereKey($created->id)->value('tenant_id'))
        ->toBe($this->alpha->id);
});

it('no permite que un admin lea recursos de otro tenant por HTTP', function (): void {
    $login = $this->withTenantHost($this->alpha->domain)->postJson('/api/v1/auth/login', [
        'phone' => '+573000000001',
        'password' => 'password',
    ])->assertCreated();

    $this->withTenantHost($this->alpha->domain)
        ->withToken((string) $login->json('access_token'))
        ->getJson('/api/v1/admin/barbers/'.$this->betaBarber->id)
        ->assertNotFound()
        ->assertJsonPath('code', 'STAFF_NOT_FOUND');
});

it('rechaza un token de otro tenant por HTTP con 403', function (): void {
    $login = $this->withTenantHost($this->alpha->domain)->postJson('/api/v1/auth/login', [
        'phone' => '+573000000001',
        'password' => 'password',
    ])->assertCreated();

    $this->withTenantHost($this->beta->domain)
        ->withToken((string) $login->json('access_token'))
        ->getJson('/api/v1/auth/me')
        ->assertForbidden()
        ->assertJsonPath('code', 'TENANT_MISMATCH');
});

it('autentica una petición con el contexto limpio', function (): void {
    $login = $this->withTenantHost($this->alpha->domain)->postJson('/api/v1/auth/login', [
        'phone' => '+573000000001',
        'password' => 'password',
    ])->assertCreated();

    app(TenantContext::class)->forget();

    $this->withTenantHost($this->alpha->domain)
        ->withToken((string) $login->json('access_token'))
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('staff.id', $this->alphaAdmin->id);
});

it('prefija las claves de caché con el tenant', function (): void {
    $cache = app(TenantCache::class);

    setTenantContext($this->alpha);
    $cache->put('agenda', ['alfa']);
    expect($cache->key('agenda'))->toBe('t:'.$this->alpha->id.':agenda');

    setTenantContext($this->beta);
    expect($cache->get('agenda'))->toBeNull();

    $cache->put('agenda', ['beta']);
    expect($cache->get('agenda'))->toBe(['beta']);

    setTenantContext($this->alpha);
    expect($cache->get('agenda'))->toBe(['alfa']);
});

it('restaura y libera el contexto al ejecutar un job', function (): void {
    $job = new RecordingTenantJob($this->alpha->id);

    $job->handle(app(TenantContext::class));

    expect(RecordingTenantJob::$seen)->toBe([$this->alpha->id])
        ->and(app(TenantContext::class)->id())->toBeNull();
});

it('niega canales de broadcasting de otro tenant', function (): void {
    $authorizer = app(TenantChannelAuthorizer::class);

    expect($authorizer->canAccessTenant($this->alphaAdmin, $this->alpha->id))->toBeTrue()
        ->and($authorizer->canAccessAdmin($this->alphaAdmin, $this->alpha->id))->toBeTrue()
        ->and($authorizer->canAccessTenant($this->alphaAdmin, $this->beta->id))->toBeFalse()
        ->and($authorizer->canAccessQueue($this->alphaAdmin, $this->beta->id))->toBeFalse();

    setTenantContext($this->beta);

    expect($authorizer->canAccessBarber($this->betaBarber, $this->alpha->id, (int) $this->betaBarber->id))
        ->toBeFalse()
        ->and($authorizer->canAccessBarber($this->betaBarber, $this->beta->id, (int) $this->betaBarber->id))
        ->toBeTrue();
});
