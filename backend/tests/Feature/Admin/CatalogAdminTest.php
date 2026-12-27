<?php

declare(strict_types=1);

use App\Infrastructure\Persistence\Eloquent\Models\BarberSchedule;
use App\Infrastructure\Persistence\Eloquent\Models\Service;
use App\Infrastructure\Persistence\Eloquent\Models\Tenant;
use App\Livewire\Admin\Barbers;
use App\Livewire\Admin\Schedules;
use App\Livewire\Admin\Services;
use App\Livewire\Admin\Settings;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->tenant = createBookingTenant('panel.fadespace.test');
    $this->admin = createTenantUser($this->tenant, [
        'name' => 'Administrador Panel',
        'phone' => '+573001112233',
        'role' => 'admin',
        'is_active' => true,
    ]);
    $this->barber = createBookingBarber($this->tenant, ['name' => 'Silla Uno']);

    setTenantContext($this->tenant);
});

it('crea un barbero desde el panel y respeta el teléfono E.164', function (): void {
    Livewire::actingAs($this->admin)
        ->test(Barbers::class)
        ->call('openCreate')
        ->set('name', 'Barbero Nuevo')
        ->set('phone', '3005558899')
        ->set('password', 'ClaveSegura123!')
        ->set('commissionType', 'percentage')
        ->set('commissionRate', '35')
        ->call('create')
        ->assertHasNoErrors()
        ->assertSet('showForm', false);

    $this->assertDatabaseHas('users', [
        'tenant_id' => $this->tenant->id,
        'name' => 'Barbero Nuevo',
        'phone' => '+573005558899',
        'role' => 'barber',
        'is_active' => true,
    ]);

    $this->assertDatabaseHas('audit_logs', [
        'tenant_id' => $this->tenant->id,
        'action' => 'staff.created',
    ]);
});

it('edita el perfil de un barbero y alterna su estado', function (): void {
    Livewire::actingAs($this->admin)
        ->test(Barbers::class)
        ->call('edit', $this->barber->id)
        ->assertSet('editingId', $this->barber->id)
        ->set('editName', 'Silla Renombrada')
        ->set('editCommissionRate', '42')
        ->call('update')
        ->assertHasNoErrors()
        ->call('toggleActive', $this->barber->id)
        ->assertSee('desactivado');

    $this->assertDatabaseHas('users', [
        'id' => $this->barber->id,
        'name' => 'Silla Renombrada',
        'commission_rate' => '42.00',
        'is_active' => false,
    ]);
});

it('crea, actualiza y desactiva servicios del catálogo', function (): void {
    Livewire::actingAs($this->admin)
        ->test(Services::class)
        ->call('openCreate')
        ->set('name', 'Barba premium')
        ->set('price', '18000')
        ->set('durationMinutes', 20)
        ->set('bufferMinutes', 5)
        ->call('create')
        ->assertHasNoErrors();

    $service = Service::query()->where('name', 'Barba premium')->firstOrFail();

    Livewire::actingAs($this->admin)
        ->test(Services::class)
        ->call('edit', $service->id)
        ->set('editPrice', '20000')
        ->call('update')
        ->assertHasNoErrors()
        ->call('toggleActive', $service->id);

    $this->assertDatabaseHas('services', [
        'id' => $service->id,
        'price' => '20000.00',
        'is_active' => false,
    ]);
});

it('reemplaza el horario semanal de un barbero', function (): void {
    Livewire::actingAs($this->admin)
        ->test(Schedules::class)
        ->assertSet('barberId', $this->barber->id)
        ->call('addWindow')
        ->set('windows.0.weekday', 1)
        ->set('windows.0.starts_at', '09:00')
        ->set('windows.0.ends_at', '11:30')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Horario actualizado.');

    expect(BarberSchedule::query()->where('barber_id', $this->barber->id)->count())->toBe(1);

    $this->assertDatabaseHas('barber_schedules', [
        'barber_id' => $this->barber->id,
        'weekday' => 1,
        'start_time' => '09:00:00',
        'end_time' => '11:30:00',
    ]);
});

it('explica por qué un horario queda fuera del horario de atención', function (): void {
    Livewire::actingAs($this->admin)
        ->test(Schedules::class)
        ->call('addWindow')
        ->set('windows.0.weekday', 1)
        ->set('windows.0.starts_at', '09:00')
        ->set('windows.0.ends_at', '23:30')
        ->call('save')
        ->assertSee('debe estar dentro del horario de atención');

    expect(BarberSchedule::query()->count())->toBe(0);
});

it('no permite franjas traslapadas en el mismo día', function (): void {
    Livewire::actingAs($this->admin)
        ->test(Schedules::class)
        ->call('addWindow')
        ->set('windows.0.weekday', 1)
        ->set('windows.0.starts_at', '09:00')
        ->set('windows.0.ends_at', '11:00')
        ->call('addWindow')
        ->set('windows.1.weekday', 1)
        ->set('windows.1.starts_at', '10:00')
        ->set('windows.1.ends_at', '12:00')
        ->call('save')
        ->assertSee('no pueden traslaparse');

    expect(BarberSchedule::query()->count())->toBe(0);
});

it('guarda la configuración del tenant y la audita', function (): void {
    Livewire::actingAs($this->admin)
        ->test(Settings::class)
        ->set('graceMinutes', 20)
        ->set('primaryColor', '#112233')
        ->set('paymentMethods', ['cash', 'nequi'])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Configuración guardada.');

    /** @var Tenant $tenant */
    $tenant = Tenant::query()->findOrFail($this->tenant->id);

    expect($tenant->settings['grace_minutes'])->toBe(20)
        ->and($tenant->settings['payment_methods'])->toBe(['cash', 'nequi'])
        ->and($tenant->settings['brand']['primary_color'])->toBe('#112233');

    $this->assertDatabaseHas('audit_logs', [
        'tenant_id' => $this->tenant->id,
        'action' => 'settings.updated',
    ]);
});

it('valida el formato de los colores de marca antes de guardar', function (): void {
    Livewire::actingAs($this->admin)
        ->test(Settings::class)
        ->set('primaryColor', 'azul')
        ->call('save')
        ->assertHasErrors('primaryColor');

    expect(Tenant::query()->findOrFail($this->tenant->id)->settings['brand']['primary_color'])
        ->toBe('#0F172A');
});
