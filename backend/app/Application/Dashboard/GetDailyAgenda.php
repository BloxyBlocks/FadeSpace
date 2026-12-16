<?php

declare(strict_types=1);

namespace App\Application\Dashboard;

use App\Application\Booking\AppointmentRecord;
use App\Application\Booking\Ports\AppointmentStore;
use App\Application\Identity\Ports\StaffStore;
use App\Application\Tenancy\Ports\TenantStore;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\TenantId;
use App\Domain\Tenancy\Exceptions\TenantNotFound;
use DateTimeZone;

/**
 * Agenda del día agrupada por silla (RF-17, US-06, T-152).
 */
final readonly class GetDailyAgenda
{
    public function __construct(
        private TenantStore $tenants,
        private AppointmentStore $appointments,
        private StaffStore $staff,
        private Clock $clock,
    ) {
    }

    public function handle(TenantId $tenantId, ?string $date = null): DailyAgenda
    {
        $tenant = $this->tenants->findById($tenantId);

        if ($tenant === null) {
            throw TenantNotFound::forId($tenantId->value());
        }

        $timezone = new DateTimeZone($tenant->settings->timezone);
        $localDate = $this->resolveDate($date, $timezone, $tenant->settings->timezone);

        /** @var array<int, list<AppointmentRecord>> $byBarber */
        $byBarber = [];

        foreach ($this->appointments->listForDate(null, $localDate) as $record) {
            $byBarber[$record->barberId][] = $record;
        }

        $barbers = $this->staff->listBarbers(true);
        $chairs = [];

        foreach ($barbers as $barber) {
            $records = $byBarber[$barber->id] ?? [];

            if (! $barber->isActive && $records === []) {
                continue;
            }

            $chairs[] = new AgendaChair(
                barberId: $barber->id,
                name: $barber->name,
                isActive: $barber->isActive,
                appointments: $records,
            );

            unset($byBarber[$barber->id]);
        }

        foreach ($byBarber as $barberId => $records) {
            $chairs[] = new AgendaChair(
                barberId: $barberId,
                name: sprintf('Silla #%d', $barberId),
                isActive: false,
                appointments: $records,
            );
        }

        usort(
            $chairs,
            static fn (AgendaChair $left, AgendaChair $right): int => strcmp($left->name, $right->name),
        );

        return new DailyAgenda(
            date: $localDate,
            timezone: $tenant->settings->timezone,
            chairs: $chairs,
        );
    }

    private function resolveDate(?string $date, DateTimeZone $timezone, string $timezoneName): string
    {
        if ($date === null || trim($date) === '') {
            return $this->clock->now()->setTimezone($timezone)->format('Y-m-d');
        }

        $normalized = trim($date);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $normalized) !== 1) {
            throw new DomainException(
                'INVALID_DATE',
                sprintf('La fecha debe usar el formato AAAA-MM-DD (%s).', $timezoneName),
                422,
            );
        }

        return $normalized;
    }
}
