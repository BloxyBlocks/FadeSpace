<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Application\Booking\Ports\AppointmentStore;
use App\Application\Booking\Ports\SlotHoldStore;
use App\Application\Catalog\BarberScheduleRecord;
use App\Application\Catalog\Ports\ScheduleStore;
use App\Application\Catalog\Ports\TimeBlockStore;
use App\Application\Identity\Ports\StaffStore;
use App\Application\Identity\StaffRecord;
use App\Application\Tenancy\Ports\TenantStore;
use App\Domain\Catalog\ScheduleWindow;
use App\Domain\Identity\Exceptions\StaffNotFound;
use App\Domain\Scheduling\AvailabilityCalculator;
use App\Domain\Scheduling\ServiceDuration;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\TenantId;
use App\Domain\Shared\TimeRange;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Revalida dentro de la transacción que una franja concreta siga siendo
 * reservable (RN-09, RN-13). Es la autoridad final junto al *lock* del barbero.
 */
final readonly class ResolveBookableSlot
{
    public function __construct(
        private TenantStore $tenants,
        private StaffStore $staff,
        private ScheduleStore $schedules,
        private TimeBlockStore $blocks,
        private AppointmentStore $appointments,
        private SlotHoldStore $holds,
        private AvailabilityCalculator $calculator,
        private Clock $clock,
    ) {
    }

    /**
     * @param  list<ServiceDuration>  $durations
     */
    public function forBarber(
        TenantId $tenantId,
        int $barberId,
        array $durations,
        DateTimeImmutable $start,
        ?string $excludeHoldId = null,
        ?int $exceptAppointmentId = null,
    ): TimeRange {
        $tenant = $this->tenants->findById($tenantId);

        if ($tenant === null) {
            throw new DomainException('TENANT_NOT_FOUND', 'La barbería no existe.', 404);
        }

        $barber = $this->staff->findById($barberId);

        if (! $barber instanceof StaffRecord || ! $barber->isBarber() || ! $barber->isActive) {
            throw new StaffNotFound();
        }

        $timezone = new DateTimeZone($tenant->settings->timezone);
        $localDay = $start->setTimezone($timezone)->setTime(0, 0);
        $localDate = $localDay->format('Y-m-d');
        $utc = new DateTimeZone('UTC');
        $dayStart = $localDay->setTimezone($utc);
        $dayEnd = $localDay->modify('+1 day')->setTimezone($utc);

        $schedules = $this->schedules->listForBarbers([$barberId])[$barberId] ?? [];
        $blocks = $this->blocks->listForBarbersBetween([$barberId], $dayStart, $dayEnd)[$barberId] ?? [];
        $appointments = $this->appointments->listActiveForBarbersOnDate([$barberId], $localDate);

        $busy = [];

        foreach ($appointments as $appointment) {
            if ($appointment->id === $exceptAppointmentId) {
                continue;
            }

            $busy[] = new TimeRange($appointment->start, $appointment->end);
        }

        foreach ($blocks as $block) {
            $busy[] = new TimeRange($block->startsAt, $block->endsAt);
        }

        foreach ($this->holds->listForBarber($barberId, $localDate) as $hold) {
            if ($hold->id === $excludeHoldId) {
                continue;
            }

            $busy[] = $hold->range;
        }

        $slots = $this->calculator->calculate(
            $localDay,
            $tenant->settings,
            $this->windows($schedules),
            $durations,
            $busy,
            $this->clock->now(),
        );

        foreach ($slots as $slot) {
            if ($slot->range->start->getTimestamp() === $start->getTimestamp()) {
                return $slot->range;
            }
        }

        throw new DomainException(
            'SLOT_TAKEN',
            'La franja ya no está disponible. Elige otra.',
            409,
        );
    }

    /**
     * @param  list<BarberScheduleRecord>  $schedules
     * @return list<ScheduleWindow>
     */
    private function windows(array $schedules): array
    {
        return array_map(
            static fn (BarberScheduleRecord $schedule): ScheduleWindow => new ScheduleWindow(
                $schedule->weekday,
                $schedule->startTime,
                $schedule->endTime,
            ),
            $schedules,
        );
    }
}
