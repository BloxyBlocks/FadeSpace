<?php

declare(strict_types=1);

beforeEach(function (): void {
    $this->clock = freezeClock();

    $this->tenant = createBookingTenant('reserva.fadespace.test');
    $this->barber = createBookingBarber($this->tenant);
    $this->service = createBookingService($this->tenant);
    scheduleBarber($this->tenant, $this->barber, 1, '09:00', '12:00');
    config(['booking.otp.debug' => true]);

    $this->createHold = function (string $session, string $start = '2026-12-07T09:00:00-05:00') {
        return $this->withTenantHost($this->tenant->domain)->postJson('/api/v1/public/holds', [
            'service_ids' => [$this->service->id],
            'barber_id' => $this->barber->id,
            'start' => $start,
            'session_id' => $session,
        ]);
    };

    $this->loginCustomer = function (string $phone = '+573005550001') {
        $code = (string) $this->withTenantHost($this->tenant->domain)
            ->postJson('/api/v1/public/otp/request', [
                'name' => 'Cliente Zero Login',
                'phone' => $phone,
                'consent' => true,
            ])
            ->assertStatus(202)
            ->json('data.debug_code');

        return (string) $this->withTenantHost($this->tenant->domain)
            ->postJson('/api/v1/public/otp/verify', [
                'phone' => $phone,
                'code' => $code,
                'device_name' => 'phpunit',
            ])
            ->assertCreated()
            ->json('access_token');
    };

    $this->confirm = function (
        string $token,
        array $overrides = [],
        ?string $key = null,
    ) {
        $payload = array_merge([
            'barber_id' => $this->barber->id,
            'service_ids' => [$this->service->id],
            'start' => '2026-12-07T09:00:00-05:00',
        ], $overrides);

        $request = $this->withTenantHost($this->tenant->domain)->withToken($token);

        if ($key !== null) {
            $request = $request->withHeaders(['Idempotency-Key' => $key]);
        }

        return $request->postJson('/api/v1/public/appointments', $payload);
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

it('completa el flujo hold + OTP + confirmación', function (): void {
    $holdId = (string) ($this->createHold)(str_repeat('a', 32))->assertCreated()->json('data.id');
    $token = ($this->loginCustomer)();

    $response = ($this->confirm)($token, ['hold_id' => $holdId], 'booking-flow-1')
        ->assertCreated()
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.source', 'web')
        ->assertJsonPath('data.barber_id', $this->barber->id)
        ->assertJsonPath('data.scheduled_date', '2026-12-07')
        ->assertJsonPath('data.start', '2026-12-07T14:00:00+00:00')
        ->assertJsonPath('data.end', '2026-12-07T14:30:00+00:00')
        ->assertJsonPath('data.total_price', '25000.00')
        ->assertJsonPath('data.is_walk_in', false)
        ->assertJsonCount(1, 'data.services')
        ->assertJsonPath('data.services.0.service_name', 'Corte clásico')
        ->assertJsonPath('data.services.0.price', '25000.00')
        ->assertJsonPath('data.services.0.position', 1);

    $appointmentId = (int) $response->json('data.id');
    $reference = (string) $response->json('data.booking_reference');

    expect($reference)->toHaveLength(8);

    $this->assertDatabaseHas('appointments', [
        'id' => $appointmentId,
        'tenant_id' => $this->tenant->id,
        'barber_id' => $this->barber->id,
        'status' => 'confirmed',
        'source' => 'web',
        'idempotency_key' => 'booking-flow-1',
    ]);

    $this->assertDatabaseHas('appointment_services', [
        'appointment_id' => $appointmentId,
        'service_id' => $this->service->id,
        'service_name' => 'Corte clásico',
    ]);

    $this->assertDatabaseHas('audit_logs', [
        'tenant_id' => $this->tenant->id,
        'action' => 'appointment.confirmed',
        'entity_id' => (string) $appointmentId,
    ]);

    $starts = array_column(($this->availability)()->assertOk()->json('data.slots'), 'start');
    expect($starts)->not->toContain('2026-12-07T14:00:00+00:00');
});

it('repite la confirmación de forma idempotente con la misma clave', function (): void {
    $token = ($this->loginCustomer)();

    $first = ($this->confirm)($token, [], 'idempotent-key')->assertCreated();
    $second = ($this->confirm)($token, [], 'idempotent-key')->assertCreated();

    expect($second->json('data.id'))->toBe($first->json('data.id'))
        ->and($second->json('data.booking_reference'))->toBe($first->json('data.booking_reference'));

    $this->assertDatabaseCount('appointments', 1);
});

it('exige la cabecera Idempotency-Key', function (): void {
    $token = ($this->loginCustomer)();

    ($this->confirm)($token)
        ->assertStatus(422)
        ->assertJsonPath('code', 'IDEMPOTENCY_KEY_REQUIRED');

    ($this->confirm)($token, [], str_repeat('x', 65))
        ->assertStatus(422)
        ->assertJsonPath('code', 'IDEMPOTENCY_KEY_REQUIRED');
});

it('rechaza un hold vencido', function (): void {
    $holdId = (string) ($this->createHold)(str_repeat('a', 32))->assertCreated()->json('data.id');
    $token = ($this->loginCustomer)();

    $this->clock->advance('+181 seconds');

    ($this->confirm)($token, ['hold_id' => $holdId], 'expired-hold')
        ->assertStatus(409)
        ->assertJsonPath('code', 'HOLD_EXPIRED');
});

it('rechaza un hold que no corresponde a la franja', function (): void {
    $holdId = (string) ($this->createHold)(str_repeat('a', 32))->assertCreated()->json('data.id');
    $token = ($this->loginCustomer)();

    ($this->confirm)($token, [
        'hold_id' => $holdId,
        'start' => '2026-12-07T09:15:00-05:00',
    ], 'mismatched-hold')
        ->assertStatus(409)
        ->assertJsonPath('code', 'HOLD_MISMATCH');
});

it('impide que dos clientes confirmen la misma franja', function (): void {
    $first = ($this->loginCustomer)('+573005550001');
    $second = ($this->loginCustomer)('+573005550002');

    ($this->confirm)($first, [], 'first-customer')->assertCreated();

    ($this->confirm)($second, [], 'second-customer')
        ->assertStatus(409)
        ->assertJsonPath('code', 'SLOT_TAKEN');

    $this->assertDatabaseCount('appointments', 1);
});

it('permite confirmar sin hold cuando la franja sigue libre', function (): void {
    $token = ($this->loginCustomer)();

    ($this->confirm)($token, [], 'without-hold')->assertCreated();
});

it('rechaza servicios inactivos al confirmar', function (): void {
    $inactive = createBookingService($this->tenant, [
        'name' => 'Inactivo',
        'is_active' => false,
    ]);
    $token = ($this->loginCustomer)();

    ($this->confirm)($token, ['service_ids' => [$inactive->id]], 'inactive-service')
        ->assertNotFound()
        ->assertJsonPath('code', 'SERVICE_NOT_FOUND');
});

it('exige autenticación de cliente para confirmar', function (): void {
    $this->withTenantHost($this->tenant->domain)
        ->withHeaders(['Idempotency-Key' => 'anonymous'])
        ->postJson('/api/v1/public/appointments', [
            'barber_id' => $this->barber->id,
            'service_ids' => [$this->service->id],
            'start' => '2026-12-07T09:00:00-05:00',
        ])
        ->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');
});
