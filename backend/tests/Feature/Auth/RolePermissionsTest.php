<?php

declare(strict_types=1);

beforeEach(function (): void {
    $this->tenant = createTenant([
        'domain' => 'roles.fadespace.test',
        'subscription_plan' => 'pro_barbershop',
    ]);

    $this->admin = createTenantUser($this->tenant, [
        'phone' => '+573000000001',
        'email' => 'admin@roles.test',
        'role' => 'admin',
        'commission_type' => null,
        'commission_rate' => null,
    ]);

    $this->barber = createTenantUser($this->tenant, [
        'phone' => '+573000000002',
        'name' => 'Barbero',
    ]);

    $this->tokenFor = function (string $phone): string {
        $response = $this->withTenantHost($this->tenant->domain)->postJson('/api/v1/auth/login', [
            'phone' => $phone,
            'password' => 'password',
            'device_name' => 'phpunit',
        ]);
        $response->assertCreated();

        return (string) $response->json('access_token');
    };
});

it('permite al administrador gestionar barberos', function (): void {
    $token = ($this->tokenFor)('+573000000001');

    $this->withTenantHost($this->tenant->domain)
        ->withToken($token)
        ->getJson('/api/v1/admin/barbers')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('impide que un barbero vea o modifique la plantilla', function (): void {
    $token = ($this->tokenFor)('+573000000002');

    $this->withTenantHost($this->tenant->domain)
        ->withToken($token)
        ->getJson('/api/v1/admin/barbers')
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');

    $this->withTenantHost($this->tenant->domain)
        ->withToken($token)
        ->postJson('/api/v1/admin/barbers', [
            'name' => 'Intruso',
            'phone' => '+573001112233',
            'password' => 'ClaveSegura123',
            'commission_type' => 'percentage',
            'commission_rate' => 40,
        ])
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');
});

it('permite al barbero consultar su propio perfil', function (): void {
    $token = ($this->tokenFor)('+573000000002');

    $this->withTenantHost($this->tenant->domain)
        ->withToken($token)
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('staff.role', 'barber');
});

it('corta el acceso cuando el usuario es desactivado', function (): void {
    $adminToken = ($this->tokenFor)('+573000000001');
    $barberToken = ($this->tokenFor)('+573000000002');

    $this->withTenantHost($this->tenant->domain)
        ->withToken($adminToken)
        ->postJson('/api/v1/admin/barbers/'.$this->barber->id.'/deactivate')
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    $this->withTenantHost($this->tenant->domain)
        ->withToken($barberToken)
        ->getJson('/api/v1/auth/me')
        ->assertForbidden()
        ->assertJsonPath('code', 'STAFF_INACTIVE');
});
