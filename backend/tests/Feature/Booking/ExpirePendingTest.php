<?php

declare(strict_types=1);

use App\Domain\Scheduling\AppointmentStatus;
use App\Infrastructure\Persistence\Eloquent\Models\Appointment;

beforeEach(function (): void {
    $this->clock = freezeClock('2026-12-01T00:00:00+00:00');

    $this->tenant = createBookingTenant('expiracion.fadespace.test');
    $this->barber = createBookingBarber($this->tenant);
    [$this->customer] = createCustomerToken($this->tenant, ['phone' => '+573008880001']);

    $this->makePending = function (array $overrides = []): Appointment {
        setTenantContext($this->tenant);

        return Appointment::factory()->create(array_merge([
            'barber_id' => $this->barber->id,
            'customer_id' => $this->customer->id,
            'status' => AppointmentStatus::Pending->value,
            'scheduled_date' => '2026-12-07',
            'scheduled_start' => '2026-12-07 14:00:00',
            'scheduled_end' => '2026-12-07 14:30:00',
        ], $overrides));
    };
});

it('cancela las citas pendientes que superaron la expiración', function (): void {
    $stale = ($this->makePending)();

    $this->clock->set(new DateTimeImmutable('2026-12-01T02:00:00+00:00'));

    $fresh = ($this->makePending)();

    $this->mockArtisan('appointments:expire-pending')
        ->expectsOutput('Citas pendientes expiradas: 1.')
        ->assertSuccessful();

    $this->assertDatabaseHas('appointments', [
        'id' => $stale->id,
        'status' => 'cancelled',
        'cancelled_by' => 'system',
        'cancel_reason' => 'pending_expired',
    ]);

    $this->assertDatabaseHas('appointments', [
        'id' => $fresh->id,
        'status' => 'pending',
    ]);

    $this->assertDatabaseHas('audit_logs', [
        'tenant_id' => $this->tenant->id,
        'action' => 'appointment.expired',
        'entity_id' => (string) $stale->id,
    ]);
});

it('no toca citas confirmadas ni canceladas', function (): void {
    $confirmed = ($this->makePending)(['status' => AppointmentStatus::Confirmed->value]);
    $cancelled = ($this->makePending)([
        'status' => AppointmentStatus::Cancelled->value,
        'cancelled_by' => 'customer',
    ]);

    $this->clock->set(new DateTimeImmutable('2026-12-01T02:00:00+00:00'));

    $this->mockArtisan('appointments:expire-pending')
        ->expectsOutput('Citas pendientes expiradas: 0.')
        ->assertSuccessful();

    $this->assertDatabaseHas('appointments', [
        'id' => $confirmed->id,
        'status' => 'confirmed',
    ]);

    $this->assertDatabaseHas('appointments', [
        'id' => $cancelled->id,
        'status' => 'cancelled',
        'cancelled_by' => 'customer',
    ]);
});

it('expira pendientes de todos los tenants activos', function (): void {
    ($this->makePending)();

    $other = createBookingTenant('expiracion-otra.fadespace.test');
    $otherBarber = createBookingBarber($other, [
        'name' => 'Barbero Expiraciones',
        'phone' => '+573008880002',
    ]);
    [$otherCustomer] = createCustomerToken($other, ['phone' => '+573008880003']);

    setTenantContext($other);

    Appointment::factory()->create([
        'barber_id' => $otherBarber->id,
        'customer_id' => $otherCustomer->id,
        'status' => AppointmentStatus::Pending->value,
        'scheduled_date' => '2026-12-07',
        'scheduled_start' => '2026-12-07 15:00:00',
        'scheduled_end' => '2026-12-07 15:30:00',
    ]);

    $this->clock->set(new DateTimeImmutable('2026-12-01T02:00:00+00:00'));

    $this->mockArtisan('appointments:expire-pending')
        ->expectsOutput('Citas pendientes expiradas: 2.')
        ->assertSuccessful();

    $this->assertDatabaseCount('appointments', 2);
    $this->assertDatabaseMissing('appointments', ['status' => 'pending']);
});
