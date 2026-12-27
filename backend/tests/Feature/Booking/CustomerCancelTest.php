<?php

declare(strict_types=1);

use App\Application\Booking\Events\AppointmentCancelled;
use App\Domain\Scheduling\AppointmentStatus;
use App\Infrastructure\Persistence\Eloquent\Models\Appointment;
use App\Infrastructure\Persistence\Eloquent\Models\Customer;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    $this->clock = freezeClock();

    $this->tenant = createBookingTenant('cancelaciones.fadespace.test');
    $this->barber = createBookingBarber($this->tenant);
    $this->service = createBookingService($this->tenant);
    scheduleBarber($this->tenant, $this->barber, 1, '09:00', '12:00');

    [$this->customer, $this->token] = createCustomerToken($this->tenant, [
        'phone' => '+573006660001',
    ]);

    $this->makeAppointment = function (array $overrides = [], ?Customer $customer = null): Appointment {
        setTenantContext($this->tenant);

        return Appointment::factory()->create(array_merge([
            'barber_id' => $this->barber->id,
            'customer_id' => ($customer ?? $this->customer)->id,
            'status' => AppointmentStatus::Confirmed->value,
            'scheduled_date' => '2026-12-07',
            'scheduled_start' => '2026-12-07 14:00:00',
            'scheduled_end' => '2026-12-07 14:30:00',
            'total_price' => '25000.00',
        ], $overrides));
    };

    $this->customerRequest = fn () => $this->withTenantHost($this->tenant->domain)
        ->withToken($this->token);

    $this->availability = function () {
        return $this->withTenantHost($this->tenant->domain)
            ->getJson('/api/v1/public/availability?'.http_build_query([
                'service_ids' => [$this->service->id],
                'barber_id' => $this->barber->id,
                'date' => '2026-12-07',
            ]));
    };
});

it('permite al cliente cancelar dentro de la ventana', function (): void {
    Event::fake([AppointmentCancelled::class]);

    $appointment = ($this->makeAppointment)();

    ($this->customerRequest)()
        ->postJson('/api/v1/public/customer/appointments/'.$appointment->id.'/cancel', [
            'reason' => 'Me surgió un imprevisto',
        ])
        ->assertOk()
        ->assertJsonPath('data.id', $appointment->id)
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.cancelled_by', 'customer')
        ->assertJsonPath('data.cancel_reason', 'Me surgió un imprevisto');

    $this->assertDatabaseHas('appointments', [
        'id' => $appointment->id,
        'status' => 'cancelled',
        'cancelled_by' => 'customer',
    ]);

    $this->assertDatabaseHas('audit_logs', [
        'tenant_id' => $this->tenant->id,
        'action' => 'appointment.cancelled',
        'entity_id' => (string) $appointment->id,
    ]);

    Event::assertDispatched(AppointmentCancelled::class);
});

it('rechaza la cancelación cuando la ventana ya cerró', function (): void {
    $appointment = ($this->makeAppointment)();

    $this->clock->set(new DateTimeImmutable('2026-12-07T13:30:00+00:00'));

    ($this->customerRequest)()
        ->postJson('/api/v1/public/customer/appointments/'.$appointment->id.'/cancel')
        ->assertStatus(409)
        ->assertJsonPath('code', 'CANCELLATION_WINDOW_CLOSED');
});

it('no permite cancelar una cita de otro cliente', function (): void {
    [$other] = createCustomerToken($this->tenant, ['phone' => '+573006660002']);
    $foreign = ($this->makeAppointment)([], $other);

    ($this->customerRequest)()
        ->postJson('/api/v1/public/customer/appointments/'.$foreign->id.'/cancel')
        ->assertNotFound()
        ->assertJsonPath('code', 'APPOINTMENT_NOT_FOUND');
});

it('no permite cancelar dos veces la misma cita', function (): void {
    $appointment = ($this->makeAppointment)([
        'status' => AppointmentStatus::Confirmed->value,
    ]);

    ($this->customerRequest)()
        ->postJson('/api/v1/public/customer/appointments/'.$appointment->id.'/cancel')
        ->assertOk();

    ($this->customerRequest)()
        ->postJson('/api/v1/public/customer/appointments/'.$appointment->id.'/cancel')
        ->assertStatus(409)
        ->assertJsonPath('code', 'INVALID_STATUS_TRANSITION');
});

it('permite al cliente reprogramar dentro de la ventana', function (): void {
    $appointment = ($this->makeAppointment)();

    ($this->customerRequest)()
        ->postJson('/api/v1/public/customer/appointments/'.$appointment->id.'/reschedule', [
            'start' => '2026-12-07T09:30:00-05:00',
        ])
        ->assertOk()
        ->assertJsonPath('data.id', $appointment->id)
        ->assertJsonPath('data.booking_reference', $appointment->booking_reference)
        ->assertJsonPath('data.start', '2026-12-07T14:30:00+00:00')
        ->assertJsonPath('data.end', '2026-12-07T15:00:00+00:00');

    $this->assertDatabaseHas('appointments', [
        'id' => $appointment->id,
        'scheduled_start' => '2026-12-07 14:30:00',
    ]);

    $this->assertDatabaseHas('audit_logs', [
        'tenant_id' => $this->tenant->id,
        'action' => 'appointment.rescheduled',
    ]);

    $starts = array_column(($this->availability)()->assertOk()->json('data.slots'), 'start');
    expect($starts)->toContain('2026-12-07T14:00:00+00:00')
        ->and($starts)->not->toContain('2026-12-07T14:30:00+00:00');
});

it('rechaza la reprogramación cuando la ventana ya cerró', function (): void {
    $appointment = ($this->makeAppointment)();

    $this->clock->set(new DateTimeImmutable('2026-12-07T13:30:00+00:00'));

    ($this->customerRequest)()
        ->postJson('/api/v1/public/customer/appointments/'.$appointment->id.'/reschedule', [
            'start' => '2026-12-07T09:30:00-05:00',
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'CANCELLATION_WINDOW_CLOSED');
});

it('rechaza reprogramar a una franja ocupada', function (): void {
    [$other] = createCustomerToken($this->tenant, ['phone' => '+573006660003']);

    $appointment = ($this->makeAppointment)();
    ($this->makeAppointment)([
        'customer_id' => $other->id,
        'scheduled_start' => '2026-12-07 14:30:00',
        'scheduled_end' => '2026-12-07 15:00:00',
    ]);

    ($this->customerRequest)()
        ->postJson('/api/v1/public/customer/appointments/'.$appointment->id.'/reschedule', [
            'start' => '2026-12-07T09:30:00-05:00',
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'SLOT_TAKEN');
});

it('solo lista y muestra las citas del cliente autenticado', function (): void {
    [$other, $otherToken] = createCustomerToken($this->tenant, ['phone' => '+573006660004']);

    $own = ($this->makeAppointment)();
    $foreign = ($this->makeAppointment)([], $other);

    ($this->customerRequest)()
        ->getJson('/api/v1/public/customer/appointments')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $own->id);

    ($this->customerRequest)()
        ->getJson('/api/v1/public/customer/appointments/'.$own->id)
        ->assertOk()
        ->assertJsonPath('data.id', $own->id);

    ($this->customerRequest)()
        ->getJson('/api/v1/public/customer/appointments/'.$foreign->id)
        ->assertNotFound()
        ->assertJsonPath('code', 'APPOINTMENT_NOT_FOUND');

    $this->withTenantHost($this->tenant->domain)
        ->withToken($otherToken)
        ->getJson('/api/v1/public/customer/appointments/'.$foreign->id)
        ->assertOk()
        ->assertJsonPath('data.id', $foreign->id);
});

it('no permite reprogramar una cita cancelada', function (): void {
    $appointment = ($this->makeAppointment)([
        'status' => AppointmentStatus::Cancelled->value,
    ]);

    ($this->customerRequest)()
        ->postJson('/api/v1/public/customer/appointments/'.$appointment->id.'/reschedule', [
            'start' => '2026-12-07T09:30:00-05:00',
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'INVALID_STATUS_TRANSITION');
});
