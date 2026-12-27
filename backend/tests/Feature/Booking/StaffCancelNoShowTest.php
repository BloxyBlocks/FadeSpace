<?php

declare(strict_types=1);

use App\Application\Booking\Events\AppointmentNoShowSuggested;
use App\Domain\Scheduling\AppointmentStatus;
use App\Infrastructure\Persistence\Eloquent\Models\Appointment;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    $this->clock = freezeClock();

    $this->tenant = createBookingTenant('personal.fadespace.test');

    $this->admin = createTenantUser($this->tenant, [
        'name' => 'Admin Agenda',
        'phone' => '+573007770001',
        'role' => 'admin',
        'commission_type' => null,
        'commission_rate' => null,
    ]);

    $this->barber = createBookingBarber($this->tenant, [
        'name' => 'Barbero Agenda',
        'phone' => '+573007770002',
    ]);

    $this->otherBarber = createBookingBarber($this->tenant, [
        'name' => 'Otro Barbero Agenda',
        'phone' => '+573007770003',
    ]);

    $this->service = createBookingService($this->tenant);
    scheduleBarber($this->tenant, $this->barber, 1, '09:00', '12:00');
    scheduleBarber($this->tenant, $this->otherBarber, 1, '09:00', '12:00');

    $this->adminToken = $this->loginAsStaff($this->tenant->domain, '+573007770001');
    $this->barberToken = $this->loginAsStaff($this->tenant->domain, '+573007770002');

    [$this->customer] = createCustomerToken($this->tenant, ['phone' => '+573007770010']);
    [$this->otherCustomer] = createCustomerToken($this->tenant, ['phone' => '+573007770011']);

    $this->adminRequest = fn () => $this->withTenantHost($this->tenant->domain)
        ->withToken($this->adminToken);

    $this->barberRequest = fn () => $this->withTenantHost($this->tenant->domain)
        ->withToken($this->barberToken);

    $this->makeAppointment = function (array $overrides = []): Appointment {
        setTenantContext($this->tenant);

        return Appointment::factory()->create(array_merge([
            'barber_id' => $this->barber->id,
            'customer_id' => $this->customer->id,
            'status' => AppointmentStatus::Confirmed->value,
            'scheduled_date' => '2026-12-07',
            'scheduled_start' => '2026-12-07 14:00:00',
            'scheduled_end' => '2026-12-07 14:30:00',
            'total_price' => '25000.00',
        ], $overrides));
    };
});

it('permite al administrador crear una cita y resuelve al cliente', function (): void {
    $payload = [
        'customer_name' => 'Cliente Mostrador',
        'customer_phone' => '3007770100',
        'barber_id' => $this->barber->id,
        'service_ids' => [$this->service->id],
        'start' => '2026-12-07T10:00:00-05:00',
    ];

    $response = ($this->adminRequest)()
        ->withHeaders(['Idempotency-Key' => 'admin-create-1'])
        ->postJson('/api/v1/admin/appointments', $payload)
        ->assertCreated()
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.source', 'admin')
        ->assertJsonPath('data.start', '2026-12-07T15:00:00+00:00')
        ->assertJsonPath('data.total_price', '25000.00');

    $customerId = (int) $response->json('data.customer_id');

    $this->assertDatabaseHas('customers', [
        'id' => $customerId,
        'tenant_id' => $this->tenant->id,
        'phone' => '+573007770100',
    ]);

    $this->assertDatabaseHas('audit_logs', [
        'tenant_id' => $this->tenant->id,
        'action' => 'appointment.confirmed',
        'user_id' => $this->admin->id,
    ]);

    // La misma clave no duplica la cita.
    ($this->adminRequest)()
        ->withHeaders(['Idempotency-Key' => 'admin-create-1'])
        ->postJson('/api/v1/admin/appointments', $payload)
        ->assertCreated()
        ->assertJsonPath('data.id', (int) $response->json('data.id'));

    $this->assertDatabaseCount('appointments', 1);
});

it('lista la agenda del día para el administrador y solo la propia para el barbero', function (): void {
    ($this->makeAppointment)();
    ($this->makeAppointment)([
        'barber_id' => $this->otherBarber->id,
        'customer_id' => $this->otherCustomer->id,
    ]);

    ($this->adminRequest)()
        ->getJson('/api/v1/admin/appointments?date=2026-12-07')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    ($this->barberRequest)()
        ->getJson('/api/v1/admin/appointments?date=2026-12-07')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.barber_id', $this->barber->id);
});

it('registra quién cancela una cita', function (): void {
    $appointment = ($this->makeAppointment)();
    $other = ($this->makeAppointment)([
        'barber_id' => $this->otherBarber->id,
        'customer_id' => $this->otherCustomer->id,
    ]);

    ($this->adminRequest)()
        ->postJson('/api/v1/admin/appointments/'.$appointment->id.'/cancel', [
            'reason' => 'Cierre por mantenimiento',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.cancelled_by', 'admin');

    ($this->barberRequest)()
        ->postJson('/api/v1/admin/appointments/'.$other->id.'/cancel')
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');

    $own = ($this->makeAppointment)();
    ($this->barberRequest)()
        ->postJson('/api/v1/admin/appointments/'.$own->id.'/cancel')
        ->assertOk()
        ->assertJsonPath('data.cancelled_by', 'barber');
});

it('exige el tiempo de gracia antes de marcar inasistencia', function (): void {
    $appointment = ($this->makeAppointment)();

    $this->clock->set(new DateTimeImmutable('2026-12-07T14:00:00+00:00'));

    ($this->barberRequest)()
        ->postJson('/api/v1/admin/appointments/'.$appointment->id.'/no-show')
        ->assertStatus(409)
        ->assertJsonPath('code', 'NO_SHOW_TOO_EARLY');

    $this->clock->set(new DateTimeImmutable('2026-12-07T14:16:00+00:00'));

    ($this->barberRequest)()
        ->postJson('/api/v1/admin/appointments/'.$appointment->id.'/no-show')
        ->assertOk()
        ->assertJsonPath('data.status', 'no_show');

    $this->assertDatabaseHas('audit_logs', [
        'tenant_id' => $this->tenant->id,
        'action' => 'appointment.no_show',
        'entity_id' => (string) $appointment->id,
    ]);
});

it('sugiere citas confirmadas que superaron la gracia', function (): void {
    $late = ($this->makeAppointment)([
        'scheduled_start' => '2026-12-07 13:00:00',
        'scheduled_end' => '2026-12-07 13:30:00',
    ]);
    ($this->makeAppointment)([
        'scheduled_start' => '2026-12-07 15:00:00',
        'scheduled_end' => '2026-12-07 15:30:00',
    ]);

    $this->clock->set(new DateTimeImmutable('2026-12-07T14:00:00+00:00'));

    ($this->adminRequest)()
        ->getJson('/api/v1/admin/appointments/no-show-suggestions')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $late->id);

    ($this->barberRequest)()
        ->getJson('/api/v1/admin/appointments/no-show-suggestions')
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN');
});

it('emite las sugerencias de inasistencia desde el comando programado', function (): void {
    Event::fake([AppointmentNoShowSuggested::class]);

    $late = ($this->makeAppointment)([
        'scheduled_start' => '2026-12-07 13:00:00',
        'scheduled_end' => '2026-12-07 13:30:00',
    ]);
    ($this->makeAppointment)([
        'scheduled_start' => '2026-12-07 15:00:00',
        'scheduled_end' => '2026-12-07 15:30:00',
    ]);

    $this->clock->set(new DateTimeImmutable('2026-12-07T14:00:00+00:00'));

    $this->mockArtisan('appointments:suggest-no-show')
        ->expectsOutput('Sugerencias de inasistencia: 1.')
        ->assertSuccessful();

    Event::assertDispatchedTimes(AppointmentNoShowSuggested::class, 1);
    Event::assertDispatched(
        AppointmentNoShowSuggested::class,
        static fn (AppointmentNoShowSuggested $event): bool => $event->appointment->id === $late->id,
    );
});

it('no permite crear citas sin Idempotency-Key', function (): void {
    ($this->adminRequest)()
        ->postJson('/api/v1/admin/appointments', [
            'customer_name' => 'Sin Clave',
            'customer_phone' => '+573007770099',
            'barber_id' => $this->barber->id,
            'service_ids' => [$this->service->id],
            'start' => '2026-12-07T10:00:00-05:00',
        ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'IDEMPOTENCY_KEY_REQUIRED');
});
