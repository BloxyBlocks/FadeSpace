<?php

declare(strict_types=1);

namespace App\Application\Dashboard;

use App\Application\Booking\Ports\AppointmentStore;
use App\Application\Catalog\Ports\ScheduleStore;
use App\Application\Identity\Ports\StaffStore;
use App\Application\Identity\StaffRecord;
use App\Application\Tenancy\Ports\TenantStore;
use App\Domain\Scheduling\AppointmentMetric;
use App\Domain\Scheduling\DailyMetricsCalculator;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\TenantId;
use App\Domain\Tenancy\Exceptions\TenantNotFound;
use DateTimeImmutable;
use DateTimeZone;

/**
 * KPIs del día: citas por estado y ocupación por silla (RF-39, T-153).
 *
 * La capacidad de cada silla se toma de su horario semanal; las citas se
 * leen del repositorio ya filtradas por tenant (C-03).
 */
final readonly class GetDailyMetrics
{
    public function __construct(
        private TenantStore $tenants,
        private AppointmentStore $appointments,
        private ScheduleStore $schedules,
        private StaffStore $staff,
        private DailyMetricsCalculator $calculator,
        private Clock $clock,
    ) {
    }

    public function handle(TenantId $tenantId, ?string $date = null): DashboardMetrics
    {
        $tenant = $this->tenants->findById($tenantId);

        if ($tenant === null) {
            throw TenantNotFound::forId($tenantId->value());
        }

        $timezone = new DateTimeZone($tenant->settings->timezone);
        $localDate = $this->resolveDate($date, $timezone);
        $weekday = (int) (new DateTimeImmutable($localDate, $timezone))->format('w');

        $barbers = $this->staff->listBarbers(false);
        $barberIds = array_map(
            static fn (StaffRecord $barber): int => $barber->id,
            $barbers,
        );

        $schedules = $this->schedules->listForBarbers($barberIds);
        $available = [];

        foreach ($schedules as $barberId => $windows) {
            $minutes = 0;

            foreach ($windows as $window) {
                if ($window->weekday !== $weekday) {
                    continue;
                }

                $minutes += self::minutesBetween($window->startTime, $window->endTime);
            }

            $available[$barberId] = $minutes;
        }

        $records = $this->appointments->listForDate(null, $localDate);
        $metrics = [];

        foreach ($records as $record) {
            $metrics[] = new AppointmentMetric(
                barberId: $record->barberId,
                start: $record->start,
                end: $record->end,
                status: $record->status,
            );
        }

        $names = [];

        foreach ($barbers as $barber) {
            $names[$barber->id] = $barber->name;
        }

        return new DashboardMetrics(
            date: $localDate,
            timezone: $tenant->settings->timezone,
            businessName: $tenant->businessName,
            metrics: $this->calculator->calculate($localDate, $metrics, $available),
            barberNames: $names,
        );
    }

    private function resolveDate(?string $date, DateTimeZone $timezone): string
    {
        if ($date === null || trim($date) === '') {
            return $this->clock->now()->setTimezone($timezone)->format('Y-m-d');
        }

        $normalized = trim($date);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $normalized) !== 1) {
            throw new DomainException('INVALID_DATE', 'La fecha debe usar el formato AAAA-MM-DD.', 422);
        }

        return $normalized;
    }

    private static function minutesBetween(string $start, string $end): int
    {
        [$startHour, $startMinute] = array_map('intval', explode(':', $start));
        [$endHour, $endMinute] = array_map('intval', explode(':', $end));

        return max(0, ($endHour * 60 + $endMinute) - ($startHour * 60 + $startMinute));
    }
}
