<?php

declare(strict_types=1);

use App\Infrastructure\Persistence\Eloquent\Models\Service;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    $this->tenant = createTenant([
        'domain' => 'catalogo.fadespace.test',
        'subscription_plan' => 'pro_barbershop',
    ]);

    createTenantUser($this->tenant, [
        'phone' => '+573000000101',
        'email' => 'admin@catalogo.test',
        'role' => 'admin',
        'commission_type' => null,
        'commission_rate' => null,
    ]);

    $this->token = $this->loginAsStaff($this->tenant->domain, '+573000000101');

    $this->adminRequest = fn () => $this->withTenantHost($this->tenant->domain)->withToken($this->token);
});

it('crea un servicio con precio normalizado y buffer por defecto', function (): void {
    $response = ($this->adminRequest)()->postJson('/api/v1/admin/services', [
        'name' => 'Corte clásico',
        'price' => '25000',
        'duration_minutes' => 30,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.name', 'Corte clásico')
        ->assertJsonPath('data.price', '25000.00')
        ->assertJsonPath('data.duration_minutes', 30)
        ->assertJsonPath('data.buffer_minutes', 0)
        ->assertJsonPath('data.is_active', true);

    $this->assertDatabaseHas('services', [
        'tenant_id' => $this->tenant->id,
        'name' => 'Corte clásico',
        'price' => 25000.00,
        'duration_minutes' => 30,
    ]);

    $this->assertDatabaseHas('audit_logs', [
        'tenant_id' => $this->tenant->id,
        'action' => 'service.created',
    ]);
});

it('lista solo activos por defecto y permite incluir inactivos', function (): void {
    $created = ($this->adminRequest)()->postJson('/api/v1/admin/services', [
        'name' => 'Barba',
        'price' => 15000,
        'duration_minutes' => 20,
        'buffer_minutes' => 5,
    ])->assertCreated();

    $id = (int) $created->json('data.id');

    ($this->adminRequest)()->getJson('/api/v1/admin/services')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    ($this->adminRequest)()->postJson('/api/v1/admin/services/'.$id.'/deactivate')
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    ($this->adminRequest)()->getJson('/api/v1/admin/services')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    ($this->adminRequest)()->getJson('/api/v1/admin/services?include_inactive=1')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('actualiza un servicio existente', function (): void {
    $created = ($this->adminRequest)()->postJson('/api/v1/admin/services', [
        'name' => 'Corte',
        'price' => 20000,
        'duration_minutes' => 30,
    ])->assertCreated();

    $id = (int) $created->json('data.id');

    ($this->adminRequest)()->patchJson('/api/v1/admin/services/'.$id, [
        'name' => 'Corte premium',
        'price' => '28000.5',
        'duration_minutes' => 40,
        'buffer_minutes' => 10,
    ])->assertOk()
        ->assertJsonPath('data.name', 'Corte premium')
        ->assertJsonPath('data.price', '28000.50')
        ->assertJsonPath('data.duration_minutes', 40)
        ->assertJsonPath('data.buffer_minutes', 10);
});

it('rechaza nombres duplicados sin distinguir mayúsculas', function (): void {
    ($this->adminRequest)()->postJson('/api/v1/admin/services', [
        'name' => 'Corte',
        'price' => 20000,
        'duration_minutes' => 30,
    ])->assertCreated();

    ($this->adminRequest)()->postJson('/api/v1/admin/services', [
        'name' => 'corte',
        'price' => 21000,
        'duration_minutes' => 30,
    ])->assertStatus(409)
        ->assertJsonPath('code', 'DUPLICATE_SERVICE_NAME');
});

it('usa la caché t:{tenant}:catalog y la invalida al mutar', function (): void {
    ($this->adminRequest)()->postJson('/api/v1/admin/services', [
        'name' => 'Servicio A',
        'price' => 10000,
        'duration_minutes' => 20,
    ])->assertCreated();

    ($this->adminRequest)()->getJson('/api/v1/admin/services')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    expect(Cache::has('t:'.$this->tenant->id.':catalog'))->toBeTrue();

    setTenantContext($this->tenant);

    Service::query()->create([
        'name' => 'Servicio B',
        'price' => '12000.00',
        'duration_minutes' => 25,
        'buffer_minutes' => 0,
        'is_active' => true,
    ]);

    // La caché sigue sirviendo la lista anterior hasta la invalidación explícita.
    ($this->adminRequest)()->getJson('/api/v1/admin/services')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    ($this->adminRequest)()->postJson('/api/v1/admin/services', [
        'name' => 'Servicio C',
        'price' => 13000,
        'duration_minutes' => 25,
    ])->assertCreated();

    ($this->adminRequest)()->getJson('/api/v1/admin/services')
        ->assertOk()
        ->assertJsonCount(3, 'data');
});

it('no permite ver ni modificar servicios de otro tenant', function (): void {
    $other = createTenant(['domain' => 'otro-catalogo.fadespace.test']);

    setTenantContext($other);

    $foreign = Service::query()->create([
        'name' => 'Ajeno',
        'price' => '9000.00',
        'duration_minutes' => 15,
        'buffer_minutes' => 0,
        'is_active' => true,
    ]);

    ($this->adminRequest)()->getJson('/api/v1/admin/services')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    ($this->adminRequest)()->getJson('/api/v1/admin/services/'.$foreign->id)
        ->assertNotFound()
        ->assertJsonPath('code', 'SERVICE_NOT_FOUND');

    ($this->adminRequest)()->patchJson('/api/v1/admin/services/'.$foreign->id, [
        'name' => 'Hackeado',
    ])->assertNotFound()
        ->assertJsonPath('code', 'SERVICE_NOT_FOUND');
});

it('valida los datos del servicio', function (): void {
    ($this->adminRequest)()->postJson('/api/v1/admin/services', [
        'name' => '',
        'price' => -1,
        'duration_minutes' => 0,
    ])->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_ERROR');
});

it('impide que un barbero administre el catálogo', function (): void {
    createTenantUser($this->tenant, [
        'name' => 'Barbero',
        'phone' => '+573000000102',
        'role' => 'barber',
        'commission_type' => 'percentage',
        'commission_rate' => '40.00',
    ]);

    $token = $this->loginAsStaff($this->tenant->domain, '+573000000102');

    $this->withTenantHost($this->tenant->domain)
        ->withToken($token)
        ->postJson('/api/v1/admin/services', [
            'name' => 'No permitido',
            'price' => 10000,
            'duration_minutes' => 20,
        ])
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');
});
