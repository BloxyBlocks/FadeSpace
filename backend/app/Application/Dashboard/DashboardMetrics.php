<?php

declare(strict_types=1);

namespace App\Application\Dashboard;

use App\Domain\Scheduling\DailyMetrics;

/**
 * Resultado de los KPIs del día para el dashboard (RF-39, T-153).
 */
final readonly class DashboardMetrics
{
    /**
     * @param  array<int, string>  $barberNames
     */
    public function __construct(
        public string $date,
        public string $timezone,
        public string $businessName,
        public DailyMetrics $metrics,
        public array $barberNames,
    ) {
    }

    public function nameFor(int $barberId): string
    {
        return $this->barberNames[$barberId] ?? sprintf('Silla #%d', $barberId);
    }
}
