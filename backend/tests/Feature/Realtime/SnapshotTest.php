<?php

declare(strict_types=1);

use App\Domain\Scheduling\AppointmentStatus;
use App\Domain\Shared\TenantId;
use App\Infrastructure\Persistence\Eloquent\Models\Appointment;
use App\Infrastructure\Persistence\Eloquent\Models\AppointmentService;
use App\Infrastructure\Persistence\Eloquent\Models\Customer;
use App\Infrastructure\Persistence\Eloquent\Models\DisplayDevice;
use App\Infrastructure\Realtime\DisplayDeviceTokens;

/**
 * Endpoints de snapshot para resincronización tras reconectar (T-205, ESC-21).
 */
beforeEach(function (): void {
    $this->clock = freezeClock();

    $this->tenant = createBookingTenant('realtime-snapshots.fadespace.test');

    $this->admin = createTenantUser($this->tenant, [
        'name' => 'Admin Snapshots',
        'phone' => '+573000000951',
        'email' => 'admin@realtime-snapshots.test',
        'role' => 'admin',
        'commission_type' => null,
        'commission_rate' => null,
    ]);

    $this->barber = createBookingBarber($this->tenant, [
        'name' => 'Barbero Snapshots',
        'phone' => '+573000000952',
    ]);

    $this->otherBarber = createBookingBarber($this->tenant, [
        'name' => 'Barbero Alterno',
        'phone' => '+573000000953',
    ]);

    $this->service = createBookingService($this->tenant, [
        'name' => 'Corte clásico',
    ]);

    scheduleBarber($this->tenant, $this->barber, 1, '09:00', '12:00');
    scheduleBarber($this->tenant, $this->otherBarber, 1, '09:00', '12:00');

    $this->adminToken = $this->loginAsStaff($this->tenant->domain, '+573000000951');
    $this->barberToken = $this->loginAsStaff($this->tenant->domain, '+573000000952');

    [$this->customer, $this->customerToken] = createCustomerToken($this->tenant, [
        'name' => 'Juan Pérez',
        'phone' => '+573006660951',
        'opt_in_at' => now(),
    ]);

    $this->displayToken = app(DisplayDeviceTokens::class)->issue(
        TenantId::fromString($this->tenant->id),
        'TV Sala',
    );

    $this->makeAppointment = function (array $overrides = [], ?Customer $customer = null): Appointment {
        setTenantContext($this->tenant);

        $appointment = Appointment::factory()->create(array_merge([
            'barber_id' => $this->barber->id,
            'customer_id' => ($customer ?? $this->customer)->id,
            'status' => AppointmentStatus::Confirmed->value,
            'scheduled_date' => '2026-12-07',
            'scheduled_start' => '2026-12-07 14:00:00',
            'scheduled_end' => '2026-12-07 14:30:00',
            'total_price' => '25000.00',
        ], $overrides));

        AppointmentService::query()->create([
            'appointment_id' => $appointment->id,
            'service_id' => $this->service->id,
            'service_name' => $this->service->name,
            'price' => $this->service->price,
            'duration_minutes' => $this->service->duration_minutes,
            'buffer_minutes' => $this->service->buffer_minutes,
            'position' => 1,
        ]);

        return $appointment;
    };
});

it('devuelve el snapshot de agenda del barbero con datos completos solo para personal autorizado', function (): void {
    $appointment = ($this->makeAppointment)();

    $response = $this->withTenantHost($this->tenant->domain)
        ->withToken($this->adminToken)
        ->getJson('/api/v1/realtime/snapshots/barber/'.$this->barber->id.'/agenda?date=2026-12-07')
        ->assertOk()
        ->assertJsonPath('version', 1)
        ->assertJsonPath('tenant_id', $this->tenant->id)
        ->assertJsonPath('data.date', '2026-12-07')
        ->assertJsonPath('data.timezone', 'America/Bogota')
        ->assertJsonPath('data.barber.id', $this->barber->id)
        ->assertJsonPath('data.barber.name', 'Barbero Snapshots')
        ->assertJsonPath('data.barber.is_active', true)
        ->assertJsonCount(1, 'data.appointments')
        ->assertJsonPath('data.appointments.0.appointment_id', $appointment->id)
        ->assertJsonPath('data.appointments.0.customer_name', 'Juan Pérez')
        ->assertJsonPath('data.appointments.0.customer_phone', '+573006660951')
        ->assertJsonPath('data.appointments.0.customer_display_name', 'Juan P.')
        ->assertJsonPath('data.appointments.0.services.0.service_name', 'Corte clásico')
        ->assertJsonPath('data.appointments.0.start', '2026-12-07T14:00:00.000Z')
        ->assertJsonPath('data.appointments.0.end', '2026-12-07T14:30:00.000Z');

    expect($response->json('emitted_at'))->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/');

    $this->withTenantHost($this->tenant->domain)
        ->withToken($this->barberToken)
        ->getJson('/api/v1/realtime/snapshots/barber/'.$this->barber->id.'/agenda?date=2026-12-07')
        ->assertOk()
        ->assertJsonCount(1, 'data.appointments');

    $this->withTenantHost($this->tenant->domain)
        ->withToken($this->barberToken)
        ->getJson('/api/v1/realtime/snapshots/barber/'.$this->otherBarber->id.'/agenda?date=2026-12-07')
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');
});

it('protege el snapshot de agenda de clientes, anónimos y personal de otro tenant', function (): void {
    ($this->makeAppointment)();

    $this->withTenantHost($this->tenant->domain)
        ->withToken($this->customerToken)
        ->getJson('/api/v1/realtime/snapshots/barber/'.$this->barber->id.'/agenda?date=2026-12-07')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');

    $this->flushHeaders();

    $this->withTenantHost($this->tenant->domain)
        ->getJson('/api/v1/realtime/snapshots/barber/'.$this->barber->id.'/agenda?date=2026-12-07')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');

    $other = createBookingTenant('otro-snapshots.fadespace.test');
    createBookingBarber($other, [
        'name' => 'Barbero Ajeno',
        'phone' => '+573000000961',
    ]);
    $foreignToken = $this->loginAsStaff($other->domain, '+573000000961');

    $this->withTenantHost($this->tenant->domain)
        ->withToken($foreignToken)
        ->getJson('/api/v1/realtime/snapshots/barber/'.$this->barber->id.'/agenda?date=2026-12-07')
        ->assertForbidden()
        ->assertJsonPath('code', 'TENANT_MISMATCH');
});

it('devuelve la fila minimizada para TV y ordena silla, walk-ins y citas por hora', function (): void {
    $confirmedLate = ($this->makeAppointment)([
        'scheduled_start' => '2026-12-07 15:00:00',
        'scheduled_end' => '2026-12-07 15:30:00',
    ]);
    $confirmedEarly = ($this->makeAppointment)([
        'scheduled_start' => '2026-12-07 14:30:00',
        'scheduled_end' => '2026-12-07 15:00:00',
    ]);
    $walkInSecond = ($this->makeAppointment)([
        'is_walk_in' => true,
        'queue_position' => 2,
        'scheduled_start' => '2026-12-07 16:00:00',
        'scheduled_end' => '2026-12-07 16:30:00',
    ]);
    $walkInFirst = ($this->makeAppointment)([
        'is_walk_in' => true,
        'queue_position' => 1,
        'scheduled_start' => '2026-12-07 16:15:00',
        'scheduled_end' => '2026-12-07 16:45:00',
    ]);
    $inChair = ($this->makeAppointment)([
        'status' => AppointmentStatus::InChair->value,
        'scheduled_start' => '2026-12-07 14:00:00',
        'scheduled_end' => '2026-12-07 14:30:00',
    ]);
    $cancelled = ($this->makeAppointment)([
        'status' => AppointmentStatus::Cancelled->value,
    ]);
    $noShow = ($this->makeAppointment)([
        'status' => AppointmentStatus::NoShow->value,
    ]);
    $otherDate = ($this->makeAppointment)([
        'scheduled_date' => '2026-12-08',
    ]);
    $otherBarber = ($this->makeAppointment)([
        'barber_id' => $this->otherBarber->id,
        'scheduled_start' => '2026-12-07 15:30:00',
        'scheduled_end' => '2026-12-07 16:00:00',
    ]);

    $response = $this->withTenantHost($this->tenant->domain)
        ->withHeaders(['X-Display-Token' => $this->displayToken])
        ->getJson('/api/v1/realtime/snapshots/queue?date=2026-12-07')
        ->assertOk()
        ->assertJsonPath('version', 1)
        ->assertJsonPath('tenant_id', $this->tenant->id)
        ->assertJsonPath('data.date', '2026-12-07')
        ->assertJsonPath('data.timezone', 'America/Bogota')
        ->assertJsonCount(6, 'data.entries')
        ->assertJsonPath('data.entries.0.appointment_id', $inChair->id)
        ->assertJsonPath('data.entries.0.status', 'in_chair')
        ->assertJsonPath('data.entries.0.queue_position', null)
        ->assertJsonPath('data.entries.1.appointment_id', $walkInFirst->id)
        ->assertJsonPath('data.entries.1.queue_position', 1)
        ->assertJsonPath('data.entries.2.appointment_id', $walkInSecond->id)
        ->assertJsonPath('data.entries.2.queue_position', 2)
        ->assertJsonPath('data.entries.3.appointment_id', $confirmedEarly->id)
        ->assertJsonPath('data.entries.3.barber_id', $this->barber->id)
        ->assertJsonPath('data.entries.4.appointment_id', $confirmedLate->id)
        ->assertJsonPath('data.entries.5.appointment_id', $otherBarber->id)
        ->assertJsonPath('data.entries.5.barber_id', $this->otherBarber->id)
        ->assertJsonPath('data.entries.0.customer_display_name', 'Juan P.')
        ->assertJsonPath('data.entries.0.service_names', ['Corte clásico'])
        ->assertJsonPath('data.entries.0.start', '2026-12-07T14:00:00.000Z')
        ->assertJsonPath('data.entries.0.end', '2026-12-07T14:30:00.000Z')
        ->assertJsonPath('data.entries.0.is_walk_in', false)
        ->assertJsonPath('data.entries.1.is_walk_in', true)
        ->assertJsonPath('data.entries.0.barber_name', 'Barbero Snapshots');

    $entry = $response->json('data.entries.0');
    $entries = $response->json('data.entries');

    $entryIds = collect(is_array($entries) ? $entries : [])->pluck('appointment_id')->all();

    expect($entry)->toBeArray()
        ->and($entry)->not->toHaveKey('customer_phone')
        ->and($entry)->not->toHaveKey('customer_name')
        ->and($entry)->not->toHaveKey('customer_id')
        ->and((string) json_encode($response->json('data')))->not->toContain('+573006660951')
        ->and($entryIds)->not->toContain($cancelled->id)
        ->and($entryIds)->not->toContain($noShow->id)
        ->and($entryIds)->not->toContain($otherDate->id);
});

it('permite la fila al cliente con token y rechaza display tokens revocados o ajenos', function (): void {
    ($this->makeAppointment)();

    $this->withTenantHost($this->tenant->domain)
        ->withToken($this->customerToken)
        ->getJson('/api/v1/realtime/snapshots/queue?date=2026-12-07')
        ->assertOk()
        ->assertJsonCount(1, 'data.entries');

    $this->flushHeaders();

    $this->withTenantHost($this->tenant->domain)
        ->getJson('/api/v1/realtime/snapshots/queue?date=2026-12-07')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');

    $other = createBookingTenant('otro-snapshots-queue.fadespace.test');
    setTenantContext($other);
    $foreignDisplay = app(DisplayDeviceTokens::class)->issue(TenantId::fromString($other->id), 'TV Ajena');

    $this->withTenantHost($this->tenant->domain)
        ->withHeaders(['X-Display-Token' => $foreignDisplay])
        ->getJson('/api/v1/realtime/snapshots/queue?date=2026-12-07')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');

    $this->flushHeaders();

    $revokedTenant = createTenant(['domain' => 'revocado-snapshots.fadespace.test']);
    setTenantContext($revokedTenant);
    $revokedDisplay = app(DisplayDeviceTokens::class)->issue(TenantId::fromString($revokedTenant->id), 'TV Revocada');
    $revokedDeviceId = (int) DisplayDevice::query()->value('id');
    app(DisplayDeviceTokens::class)->revoke($revokedDeviceId, $revokedTenant->id);

    $this->withTenantHost($revokedTenant->domain)
        ->withHeaders(['X-Display-Token' => $revokedDisplay])
        ->getJson('/api/v1/realtime/snapshots/queue?date=2026-12-07')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'UNAUTHENTICATED');
});

it('devuelve el snapshot de disponibilidad para personal y clientes pero no para TV', function (): void {
    ($this->makeAppointment)();

    $query = http_build_query([
        'barber_id' => $this->barber->id,
        'service_ids' => [$this->service->id],
        'date' => '2026-12-07',
    ]);

    $response = $this->withTenantHost($this->tenant->domain)
        ->withToken($this->customerToken)
        ->getJson('/api/v1/realtime/snapshots/availability?'.$query)
        ->assertOk()
        ->assertJsonPath('version', 1)
        ->assertJsonPath('tenant_id', $this->tenant->id)
        ->assertJsonPath('data.date', '2026-12-07')
        ->assertJsonPath('data.timezone', 'America/Bogota')
        ->assertJsonPath('data.barber_id', $this->barber->id)
        ->assertJsonPath('data.occupied_minutes', 30)
        ->assertJsonPath('data.buffer_minutes', 0)
        ->assertJsonPath('data.barbers.0.id', $this->barber->id)
        ->assertJsonPath('data.barbers.0.name', 'Barbero Snapshots');

    $starts = array_column($response->json('data.slots'), 'start');
    $firstSlot = $response->json('data.slots.0');

    expect($starts)->not->toContain('2026-12-07T14:00:00.000Z')
        ->and($starts)->not->toContain('2026-12-07T14:15:00.000Z')
        ->and($starts)->toContain('2026-12-07T14:30:00.000Z')
        ->and($firstSlot['barber_ids'])->toBe([$this->barber->id])
        ->and($firstSlot['start'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/')
        ->and($firstSlot['end'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/');

    $this->withTenantHost($this->tenant->domain)
        ->withToken($this->adminToken)
        ->getJson('/api/v1/realtime/snapshots/availability?'.$query)
        ->assertOk();

    $this->withTenantHost($this->tenant->domain)
        ->withToken($this->barberToken)
        ->getJson('/api/v1/realtime/snapshots/availability?'.$query)
        ->assertOk();

    $this->flushHeaders();

    $this->withTenantHost($this->tenant->domain)
        ->withHeaders(['X-Display-Token' => $this->displayToken])
        ->getJson('/api/v1/realtime/snapshots/availability?'.$query)
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');
});

it('rechaza disponibilidad de un barbero ajeno, inactivo o con parámetros inválidos', function (): void {
    $valid = [
        'barber_id' => $this->barber->id,
        'service_ids' => [$this->service->id],
        'date' => '2026-12-07',
    ];

    $this->withTenantHost($this->tenant->domain)
        ->withToken($this->customerToken)
        ->getJson('/api/v1/realtime/snapshots/availability?'.http_build_query([
            ...$valid,
            'barber_id' => $this->otherBarber->id + 500,
        ]))
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');

    $inactive = createBookingBarber($this->tenant, [
        'name' => 'Barbero Inactivo',
        'phone' => '+573000000954',
        'is_active' => false,
    ]);

    $this->withTenantHost($this->tenant->domain)
        ->withToken($this->customerToken)
        ->getJson('/api/v1/realtime/snapshots/availability?'.http_build_query([
            ...$valid,
            'barber_id' => $inactive->id,
        ]))
        ->assertForbidden();

    $this->withTenantHost($this->tenant->domain)
        ->withToken($this->customerToken)
        ->getJson('/api/v1/realtime/snapshots/availability')
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_ERROR');

    $this->withTenantHost($this->tenant->domain)
        ->withToken($this->customerToken)
        ->getJson('/api/v1/realtime/snapshots/availability?'.http_build_query([
            ...$valid,
            'date' => '07-12-2026',
        ]))
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_ERROR');
});
