<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Application\Audit\AuditLogFilter;
use App\Application\Audit\AuditLogPage;
use App\Application\Audit\GetAuditTrail;
use App\Livewire\Concerns\InteractsWithDashboard;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Vista de auditoría filtrable, solo para administradores (RF-38, US-21,
 * T-154). El tenant nunca se elige desde la interfaz: lo resuelve el dominio.
 */
#[Layout('components.layouts.app')]
#[Title('Auditoría')]
final class Audit extends Component
{
    use InteractsWithDashboard;

    public string $action = '';

    public string $entityType = '';

    public string $from = '';

    public string $to = '';

    public int $page = 1;

    public function updated(string $property): void
    {
        if (in_array($property, ['action', 'entityType', 'from', 'to'], true)) {
            $this->page = 1;
        }
    }

    public function previousPage(): void
    {
        $this->page = max(1, $this->page - 1);
    }

    public function nextPage(): void
    {
        $this->page++;
    }

    public function clearFilters(): void
    {
        $this->action = '';
        $this->entityType = '';
        $this->from = '';
        $this->to = '';
        $this->page = 1;
    }

    public function render(GetAuditTrail $trail): View
    {
        /** @var AuditLogPage $page */
        $page = $this->load($trail);

        if ($this->page > 1 && $this->page > $page->lastPage()) {
            $this->page = $page->lastPage();
            /** @var AuditLogPage $page */
            $page = $this->load($trail);
        }

        return view('livewire.admin.audit', [
            'logPage' => $page,
            'actions' => $trail->actions($this->tenantId()),
            'entityTypes' => ['user', 'tenant', 'appointment', 'service', 'customer'],
            'timezone' => $this->timezone()->getName(),
        ]);
    }

    private function load(GetAuditTrail $trail): AuditLogPage
    {
        return $trail->handle($this->tenantId(), new AuditLogFilter(
            action: $this->action === '' ? null : $this->action,
            entityType: $this->entityType === '' ? null : $this->entityType,
            from: $this->from === '' ? null : $this->from,
            to: $this->to === '' ? null : $this->to,
            page: $this->page,
            perPage: 25,
        ));
    }
}
