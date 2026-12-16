<?php

declare(strict_types=1);

use App\Domain\Scheduling\AppointmentStatus;
use App\Infrastructure\Persistence\Eloquent\Models\Appointment;
use App\Infrastructure\Persistence\Eloquent\Models\TimeBlock;

beforeEach(function (): void {
    freezeClock();

    $this->tenant = createBookingTenant('disponibilidad.fadespace.test');
    $this->barber = createBookingBarber($this->tenant);
    $this->service = createBookingService($this->tenant);
    scheduleBarber($this->tenant, $this->barber, 1, '09:00', '12:00');

    $this->availability = function (array $query = []) {
        $params = array_merge([
            'service_ids' => [$this->service->id],
            'barber_id' => $this->barber->id,
            'date' => '2026-12-07',
        ], $query);

        return $this->withTenantHost($this->tenant->domain)
            ->getJson('/api/v1/public/availability?'.http_build_query($params));
    };
});

it('devuelve las franjas reservables del barbero en UTC', function (): void {
    ($this->availability)()
        ->assertOk()
        ->assertJsonPath('data.date', '2026-12-07')
        ->assertJsonPath('data.timezone', 'America/Bogota')
        ->assertJsonPath('data.occupied_minutes', 30)
        ->assertJsonPath('data.buffer_minutes', 0)
        ->assertJsonCount(1, 'data.barbers')
        ->assertJsonPath('data.barbers.0.id', $this->barber->id)
        ->assertJsonCount(11, 'data.slots')
        ->assertJsonPath('data.slots.0.start', '2026-12-07T14:00:00+00:00')
        ->assertJsonPath('data.slots.0.end', '2026-12-07T14:30:00+00:00')
        ->assertJsonPath('data.slots.10.start', '2026-12-07T16:30:00+00:00')
        ->assertJsonPath('data.slots.0.barber_ids', [$this->barber->id]);
});

it('suma la duración de varios servicios y aplica el mayor buffer una vez', function (): void {
    $barba = createBookingService($this->tenant, [
        'name' => 'Barba',
        'price' => '15000.00',
        'duration_minutes' => 15,
        'buffer_minutes' => 10,
    ]);

    ($this->availability)(['service_ids' => [$this->service->id, $barba->id]])
        ->assertOk()
        ->assertJsonPath('data.occupied_minutes', 55)
        ->assertJsonPath('data.buffer_minutes', 10)
        ->assertJsonCount(9, 'data.slots')
        ->assertJsonPath('data.slots.0.start', '2026-12-07T14:00:00+00:00')
        ->assertJsonPath('data.slots.8.start', '2026-12-07T16:00:00+00:00');
});

it('oculta las franjas ocupadas por citas activas', function (): void {
    setTenantContext($this->tenant);

    Appointment::query()->create([
        'booking_reference' => 'ABC12345',
        'barber_id' => $this->barber->id,
        'customer_id' => App\Infrastructure\Persistence\Eloquent\Models\Customer::factory()->create()->id,
        'status' => AppointmentStatus::Confirmed->value,
        'scheduled_date' => '2026-12-07',
        'scheduled_start' => '2026-12-07 14:00:00',
        'scheduled_end' => '2026-12-07 14:30:00',
        'total_price' => '25000.00',
    ]);

    $response = ($this->availability)()->assertOk()->assertJsonCount(9, 'data.slots');

    $starts = array_column($response->json('data.slots'), 'start');

    expect($starts)->not->toContain('2026-12-07T14:00:00+00:00')
        ->and($starts)->not->toContain('2026-12-07T14:15:00+00:00')
        ->and($starts)->toContain('2026-12-07T14:30:00+00:00');
});

it('oculta las franjas cubiertas por bloqueos del barbero', function (): void {
    setTenantContext($this->tenant);

    TimeBlock::query()->create([
        'barber_id' => $this->barber->id,
        'starts_at' => '2026-12-07 15:00:00',
        'ends_at' => '2026-12-07 15:30:00',
        'reason' => 'lunch',
    ]);

    $response = ($this->availability)()->assertOk();

    $starts = array_column($response->json('data.slots'), 'start');

    expect($starts)->not->toContain('2026-12-07T15:00:00+00:00')
        ->and($starts)->not->toContain('2026-12-07T14:45:00+00:00')
        ->and($starts)->not->toContain('2026-12-07T15:15:00+00:00')
        ->and($starts)->toContain('2026-12-07T14:30:00+00:00')
        ->and($starts)->toContain('2026-12-07T15:30:00+00:00');
});

it('combina la disponibilidad de todos los barberos activos', function (): void {
    $other = createBookingBarber($this->tenant, [
        'name' => 'Segundo Barbero',
        'phone' => '+573000000902',
    ]);
    scheduleBarber($this->tenant, $other, 1, '09:00', '12:00');

    ($this->availability)(['barber_id' => null])
        ->assertOk()
        ->assertJsonCount(2, 'data.barbers')
        ->assertJsonCount(11, 'data.slots')
        ->assertJsonPath('data.slots.0.barber_ids', [$this->barber->id, $other->id]);
});

it('devuelve una lista vacía en días cerrados o sin horario', function (): void {
    ($this->availability)(['date' => '2026-12-06'])
        ->assertOk()
        ->assertJsonCount(0, 'data.slots');

    setTenantContext($this->tenant);
    App\Infrastructure\Persistence\Eloquent\Models\BarberSchedule::query()->delete();

    ($this->availability)()
        ->assertOk()
        ->assertJsonCount(0, 'data.slots');
});

it('devuelve una lista vacía cuando la fecha excede la antelación máxima', function (): void {
    ($this->availability)(['date' => '2027-02-15'])
        ->assertOk()
        ->assertJsonCount(0, 'data.slots');
});

it('rechaza servicios inexistentes o inactivos', function (): void {
    ($this->availability)(['service_ids' => [999999]])
        ->assertNotFound()
        ->assertJsonPath('code', 'SERVICE_NOT_FOUND');

    $inactive = createBookingService($this->tenant, [
        'name' => 'Inactivo',
        'is_active' => false,
    ]);

    ($this->availability)(['service_ids' => [$inactive->id]])
        ->assertNotFound()
        ->assertJsonPath('code', 'SERVICE_NOT_FOUND');
});

it('rechaza barberos de otro tenant', function (): void {
    $other = createBookingTenant('otro-disponibilidad.fadespace.test');
    $foreign = createBookingBarber($other, [
        'name' => 'Ajeno',
        'phone' => '+573000000903',
    ]);

    ($this->availability)(['barber_id' => $foreign->id])
        ->assertNotFound()
        ->assertJsonPath('code', 'STAFF_NOT_FOUND');
});

it('valida los datos de la consulta', function (): void {
    $this->withTenantHost($this->tenant->domain)
        ->getJson('/api/v1/public/availability?date=07-12-2026')
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_ERROR');

    $this->withTenantHost($this->tenant->domain)
        ->getJson('/api/v1/public/availability?service_ids[]=1&date=2026-12-07')
        ->assertOk()
        ->assertJsonPath('data.date', '2026-12-07');
});
