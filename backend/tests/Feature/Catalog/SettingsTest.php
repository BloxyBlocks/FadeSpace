<?php

declare(strict_types=1);

use App\Domain\Tenancy\TenantSettings;

beforeEach(function (): void {
    $this->tenant = createTenant([
        'domain' => 'config.fadespace.test',
        'subscription_plan' => 'pro_barbershop',
    ]);

    createTenantUser($this->tenant, [
        'phone' => '+573000000201',
        'email' => 'admin@config.test',
        'role' => 'admin',
        'commission_type' => null,
        'commission_rate' => null,
    ]);

    $this->token = $this->loginAsStaff($this->tenant->domain, '+573000000201');

    $this->adminRequest = fn () => $this->withTenantHost($this->tenant->domain)->withToken($this->token);
});

it('devuelve la configuración del tenant con horarios y marca', function (): void {
    ($this->adminRequest)()->getJson('/api/v1/admin/settings')
        ->assertOk()
        ->assertJsonPath('data.timezone', 'America/Bogota')
        ->assertJsonPath('data.slot_grid_minutes', 15)
        ->assertJsonPath('data.business_hours.0.is_open', false)
        ->assertJsonPath('data.business_hours.1.opens_at', '09:00')
        ->assertJsonPath('data.brand.primary_color', '#0F172A');
});

it('actualiza la configuración e invalida la caché del dominio', function (): void {
    ($this->adminRequest)()->getJson('/api/v1/admin/settings')->assertOk();

    $businessHours = TenantSettings::defaults()->toArray()['business_hours'];
    $businessHours[1]['opens_at'] = '10:00';
    $businessHours[1]['closes_at'] = '18:00';

    ($this->adminRequest)()->patchJson('/api/v1/admin/settings', [
        'timezone' => 'America/Lima',
        'slot_grid_minutes' => 20,
        'min_advance_minutes' => 45,
        'max_advance_days' => 45,
        'cancel_window_minutes' => 120,
        'grace_minutes' => 20,
        'payment_methods' => ['cash', 'nequi'],
        'business_hours' => $businessHours,
        'brand' => ['primary_color' => '#112233'],
    ])->assertOk()
        ->assertJsonPath('data.timezone', 'America/Lima')
        ->assertJsonPath('data.slot_grid_minutes', 20)
        ->assertJsonPath('data.cancel_window_minutes', 120)
        ->assertJsonPath('data.business_hours.1.opens_at', '10:00')
        ->assertJsonPath('data.brand.primary_color', '#112233')
        ->assertJsonPath('data.brand.secondary_color', '#F97316');

    // La siguiente petición debe resolver el tenant desde la base de datos:
    // si no se invalidara `tenant:domain:{domain}` vería la configuración vieja.
    ($this->adminRequest)()->getJson('/api/v1/admin/settings')
        ->assertOk()
        ->assertJsonPath('data.timezone', 'America/Lima')
        ->assertJsonPath('data.slot_grid_minutes', 20);

    $this->assertDatabaseHas('audit_logs', [
        'tenant_id' => $this->tenant->id,
        'action' => 'settings.updated',
    ]);
});

it('rechaza un horario de atención inválido', function (): void {
    $businessHours = TenantSettings::defaults()->toArray()['business_hours'];
    $businessHours[1]['opens_at'] = '20:00';
    $businessHours[1]['closes_at'] = '08:00';

    ($this->adminRequest)()->patchJson('/api/v1/admin/settings', [
        'business_hours' => $businessHours,
    ])->assertStatus(422)
        ->assertJsonPath('code', 'INVALID_TENANT_SETTINGS');
});

it('rechaza métodos de pago y zonas horarias inválidas', function (): void {
    ($this->adminRequest)()->patchJson('/api/v1/admin/settings', [
        'payment_methods' => ['bitcoin'],
    ])->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_ERROR');

    ($this->adminRequest)()->patchJson('/api/v1/admin/settings', [
        'timezone' => 'Marte/Olympus',
    ])->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_ERROR');
});

it('impide que un barbero cambie la configuración', function (): void {
    createTenantUser($this->tenant, [
        'name' => 'Barbero',
        'phone' => '+573000000202',
        'role' => 'barber',
        'commission_type' => 'percentage',
        'commission_rate' => '40.00',
    ]);

    $token = $this->loginAsStaff($this->tenant->domain, '+573000000202');

    $this->withTenantHost($this->tenant->domain)
        ->withToken($token)
        ->patchJson('/api/v1/admin/settings', ['timezone' => 'America/Lima'])
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');
});
