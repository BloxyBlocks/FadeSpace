<?php

declare(strict_types=1);

use App\Infrastructure\Persistence\Eloquent\Models\User;

beforeEach(function (): void {
    $this->tenant = createTenant([
        'domain' => 'barbers.fadespace.test',
        'subscription_plan' => 'pro_barbershop',
    ]);

    createTenantUser($this->tenant, [
        'phone' => '+573000000001',
        'email' => 'admin@barbers.test',
        'role' => 'admin',
        'commission_type' => null,
        'commission_rate' => null,
    ]);

    $login = $this->withTenantHost($this->tenant->domain)->postJson('/api/v1/auth/login', [
        'phone' => '+573000000001',
        'password' => 'password',
        'device_name' => 'phpunit',
    ]);
    $login->assertCreated();
    $this->token = (string) $login->json('access_token');

    $this->adminRequest = fn () => $this->withTenantHost($this->tenant->domain)->withToken($this->token);
});

it('crea un barbero con comisión normalizada', function (): void {
    $response = ($this->adminRequest)()->postJson('/api/v1/admin/barbers', [
        'name' => 'Andrés',
        'phone' => '3001112233',
        'email' => 'andres@barbers.test',
        'password' => 'ClaveSegura123',
        'commission_type' => 'percentage',
        'commission_rate' => '40',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.name', 'Andrés')
        ->assertJsonPath('data.phone', '+573001112233')
        ->assertJsonPath('data.role', 'barber')
        ->assertJsonPath('data.commission_type', 'percentage')
        ->assertJsonPath('data.commission_rate', '40.00');

    $this->assertDatabaseHas('users', [
        'tenant_id' => $this->tenant->id,
        'phone' => '+573001112233',
        'role' => 'barber',
        'commission_type' => 'percentage',
        'commission_rate' => 40.00,
    ]);

    $this->assertDatabaseHas('audit_logs', [
        'tenant_id' => $this->tenant->id,
        'action' => 'staff.created',
    ]);
});

it('ignora cualquier tenant_id enviado por el cliente', function (): void {
    $other = createTenant(['domain' => 'ajeno.fadespace.test']);

    ($this->adminRequest)()->postJson('/api/v1/admin/barbers', [
        'tenant_id' => $other->id,
        'name' => 'Inyectado',
        'phone' => '+573001112244',
        'password' => 'ClaveSegura123',
        'commission_type' => 'fixed_service',
        'commission_rate' => '8000',
    ])->assertCreated();

    $barber = User::query()->where('phone', '+573001112244')->firstOrFail();

    expect($barber->tenant_id)->toBe($this->tenant->id);
});

it('rechaza teléfonos duplicados dentro del tenant', function (): void {
    $payload = [
        'name' => 'Repetido',
        'phone' => '+573001112255',
        'password' => 'ClaveSegura123',
        'commission_type' => 'percentage',
        'commission_rate' => 30,
    ];

    ($this->adminRequest)()->postJson('/api/v1/admin/barbers', $payload)->assertCreated();
    ($this->adminRequest)()->postJson('/api/v1/admin/barbers', $payload)
        ->assertStatus(409)
        ->assertJsonPath('code', 'DUPLICATE_STAFF_PHONE');
});

it('actualiza la comisión del barbero', function (): void {
    $created = ($this->adminRequest)()->postJson('/api/v1/admin/barbers', [
        'name' => 'Comisión',
        'phone' => '+573001112266',
        'password' => 'ClaveSegura123',
        'commission_type' => 'percentage',
        'commission_rate' => 35,
    ])->assertCreated();

    $id = (int) $created->json('data.id');

    ($this->adminRequest)()->patchJson('/api/v1/admin/barbers/'.$id, [
        'commission_type' => 'fixed_service',
        'commission_rate' => '8000.5',
    ])->assertOk()
        ->assertJsonPath('data.commission_type', 'fixed_service')
        ->assertJsonPath('data.commission_rate', '8000.50');
});

it('respeta el límite de un barbero del plan free_chair', function (): void {
    $free = createTenant([
        'domain' => 'free.fadespace.test',
        'subscription_plan' => 'free_chair',
    ]);

    createTenantUser($free, [
        'phone' => '+573000000009',
        'email' => 'admin@free.test',
        'role' => 'admin',
        'commission_type' => null,
        'commission_rate' => null,
    ]);

    $login = $this->withTenantHost($free->domain)->postJson('/api/v1/auth/login', [
        'phone' => '+573000000009',
        'password' => 'password',
    ])->assertCreated();

    $request = $this->withTenantHost($free->domain)
        ->withToken((string) $login->json('access_token'));

    $request->postJson('/api/v1/admin/barbers', [
        'name' => 'Primero',
        'phone' => '+573001112277',
        'password' => 'ClaveSegura123',
        'commission_type' => 'percentage',
        'commission_rate' => 40,
    ])->assertCreated();

    $request->postJson('/api/v1/admin/barbers', [
        'name' => 'Segundo',
        'phone' => '+573001112288',
        'password' => 'ClaveSegura123',
        'commission_type' => 'percentage',
        'commission_rate' => 40,
    ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'PLAN_LIMIT_REACHED');
});

it('desactiva con reasignación y vuelve a activar', function (): void {
    $first = ($this->adminRequest)()->postJson('/api/v1/admin/barbers', [
        'name' => 'Uno',
        'phone' => '+573001112299',
        'password' => 'ClaveSegura123',
        'commission_type' => 'percentage',
        'commission_rate' => 40,
    ])->assertCreated();

    $second = ($this->adminRequest)()->postJson('/api/v1/admin/barbers', [
        'name' => 'Dos',
        'phone' => '+573001113300',
        'password' => 'ClaveSegura123',
        'commission_type' => 'percentage',
        'commission_rate' => 40,
    ])->assertCreated();

    $firstId = (int) $first->json('data.id');
    $secondId = (int) $second->json('data.id');

    ($this->adminRequest)()->postJson('/api/v1/admin/barbers/'.$firstId.'/deactivate', [
        'reassign_to' => $secondId,
    ])->assertOk()->assertJsonPath('data.is_active', false);

    ($this->adminRequest)()->getJson('/api/v1/admin/barbers')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    ($this->adminRequest)()->getJson('/api/v1/admin/barbers?include_inactive=1')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    ($this->adminRequest)()->postJson('/api/v1/admin/barbers/'.$firstId.'/activate')
        ->assertOk()
        ->assertJsonPath('data.is_active', true);
});

it('no permite acceder a un barbero de otro tenant', function (): void {
    $other = createTenant(['domain' => 'ajeno.fadespace.test']);
    $foreign = createTenantUser($other, ['name' => 'Ajeno']);

    $response = ($this->adminRequest)()->getJson('/api/v1/admin/barbers/'.$foreign->id);

    $response->assertNotFound()
        ->assertJsonPath('code', 'STAFF_NOT_FOUND');
});
