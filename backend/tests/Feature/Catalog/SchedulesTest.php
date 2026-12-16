<?php

declare(strict_types=1);

beforeEach(function (): void {
    $this->tenant = createTenant([
        'domain' => 'horarios.fadespace.test',
        'subscription_plan' => 'pro_barbershop',
    ]);

    createTenantUser($this->tenant, [
        'phone' => '+573000000301',
        'email' => 'admin@horarios.test',
        'role' => 'admin',
        'commission_type' => null,
        'commission_rate' => null,
    ]);

    $this->barber = createTenantUser($this->tenant, [
        'name' => 'Barbero Horario',
        'phone' => '+573000000302',
        'role' => 'barber',
        'commission_type' => 'percentage',
        'commission_rate' => '40.00',
    ]);

    $this->token = $this->loginAsStaff($this->tenant->domain, '+573000000301');

    $this->adminRequest = fn () => $this->withTenantHost($this->tenant->domain)->withToken($this->token);
});

it('reemplaza y consulta el horario semanal del barbero', function (): void {
    $payload = [
        'schedules' => [
            ['weekday' => 1, 'start_time' => '09:00', 'end_time' => '13:00'],
            ['weekday' => 1, 'start_time' => '14:00', 'end_time' => '19:00'],
            ['weekday' => 2, 'start_time' => '09:00', 'end_time' => '19:00'],
        ],
    ];

    ($this->adminRequest)()->putJson(
        '/api/v1/admin/barbers/'.$this->barber->id.'/schedules',
        $payload,
    )->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.weekday', 1)
        ->assertJsonPath('data.0.start_time', '09:00');

    ($this->adminRequest)()->getJson('/api/v1/admin/barbers/'.$this->barber->id.'/schedules')
        ->assertOk()
        ->assertJsonCount(3, 'data');

    $this->assertDatabaseHas('barber_schedules', [
        'tenant_id' => $this->tenant->id,
        'barber_id' => $this->barber->id,
        'weekday' => 1,
    ]);

    $this->assertDatabaseHas('audit_logs', [
        'tenant_id' => $this->tenant->id,
        'action' => 'schedule.updated',
    ]);
});

it('rechaza franjas que se traslapan el mismo día', function (): void {
    ($this->adminRequest)()->putJson('/api/v1/admin/barbers/'.$this->barber->id.'/schedules', [
        'schedules' => [
            ['weekday' => 1, 'start_time' => '09:00', 'end_time' => '13:00'],
            ['weekday' => 1, 'start_time' => '12:00', 'end_time' => '15:00'],
        ],
    ])->assertStatus(422)
        ->assertJsonPath('code', 'SCHEDULE_OVERLAP');
});

it('rechaza horarios fuera del horario de atención del tenant', function (): void {
    ($this->adminRequest)()->putJson('/api/v1/admin/barbers/'.$this->barber->id.'/schedules', [
        'schedules' => [
            ['weekday' => 0, 'start_time' => '09:00', 'end_time' => '13:00'],
        ],
    ])->assertStatus(422)
        ->assertJsonPath('code', 'SCHEDULE_OUTSIDE_BUSINESS_HOURS');

    ($this->adminRequest)()->putJson('/api/v1/admin/barbers/'.$this->barber->id.'/schedules', [
        'schedules' => [
            ['weekday' => 1, 'start_time' => '08:00', 'end_time' => '12:00'],
        ],
    ])->assertStatus(422)
        ->assertJsonPath('code', 'SCHEDULE_OUTSIDE_BUSINESS_HOURS');
});

it('permite vaciar el horario semanal', function (): void {
    ($this->adminRequest)()->putJson('/api/v1/admin/barbers/'.$this->barber->id.'/schedules', [
        'schedules' => [
            ['weekday' => 1, 'start_time' => '09:00', 'end_time' => '13:00'],
        ],
    ])->assertOk();

    ($this->adminRequest)()->deleteJson('/api/v1/admin/barbers/'.$this->barber->id.'/schedules')
        ->assertNoContent();

    $this->assertDatabaseCount('barber_schedules', 0);
});

it('no permite gestionar horarios de un barbero de otro tenant', function (): void {
    $other = createTenant(['domain' => 'otro-horarios.fadespace.test']);

    $foreign = createTenantUser($other, [
        'name' => 'Ajeno',
        'phone' => '+573000000303',
        'role' => 'barber',
        'commission_type' => 'percentage',
        'commission_rate' => '40.00',
    ]);

    ($this->adminRequest)()->putJson('/api/v1/admin/barbers/'.$foreign->id.'/schedules', [
        'schedules' => [
            ['weekday' => 1, 'start_time' => '09:00', 'end_time' => '13:00'],
        ],
    ])->assertNotFound()
        ->assertJsonPath('code', 'STAFF_NOT_FOUND');
});

it('impide que un barbero edite horarios', function (): void {
    $token = $this->loginAsStaff($this->tenant->domain, '+573000000302');

    $this->withTenantHost($this->tenant->domain)
        ->withToken($token)
        ->putJson('/api/v1/admin/barbers/'.$this->barber->id.'/schedules', [
            'schedules' => [
                ['weekday' => 1, 'start_time' => '09:00', 'end_time' => '13:00'],
            ],
        ])
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');
});
