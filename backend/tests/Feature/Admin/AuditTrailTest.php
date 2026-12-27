<?php

declare(strict_types=1);

use App\Application\Audit\AuditLogFilter;
use App\Application\Audit\GetAuditTrail;
use App\Domain\Shared\TenantId;
use App\Livewire\Admin\Audit;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->tenant = createTenant(['domain' => 'panel.fadespace.test']);
    $this->admin = createTenantUser($this->tenant, [
        'name' => 'Administrador Panel',
        'phone' => '+573001112233',
        'role' => 'admin',
        'is_active' => true,
    ]);

    $this->otherTenant = createTenant(['domain' => 'otra.fadespace.test']);

    $this->recordLog = function (
        string $tenantId,
        string $action,
        ?int $actorId = null,
        ?string $entityId = null,
        string $createdAt = '2026-12-07 14:00:00',
        string $entityType = 'appointment',
    ): void {
        DB::table('audit_logs')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $actorId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'before' => json_encode(['status' => 'confirmed']),
            'after' => json_encode(['status' => 'cancelled']),
            'ip' => '127.0.0.1',
            'created_at' => $createdAt,
        ]);
    };
});

it('solo muestra los eventos del tenant resuelto', function (): void {
    ($this->recordLog)($this->tenant->id, 'appointment.cancelled', $this->admin->id, 'propia-1');
    ($this->recordLog)($this->otherTenant->id, 'appointment.cancelled', null, 'ajena-1');

    setTenantContext($this->tenant);

    Livewire::actingAs($this->admin)
        ->test(Audit::class)
        ->assertSee('propia-1')
        ->assertDontSee('ajena-1')
        ->assertSee('Administrador Panel')
        ->assertSee('appointment.cancelled');
});

it('filtra por acción, entidad y rango de fechas', function (): void {
    ($this->recordLog)($this->tenant->id, 'appointment.cancelled', $this->admin->id, 'cita-1', '2026-12-07 14:00:00');
    ($this->recordLog)($this->tenant->id, 'settings.updated', $this->admin->id, 'tenant-1', '2026-12-08 09:00:00', 'tenant');

    $trail = app(GetAuditTrail::class);
    $tenantId = TenantId::fromString($this->tenant->id);

    $onlySettings = $trail->handle($tenantId, new AuditLogFilter(action: 'settings.updated'));
    expect($onlySettings->total)->toBe(1)
        ->and($onlySettings->entries[0]->action)->toBe('settings.updated')
        ->and($onlySettings->entries[0]->actorName)->toBe('Administrador Panel');

    $onlyAppointments = $trail->handle($tenantId, new AuditLogFilter(entityType: 'appointment'));
    expect($onlyAppointments->total)->toBe(1)
        ->and($onlyAppointments->entries[0]->entityId)->toBe('cita-1');

    $byDate = $trail->handle($tenantId, new AuditLogFilter(from: '2026-12-08', to: '2026-12-08'));
    expect($byDate->total)->toBe(1)
        ->and($byDate->entries[0]->action)->toBe('settings.updated');

    expect($trail->actions($tenantId))->toBe(['appointment.cancelled', 'settings.updated']);
});

it('pagina los resultados y calcula la última página', function (): void {
    for ($i = 1; $i <= 30; $i++) {
        DB::table('audit_logs')->insert([
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->admin->id,
            'action' => 'appointment.cancelled',
            'entity_type' => 'appointment',
            'entity_id' => 'cita-'.$i,
            'before' => null,
            'after' => null,
            'ip' => null,
            'created_at' => sprintf('2026-12-07 14:%02d:00', $i),
        ]);
    }

    $trail = app(GetAuditTrail::class);
    $tenantId = TenantId::fromString($this->tenant->id);

    $first = $trail->handle($tenantId, new AuditLogFilter(page: 1));
    $second = $trail->handle($tenantId, new AuditLogFilter(page: 2));

    expect($first->total)->toBe(30)
        ->and($first->entries)->toHaveCount(25)
        ->and($first->lastPage())->toBe(2)
        ->and($first->hasNext())->toBeTrue()
        ->and($first->hasPrevious())->toBeFalse()
        ->and($second->entries)->toHaveCount(5)
        ->and($second->hasPrevious())->toBeTrue()
        ->and($second->hasNext())->toBeFalse();
});

it('actualiza la vista al filtrar desde el panel', function (): void {
    ($this->recordLog)($this->tenant->id, 'appointment.cancelled', $this->admin->id, 'cita-1');
    ($this->recordLog)($this->tenant->id, 'settings.updated', $this->admin->id, 'tenant-1');

    setTenantContext($this->tenant);

    Livewire::actingAs($this->admin)
        ->test(Audit::class)
        ->set('action', 'settings.updated')
        ->assertSee('tenant-1')
        ->call('clearFilters')
        ->assertSet('action', '')
        ->assertSet('page', 1);
});
