<?php

declare(strict_types=1);

use App\Domain\Scheduling\AppointmentStatus;
use App\Infrastructure\Persistence\Eloquent\Models\Appointment;
use App\Infrastructure\Persistence\Eloquent\Models\Customer;
use App\Livewire\Admin\Agenda;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->clock = freezeClock();

    $this->tenant = createBookingTenant('panel.fadespace.test');
    $this->admin = createTenantUser($this->tenant, [
        'name' => 'Administrador Panel',
        'phone' => '+573001112233',
        'role' => 'admin',
        'is_active' => true,
    ]);
    $this->barber = createBookingBarber($this->tenant, ['name' => 'Silla Uno']);
    $this->service = createBookingService($this->tenant);
    scheduleBarber($this->tenant, $this->barber, 1, '09:00', '12:00');

    setTenantContext($this->tenant);
    $this->customer = Customer::factory()->create([
        'name' => 'Cliente Agenda',
        'phone' => '+573005550001',
    ]);
});

it('crea una cita manual desde la agenda reutilizando ConfirmAppointment', function (): void {
    Livewire::actingAs($this->admin)
        ->test(Agenda::class)
        ->set('date', '2026-12-07')
        ->call('openCreate')
        ->set('customerName', 'Cliente Panel')
        ->set('customerPhone', '3001234567')
        ->set('barberId', $this->barber->id)
        ->set('serviceIds', [$this->service->id])
        ->set('start', '2026-12-07T09:00')
        ->call('create')
        ->assertHasNoErrors()
        ->assertSet('showForm', false)
        ->assertSee('Cliente Panel');

    $this->assertDatabaseHas('appointments', [
        'barber_id' => $this->barber->id,
        'status' => AppointmentStatus::Confirmed->value,
        'scheduled_date' => '2026-12-07 00:00:00',
        'scheduled_start' => '2026-12-07 14:00:00',
        'scheduled_end' => '2026-12-07 14:30:00',
        'source' => 'admin',
    ]);
});

it('rechaza una cita que se cruza con otra existente', function (): void {
    Appointment::factory()->create([
        'barber_id' => $this->barber->id,
        'customer_id' => $this->customer->id,
        'status' => AppointmentStatus::Confirmed->value,
        'scheduled_date' => '2026-12-07',
        'scheduled_start' => '2026-12-07 14:00:00',
        'scheduled_end' => '2026-12-07 14:30:00',
    ]);

    Livewire::actingAs($this->admin)
        ->test(Agenda::class)
        ->set('date', '2026-12-07')
        ->call('openCreate')
        ->set('customerName', 'Cliente Solapado')
        ->set('customerPhone', '3009876543')
        ->set('barberId', $this->barber->id)
        ->set('serviceIds', [$this->service->id])
        ->set('start', '2026-12-07T09:00')
        ->call('create')
        ->assertSee('La franja ya no está disponible');

    expect(Appointment::query()->count())->toBe(1);
});

it('mueve una cita a otra franja libre', function (): void {
    $appointment = Appointment::factory()->create([
        'barber_id' => $this->barber->id,
        'customer_id' => $this->customer->id,
        'status' => AppointmentStatus::Confirmed->value,
        'scheduled_date' => '2026-12-07',
        'scheduled_start' => '2026-12-07 14:00:00',
        'scheduled_end' => '2026-12-07 14:30:00',
    ]);

    Livewire::actingAs($this->admin)
        ->test(Agenda::class)
        ->set('date', '2026-12-07')
        ->call('startMove', $appointment->id)
        ->assertSet('movingId', $appointment->id)
        ->set('moveStart', '2026-12-07T10:00')
        ->call('move')
        ->assertHasNoErrors()
        ->assertSet('movingId', null);

    $this->assertDatabaseHas('appointments', [
        'id' => $appointment->id,
        'scheduled_start' => '2026-12-07 15:00:00',
        'scheduled_end' => '2026-12-07 15:30:00',
    ]);
});

it('cancela una cita como administrador y conserva el motivo', function (): void {
    $appointment = Appointment::factory()->create([
        'barber_id' => $this->barber->id,
        'customer_id' => $this->customer->id,
        'status' => AppointmentStatus::Confirmed->value,
        'scheduled_date' => '2026-12-07',
        'scheduled_start' => '2026-12-07 14:00:00',
        'scheduled_end' => '2026-12-07 14:30:00',
    ]);

    Livewire::actingAs($this->admin)
        ->test(Agenda::class)
        ->set('date', '2026-12-07')
        ->call('cancel', $appointment->id)
        ->assertHasNoErrors()
        ->assertSee('Cita cancelada.');

    $this->assertDatabaseHas('appointments', [
        'id' => $appointment->id,
        'status' => AppointmentStatus::Cancelled->value,
        'cancelled_by' => 'admin',
    ]);

    $this->assertDatabaseHas('audit_logs', [
        'tenant_id' => $this->tenant->id,
        'action' => 'appointment.cancelled',
        'entity_id' => (string) $appointment->id,
    ]);
});

it('muestra las sillas del día con sus citas', function (): void {
    Appointment::factory()->create([
        'barber_id' => $this->barber->id,
        'customer_id' => $this->customer->id,
        'status' => AppointmentStatus::Confirmed->value,
        'scheduled_date' => '2026-12-07',
        'scheduled_start' => '2026-12-07 14:00:00',
        'scheduled_end' => '2026-12-07 14:30:00',
    ]);

    Livewire::actingAs($this->admin)
        ->test(Agenda::class)
        ->set('date', '2026-12-07')
        ->assertSee('Silla Uno')
        ->assertSee('09:00–09:30')
        ->assertSee('Cliente Agenda')
        ->assertSee('Sin servicios');
});
