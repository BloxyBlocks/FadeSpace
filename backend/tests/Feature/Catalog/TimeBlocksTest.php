<?php

declare(strict_types=1);

beforeEach(function (): void {
    $this->tenant = createTenant([
        'domain' => 'bloqueos.fadespace.test',
        'subscription_plan' => 'pro_barbershop',
    ]);

    $this->admin = createTenantUser($this->tenant, [
        'phone' => '+573000000401',
        'email' => 'admin@bloqueos.test',
        'role' => 'admin',
        'commission_type' => null,
        'commission_rate' => null,
    ]);

    $this->barber = createTenantUser($this->tenant, [
        'name' => 'Barbero Bloqueos',
        'phone' => '+573000000402',
        'role' => 'barber',
        'commission_type' => 'percentage',
        'commission_rate' => '40.00',
    ]);

    $this->token = $this->loginAsStaff($this->tenant->domain, '+573000000401');

    $this->adminRequest = fn () => $this->withTenantHost($this->tenant->domain)->withToken($this->token);
});

it('crea, lista y elimina un bloqueo en UTC', function (): void {
    $created = ($this->adminRequest)()->postJson(
        '/api/v1/admin/barbers/'.$this->barber->id.'/time-blocks',
        [
            'starts_at' => '2026-12-10T10:00:00-05:00',
            'ends_at' => '2026-12-10T11:00:00-05:00',
            'reason' => 'lunch',
        ],
    );

    $created->assertCreated()
        ->assertJsonPath('data.starts_at', '2026-12-10T15:00:00+00:00')
        ->assertJsonPath('data.ends_at', '2026-12-10T16:00:00+00:00')
        ->assertJsonPath('data.reason', 'lunch')
        ->assertJsonPath('data.created_by', (int) $this->admin->id);

    $blockId = (int) $created->json('data.id');

    $this->assertDatabaseHas('time_blocks', [
        'tenant_id' => $this->tenant->id,
        'barber_id' => $this->barber->id,
        'starts_at' => '2026-12-10 15:00:00',
        'ends_at' => '2026-12-10 16:00:00',
        'reason' => 'lunch',
    ]);

    ($this->adminRequest)()->getJson('/api/v1/admin/barbers/'.$this->barber->id.'/time-blocks')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    ($this->adminRequest)()->deleteJson(
        '/api/v1/admin/barbers/'.$this->barber->id.'/time-blocks/'.$blockId,
    )->assertNoContent();

    $this->assertDatabaseMissing('time_blocks', ['id' => $blockId]);
    $this->assertDatabaseHas('audit_logs', [
        'tenant_id' => $this->tenant->id,
        'action' => 'time_block.created',
    ]);
});

it('rechaza bloqueos traslapados', function (): void {
    ($this->adminRequest)()->postJson('/api/v1/admin/barbers/'.$this->barber->id.'/time-blocks', [
        'starts_at' => '2026-12-10T10:00:00Z',
        'ends_at' => '2026-12-10T11:00:00Z',
        'reason' => 'personal',
    ])->assertCreated();

    ($this->adminRequest)()->postJson('/api/v1/admin/barbers/'.$this->barber->id.'/time-blocks', [
        'starts_at' => '2026-12-10T10:30:00Z',
        'ends_at' => '2026-12-10T11:30:00Z',
        'reason' => 'other',
    ])->assertStatus(409)
        ->assertJsonPath('code', 'TIME_BLOCK_OVERLAP');
});

it('valida fechas, orden y motivo del bloqueo', function (): void {
    ($this->adminRequest)()->postJson('/api/v1/admin/barbers/'.$this->barber->id.'/time-blocks', [
        'starts_at' => '2026-12-10T11:00:00Z',
        'ends_at' => '2026-12-10T10:00:00Z',
        'reason' => 'lunch',
    ])->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_ERROR');

    ($this->adminRequest)()->postJson('/api/v1/admin/barbers/'.$this->barber->id.'/time-blocks', [
        'starts_at' => '2026-12-10T10:00:00Z',
        'ends_at' => '2026-12-10T11:00:00Z',
        'reason' => 'fiesta',
    ])->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_ERROR');
});

it('filtra bloqueos por rango de fechas', function (): void {
    foreach ([
        ['2026-12-10T10:00:00Z', '2026-12-10T11:00:00Z'],
        ['2026-12-12T10:00:00Z', '2026-12-12T11:00:00Z'],
    ] as [$start, $end]) {
        ($this->adminRequest)()->postJson('/api/v1/admin/barbers/'.$this->barber->id.'/time-blocks', [
            'starts_at' => $start,
            'ends_at' => $end,
            'reason' => 'vacation',
        ])->assertCreated();
    }

    ($this->adminRequest)()->getJson(
        '/api/v1/admin/barbers/'.$this->barber->id.'/time-blocks'
        .'?from=2026-12-09T00:00:00Z&to=2026-12-11T00:00:00Z',
    )->assertOk()
        ->assertJsonCount(1, 'data');
});

it('no permite borrar un bloqueo de otro barbero', function (): void {
    $otherBarber = createTenantUser($this->tenant, [
        'name' => 'Otro Barbero',
        'phone' => '+573000000403',
        'role' => 'barber',
        'commission_type' => 'percentage',
        'commission_rate' => '40.00',
    ]);

    $created = ($this->adminRequest)()->postJson(
        '/api/v1/admin/barbers/'.$otherBarber->id.'/time-blocks',
        [
            'starts_at' => '2026-12-10T10:00:00Z',
            'ends_at' => '2026-12-10T11:00:00Z',
            'reason' => 'other',
        ],
    )->assertCreated();

    ($this->adminRequest)()->deleteJson(
        '/api/v1/admin/barbers/'.$this->barber->id.'/time-blocks/'.(int) $created->json('data.id'),
    )->assertNotFound()
        ->assertJsonPath('code', 'TIME_BLOCK_NOT_FOUND');
});

it('no permite gestionar bloqueos de un barbero de otro tenant', function (): void {
    $other = createTenant(['domain' => 'otro-bloqueos.fadespace.test']);

    $foreign = createTenantUser($other, [
        'name' => 'Ajeno',
        'phone' => '+573000000404',
        'role' => 'barber',
        'commission_type' => 'percentage',
        'commission_rate' => '40.00',
    ]);

    ($this->adminRequest)()->postJson('/api/v1/admin/barbers/'.$foreign->id.'/time-blocks', [
        'starts_at' => '2026-12-10T10:00:00Z',
        'ends_at' => '2026-12-10T11:00:00Z',
        'reason' => 'other',
    ])->assertNotFound()
        ->assertJsonPath('code', 'STAFF_NOT_FOUND');
});

it('impide que un barbero cree bloqueos', function (): void {
    $token = $this->loginAsStaff($this->tenant->domain, '+573000000402');

    $this->withTenantHost($this->tenant->domain)
        ->withToken($token)
        ->postJson('/api/v1/admin/barbers/'.$this->barber->id.'/time-blocks', [
            'starts_at' => '2026-12-10T10:00:00Z',
            'ends_at' => '2026-12-10T11:00:00Z',
            'reason' => 'lunch',
        ])
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');
});
