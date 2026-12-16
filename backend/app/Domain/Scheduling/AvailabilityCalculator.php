<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\Catalog\ScheduleWindow;
use App\Domain\Shared\TimeRange;
use App\Domain\Tenancy\TenantSettings;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Calcula las franjas reservables de un barbero para una fecha local (RF-08).
 *
 * Es PHP puro: recibe horarios, ocupaciones y el reloj ya resueltos por la capa
 * de aplicación. Aplica RN-07 (cuadrícula), RN-08 (duración + buffer),
 * RN-09 (citas/bloqueos/holds) y RN-10 (horario y antelaciones).
 */
final readonly class AvailabilityCalculator
{
    public function __construct(private SlotGrid $grid = new SlotGrid())
    {
    }

    /**
     * @param  list<ScheduleWindow>  $schedules  Franjas semanales del barbero (hora local)
     * @param  list<ServiceDuration>  $services
     * @param  list<TimeRange>  $busyRanges  Citas activas, bloqueos y holds (UTC)
     * @return list<Slot>
     */
    public function calculate(
        DateTimeImmutable $date,
        TenantSettings $settings,
        array $schedules,
        array $services,
        array $busyRanges,
        DateTimeImmutable $now,
    ): array {
        if ($services === []) {
            return [];
        }

        $occupiedMinutes = ServiceDuration::occupiedMinutes($services);
        $timezone = new DateTimeZone($settings->timezone);
        $localDay = $date->setTimezone($timezone)->setTime(0, 0);
        $nowLocal = $now->setTimezone($timezone);

        if ($localDay < $nowLocal->setTime(0, 0)) {
            return [];
        }

        $maxDay = $nowLocal->setTime(0, 0)->modify(sprintf('+%d days', $settings->maxAdvanceDays));

        if ($localDay > $maxDay) {
            return [];
        }

        $businessDay = $settings->businessHours->forWeekday((int) $localDay->format('w'));

        if (! $businessDay->isOpen) {
            return [];
        }

        $businessStart = self::atTime($localDay, $businessDay->opensAt);
        $businessEnd = self::atTime($localDay, $businessDay->closesAt);
        $earliestStart = $now->modify(sprintf('+%d minutes', $settings->minAdvanceMinutes));
        $weekday = $businessDay->weekday;

        /** @var array<int, Slot> $slots */
        $slots = [];

        foreach ($schedules as $schedule) {
            if ($schedule->weekday !== $weekday) {
                continue;
            }

            $windowStart = self::atTime($localDay, $schedule->startsAt);
            $windowEnd = self::atTime($localDay, $schedule->endsAt);

            if ($windowStart < $businessStart) {
                $windowStart = $businessStart;
            }

            if ($windowEnd > $businessEnd) {
                $windowEnd = $businessEnd;
            }

            if ($windowStart >= $windowEnd) {
                continue;
            }

            $utc = new DateTimeZone('UTC');

            foreach ($this->grid->starts(
                $windowStart,
                $windowEnd,
                $settings->slotGridMinutes,
                $occupiedMinutes,
            ) as $startLocal) {
                $start = $startLocal->setTimezone($utc);

                if ($start < $earliestStart) {
                    continue;
                }

                $end = $start->modify(sprintf('+%d minutes', $occupiedMinutes));
                $range = new TimeRange($start, $end);

                foreach ($busyRanges as $busy) {
                    if ($range->overlaps($busy)) {
                        continue 2;
                    }
                }

                $slots[$start->getTimestamp()] = new Slot($range);
            }
        }

        ksort($slots);

        return array_values($slots);
    }

    /**
     * Comprueba si un rango exacto sería ofrecido por el calculador.
     *
     * @param  list<ScheduleWindow>  $schedules
     * @param  list<ServiceDuration>  $services
     * @param  list<TimeRange>  $busyRanges
     */
    public function isBookable(
        DateTimeImmutable $start,
        TenantSettings $settings,
        array $schedules,
        array $services,
        array $busyRanges,
        DateTimeImmutable $now,
    ): bool {
        $timezone = new DateTimeZone($settings->timezone);
        $localDay = $start->setTimezone($timezone)->setTime(0, 0);

        foreach ($this->calculate($localDay, $settings, $schedules, $services, $busyRanges, $now) as $slot) {
            if ($slot->range->start->getTimestamp() === $start->getTimestamp()) {
                return true;
            }
        }

        return false;
    }

    private static function atTime(DateTimeImmutable $day, string $time): DateTimeImmutable
    {
        return $day->setTime((int) substr($time, 0, 2), (int) substr($time, 3, 2));
    }
}
