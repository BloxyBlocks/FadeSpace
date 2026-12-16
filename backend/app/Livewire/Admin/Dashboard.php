<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Application\Dashboard\DashboardMetrics;
use App\Application\Dashboard\GetDailyMetrics;
use App\Livewire\Concerns\InteractsWithDashboard;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Tablero de KPIs del día (RF-39, T-153).
 */
#[Layout('components.layouts.app')]
#[Title('Resumen del día')]
final class Dashboard extends Component
{
    use InteractsWithDashboard;

    public string $date = '';

    public function mount(): void
    {
        $this->date = $this->localToday();
    }

    public function previousDay(): void
    {
        $this->date = $this->shift(-1);
    }

    public function nextDay(): void
    {
        $this->date = $this->shift(1);
    }

    public function today(): void
    {
        $this->date = $this->localToday();
    }

    public function render(GetDailyMetrics $metrics): View
    {
        /** @var DashboardMetrics $dashboard */
        $dashboard = $metrics->handle($this->tenantId(), $this->date);

        return view('livewire.admin.dashboard', [
            'dashboard' => $dashboard,
        ]);
    }

    private function shift(int $days): string
    {
        return (new \DateTimeImmutable($this->date === '' ? $this->localToday() : $this->date, $this->timezone()))
            ->modify(sprintf('%+d days', $days))
            ->format('Y-m-d');
    }
}
