<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Application\Booking\Ports\AppointmentStore;
use App\Application\Booking\Ports\SlotHoldStore;
use App\Application\Catalog\BarberScheduleRecord;
use App\Application\Catalog\Ports\ScheduleStore;
use App\Application\Catalog\Ports\ServiceStore;
use App\Application\Catalog\Ports\TimeBlockStore;
use App\Application\Catalog\ServiceRecord;
use App\Application\Identity\Ports\StaffStore;
use App\Application\Identity\StaffRecord;
use App\Application\Tenancy\Ports\TenantStore;
use App\Domain\Catalog\ScheduleWindow;
use App\Domain\Identity\Exceptions\StaffNotFound;
use App\Domain\Scheduling\AvailabilityCalculator;
use App\Domain\Scheduling\BarberAvailability;
use App\Domain\Scheduling\ServiceDuration;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\TenantId;
use App\Domain\Shared\TimeRange;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Consulta de disponibilidad por servicio(s), barbero/fecha (RF-08, RNF-02).
 *
 * Carga horarios, bloqueos, citas y holds en lote para evitar N+1.
 */
final readonly class GetAvailability
{
    public function __construct(
        private TenantStore $tenants,
        private ServiceStore $services,
        private StaffStore $staff,
        private ScheduleStore $schedules,
        private TimeBlockStore $blocks,
        private AppointmentStore $appointments,
        private SlotHoldStore $holds,
        private AvailabilityCalculator $calculator,
        private Clock $clock,
    ) {
    }

    public function forDate(
        TenantId $tenantId,
        AvailabilityQuery $query,
        ?string $excludeHoldId = null,
    ): AvailabilityResult {
        $tenant = $this->tenants->findById($tenantId);

        if ($tenant === null) {
            throw new DomainException('TENANT_NOT_FOUND', 'La barbería no existe.', 404);
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $query->date) !== 1) {
            throw new DomainException('INVALID_DATE', 'La fecha debe usar el formato YYYY-MM-DD.', 422);
        }

        $services = $this->resolveServices($query->serviceIds);
        $serviceDurations = array_map(
            static fn (ServiceRecord $service): ServiceDuration => new ServiceDuration(
                $service->durationMinutes,
                $service->bufferMinutes,
            ),
            $services,
        );

        $barbers = $this->resolveBarbers($query->barberId);

        if ($barbers === []) {
            return new AvailabilityResult(
                $query->date,
                $tenant->settings->timezone,
                ServiceDuration::occupiedMinutes($serviceDurations),
                ServiceDuration::maxBuffer($serviceDurations),
                [],
                [],
            );
        }

        $barberIds = array_map(static fn (StaffRecord $barber): int => $barber->id, $barbers);
        $timezone = new DateTimeZone($tenant->settings->timezone);
        $localDay = new DateTimeImmutable($query->date.' 00:00:00', $timezone);
        $dayStart = $localDay->setTimezone(new DateTimeZone('UTC'));
        $dayEnd = $localDay->modify('+1 day')->setTimezone(new DateTimeZone('UTC'));

        $schedules = $this->schedules->listForBarbers($barberIds);
        $blocks = $this->blocks->listForBarbersBetween($barberIds, $dayStart, $dayEnd);
        $appointments = $this->appointments->listActiveForBarbersOnDate($barberIds, $query->date);
        $now = $this->clock->now();

        $candidates = [];
        $slotBarbers = [];

        foreach ($barbers as $barber) {
            $busy = [];

            foreach ($appointments as $appointment) {
                if ($appointment->barberId === $barber->id) {
                    $busy[] = new TimeRange($appointment->start, $appointment->end);
                }
            }

            foreach ($blocks[$barber->id] ?? [] as $block) {
                $busy[] = new TimeRange($block->startsAt, $block->endsAt);
            }

            foreach ($this->holds->listForBarber($barber->id, $query->date) as $hold) {
                if ($hold->id === $excludeHoldId) {
                    continue;
                }

                $busy[] = $hold->range;
            }

            $barberSlots = $this->calculator->calculate(
                $localDay,
                $tenant->settings,
                $this->scheduleWindows($schedules[$barber->id] ?? []),
                $serviceDurations,
                $busy,
                $now,
            );

            $candidates[] = new BarberAvailability($barber->id, $barberSlots);

            foreach ($barberSlots as $slot) {
                $key = $slot->range->start->getTimestamp();

                if (! isset($slotBarbers[$key])) {
                    $slotBarbers[$key] = new AvailabilitySlot($slot->range, []);
                }

                $slotBarbers[$key] = new AvailabilitySlot(
                    $slotBarbers[$key]->range,
                    [...$slotBarbers[$key]->barberIds, $barber->id],
                );
            }
        }

        ksort($slotBarbers);

        return new AvailabilityResult(
            date: $query->date,
            timezone: $tenant->settings->timezone,
            occupiedMinutes: ServiceDuration::occupiedMinutes($serviceDurations),
            bufferMinutes: ServiceDuration::maxBuffer($serviceDurations),
            barbers: array_map(
                static fn (StaffRecord $barber): AvailabilityBarber => new AvailabilityBarber($barber->id, $barber->name),
                $barbers,
            ),
            slots: array_values($slotBarbers),
        );
    }

    /**
     * @param  list<int>  $serviceIds
     * @return list<ServiceRecord>
     */
    private function resolveServices(array $serviceIds): array
    {
        $ids = array_values(array_unique($serviceIds));

        if ($ids === []) {
            throw new DomainException(
                'SERVICES_REQUIRED',
                'Selecciona al menos un servicio.',
                422,
            );
        }

        $found = $this->services->findMany($ids);

        foreach ($ids as $id) {
            if (! isset($found[$id]) || ! $found[$id]->isActive) {
                throw new DomainException(
                    'SERVICE_NOT_FOUND',
                    'Uno de los servicios no existe o está inactivo.',
                    404,
                );
            }
        }

        $services = [];

        foreach ($ids as $id) {
            $services[] = $found[$id];
        }

        return $services;
    }

    /**
     * @return list<StaffRecord>
     */
    private function resolveBarbers(?int $barberId): array
    {
        if ($barberId === null) {
            return $this->staff->listBarbers(false);
        }

        $barber = $this->staff->findById($barberId);

        if ($barber === null || ! $barber->isBarber() || ! $barber->isActive) {
            throw new StaffNotFound();
        }

        return [$barber];
    }

    /**
     * @param  list<BarberScheduleRecord>  $schedules
     * @return list<ScheduleWindow>
     */
    private function scheduleWindows(array $schedules): array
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
