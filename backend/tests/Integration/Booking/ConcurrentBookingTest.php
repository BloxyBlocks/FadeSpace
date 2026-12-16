<?php

declare(strict_types=1);

/**
 * Prueba de concurrencia de agenda (RN-12, RN-13, ESC-01).
 *
 * SQLite en memoria no soporta ejecución realmente paralela ni `FOR UPDATE`,
 * por lo que esta prueba reproduce de forma secuencial la carrera de 50
 * peticiones contra la misma franja. La validación 50-way real con procesos
 * concurrentes y `SELECT ... FOR UPDATE` queda pendiente para MySQL/Docker.
 */
beforeEach(function (): void {
    $this->clock = freezeClock();

    $this->tenant = createBookingTenant('carrera.fadespace.test');
    $this->barber = createBookingBarber($this->tenant);
    $this->service = createBookingService($this->tenant);
    scheduleBarber($this->tenant, $this->barber, 1, '09:00', '12:00');

    $this->payload = [
        'barber_id' => $this->barber->id,
        'service_ids' => [$this->service->id],
        'start' => '2026-12-07T09:00:00-05:00',
    ];
});

it('solo permite una de 50 confirmaciones sobre la misma franja', function (): void {
    $tokens = [];

    for ($index = 1; $index <= 50; $index++) {
        [, $tokens[]] = createCustomerToken($this->tenant, [
            'phone' => sprintf('+573009%06d', $index),
        ]);
    }

    $statuses = [];

    foreach ($tokens as $index => $token) {
        $response = $this->withTenantHost($this->tenant->domain)
            ->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'race-'.$index])
            ->postJson('/api/v1/public/appointments', $this->payload);

        $statuses[] = $response->status();

        if ($response->status() !== 201) {
            $response->assertStatus(409)
                ->assertJsonPath('code', 'SLOT_TAKEN');
        }
    }

    $counts = array_count_values($statuses);

    expect($counts[201] ?? 0)->toBe(1)
        ->and($counts[409] ?? 0)->toBe(49);

    $this->assertDatabaseCount('appointments', 1);
});

it('solo permite un hold de 50 intentos sobre la misma franja', function (): void {
    $statuses = [];

    for ($index = 1; $index <= 50; $index++) {
        $response = $this->withTenantHost($this->tenant->domain)
            ->postJson('/api/v1/public/holds', [
                'service_ids' => [$this->service->id],
                'barber_id' => $this->barber->id,
                'start' => '2026-12-07T09:00:00-05:00',
                'session_id' => 'session-'.str_pad((string) $index, 24, '0', STR_PAD_LEFT),
            ]);

        $statuses[] = $response->status();
    }

    $counts = array_count_values($statuses);

    expect($counts[201] ?? 0)->toBe(1)
        ->and($counts[409] ?? 0)->toBe(49);
});
