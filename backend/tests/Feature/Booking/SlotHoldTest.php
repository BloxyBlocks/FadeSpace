<?php

declare(strict_types=1);

beforeEach(function (): void {
    $this->clock = freezeClock();

    $this->tenant = createBookingTenant('holds.fadespace.test');
    $this->barber = createBookingBarber($this->tenant);
    $this->service = createBookingService($this->tenant);
    scheduleBarber($this->tenant, $this->barber, 1, '09:00', '12:00');

    $this->session = str_repeat('a', 32);

    $this->createHold = function (array $overrides = []) {
        return $this->withTenantHost($this->tenant->domain)->postJson('/api/v1/public/holds', array_merge([
            'service_ids' => [$this->service->id],
            'barber_id' => $this->barber->id,
            'start' => '2026-12-07T09:00:00-05:00',
            'session_id' => $this->session,
        ], $overrides));
    };

    $this->availability = function () {
        return $this->withTenantHost($this->tenant->domain)
            ->getJson('/api/v1/public/availability?'.http_build_query([
                'service_ids' => [$this->service->id],
                'barber_id' => $this->barber->id,
                'date' => '2026-12-07',
            ]));
    };
});

it('crea un hold de 180 segundos y oculta la franja', function (): void {
    ($this->createHold)()
        ->assertCreated()
        ->assertJsonPath('data.barber_id', $this->barber->id)
        ->assertJsonPath('data.date', '2026-12-07')
        ->assertJsonPath('data.start', '2026-12-07T14:00:00+00:00')
        ->assertJsonPath('data.end', '2026-12-07T14:30:00+00:00')
        ->assertJsonPath('data.expires_at', '2026-12-01T00:03:00+00:00');

    $response = ($this->availability)()->assertOk();
    $starts = array_column($response->json('data.slots'), 'start');

    expect($starts)->not->toContain('2026-12-07T14:00:00+00:00')
        ->and($response->json('data.slots'))->toHaveCount(9);
});

it('rechaza la misma franja para otra sesión', function (): void {
    ($this->createHold)()->assertCreated();

    ($this->createHold)(['session_id' => str_repeat('b', 32)])
        ->assertStatus(409)
        ->assertJsonPath('code', 'SLOT_TAKEN');
});

it('reemplaza el hold previo de la misma sesión', function (): void {
    ($this->createHold)()->assertCreated();

    ($this->createHold)(['start' => '2026-12-07T09:30:00-05:00'])
        ->assertCreated()
        ->assertJsonPath('data.start', '2026-12-07T14:30:00+00:00');

    $response = ($this->availability)()->assertOk();
    $starts = array_column($response->json('data.slots'), 'start');

    expect($starts)->toContain('2026-12-07T14:00:00+00:00')
        ->and($starts)->not->toContain('2026-12-07T14:30:00+00:00');
});

it('libera la franja al cancelar el hold', function (): void {
    $holdId = (string) ($this->createHold)()->assertCreated()->json('data.id');

    $this->withTenantHost($this->tenant->domain)
        ->deleteJson('/api/v1/public/holds/'.$holdId.'?session_id='.$this->session)
        ->assertNoContent();

    $starts = array_column(($this->availability)()->assertOk()->json('data.slots'), 'start');
    expect($starts)->toContain('2026-12-07T14:00:00+00:00');

    $this->withTenantHost($this->tenant->domain)
        ->deleteJson('/api/v1/public/holds/'.$holdId.'?session_id='.$this->session)
        ->assertNotFound()
        ->assertJsonPath('code', 'HOLD_NOT_FOUND');
});

it('no libera un hold desde otra sesión', function (): void {
    $holdId = (string) ($this->createHold)()->assertCreated()->json('data.id');

    $this->withTenantHost($this->tenant->domain)
        ->deleteJson('/api/v1/public/holds/'.$holdId.'?session_id='.str_repeat('b', 32))
        ->assertNotFound()
        ->assertJsonPath('code', 'HOLD_NOT_FOUND');

    $starts = array_column(($this->availability)()->assertOk()->json('data.slots'), 'start');
    expect($starts)->not->toContain('2026-12-07T14:00:00+00:00');
});

it('libera automáticamente la franja cuando vence el hold', function (): void {
    $holdId = (string) ($this->createHold)()->assertCreated()->json('data.id');

    $this->clock->advance('+181 seconds');

    $starts = array_column(($this->availability)()->assertOk()->json('data.slots'), 'start');
    expect($starts)->toContain('2026-12-07T14:00:00+00:00');

    ($this->createHold)(['session_id' => str_repeat('c', 32)])
        ->assertCreated();

    // El hold anterior ya no existe para el store.
    $this->withTenantHost($this->tenant->domain)
        ->deleteJson('/api/v1/public/holds/'.$holdId.'?session_id='.$this->session)
        ->assertNotFound();
});

it('rechaza franjas que no están disponibles', function (): void {
    ($this->createHold)(['start' => '2026-12-07T09:05:00-05:00'])
        ->assertStatus(409)
        ->assertJsonPath('code', 'SLOT_TAKEN');

    ($this->createHold)(['start' => '2026-12-08T09:00:00-05:00'])
        ->assertStatus(409)
        ->assertJsonPath('code', 'SLOT_TAKEN');
});

it('valida el identificador de sesión y los datos del hold', function (): void {
    ($this->createHold)(['session_id' => 'corto'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_ERROR');

    $this->withTenantHost($this->tenant->domain)
        ->postJson('/api/v1/public/holds', [
            'service_ids' => [$this->service->id],
            'barber_id' => $this->barber->id,
            'start' => '2026-12-07T09:00:00-05:00',
        ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_ERROR');
});
