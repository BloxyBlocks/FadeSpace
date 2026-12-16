<?php

declare(strict_types=1);

use App\Domain\Scheduling\AppointmentStatus;
use App\Infrastructure\Persistence\Eloquent\Models\Appointment;
use App\Infrastructure\Persistence\Eloquent\Models\Customer;
use App\Livewire\Admin\Dashboard;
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
    scheduleBarber($this->tenant, $this->barber, 1, '09:00', '12:00');

    setTenantContext($this->tenant);
    $this->customer = Customer::factory()->create([
        'name' => 'Cliente Métricas',
        'phone' => '+573005550001',
    ]);
});

function panelAppointment(
    int $barberId,
    int $customerId,
    string $start,
    string $end,
    AppointmentStatus $status,
): Appointment {
    return Appointment::factory()->create([
        'barber_id' => $barberId,
        'customer_id' => $customerId,
        'status' => $status->value,
        'scheduled_date' => substr($start, 0, 10),
        'scheduled_start' => $start,
        'scheduled_end' => $end,
    ]);
}

it('calcula los KPIs del día incluyendo cancelaciones y no-shows', function (): void {
    panelAppointment($this->barber->id, $this->customer->id, '2026-12-07 14:00:00', '2026-12-07 14:30:00', AppointmentStatus::Confirmed);
    panelAppointment($this->barber->id, $this->customer->id, '2026-12-07 15:00:00', '2026-12-07 15:30:00', AppointmentStatus::Completed);
    panelAppointment($this->barber->id, $this->customer->id, '2026-12-07 16:00:00', '2026-12-07 16:30:00', AppointmentStatus::Cancelled);
    panelAppointment($this->barber->id, $this->customer->id, '2026-12-07 17:00:00', '2026-12-07 17:30:00', AppointmentStatus::NoShow);

    setTenantContext($this->tenant);

    $metrics = app(App\Application\Dashboard\GetDailyMetrics::class)
        ->handle(App\Domain\Shared\TenantId::fromString($this->tenant->id), '2026-12-07')
        ->metrics;

    expect($metrics->appointmentsTotal)->toBe(4)
        ->and($metrics->confirmed)->toBe(1)
        ->and($metrics->completed)->toBe(1)
        ->and($metrics->cancelled)->toBe(1)
        ->and($metrics->noShows)->toBe(1)
        ->and($metrics->bookedMinutes)->toBe(60)
        ->and($metrics->availableMinutes)->toBe(180)
        ->and($metrics->occupancyPercentage)->toBe(33.3);

    Livewire::actingAs($this->admin)
        ->test(Dashboard::class)
        ->set('date', '2026-12-07')
        ->assertHasNoErrors()
        ->assertSee('Silla Uno')
        ->assertSee('33.3%')
        ->assertSee('60 de 180 min');
});

it('navega entre días y vuelve a hoy', function (): void {
    setTenantContext($this->tenant);

    $component = Livewire::actingAs($this->admin)
        ->test(Dashboard::class)
        ->set('date', '2026-12-07')
        ->call('nextDay')
        ->assertSet('date', '2026-12-08')
        ->call('previousDay')
        ->call('previousDay')
        ->assertSet('date', '2026-12-06')
        ->call('today')
        ->assertSet('date', '2026-11-30');

    expect($component)->not->toBeNull();
});
