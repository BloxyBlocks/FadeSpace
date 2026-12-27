<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

/**
 * Calcula los KPIs del día a partir de citas y capacidad de las sillas
 * (RF-39, T-153).
 *
 * La capacidad de cada silla son los minutos de su horario para el día de la
 * semana de la fecha analizada. Una cita cancelada o marcada como `no_show`
 * cuenta en los totales por estado, pero no consume capacidad.
 */
final class DailyMetricsCalculator
{
    /**
     * @param  list<AppointmentMetric>  $appointments
     * @param  array<int, int>  $availableMinutesByBarber
     */
    public function calculate(
        string $date,
        array $appointments,
        array $availableMinutesByBarber,
    ): DailyMetrics {
        $counts = [
            AppointmentStatus::Pending->value => 0,
            AppointmentStatus::Confirmed->value => 0,
            AppointmentStatus::InChair->value => 0,
            AppointmentStatus::Completed->value => 0,
            AppointmentStatus::Cancelled->value => 0,
            AppointmentStatus::NoShow->value => 0,
        ];

        /** @var array<int, int> $booked */
        $booked = [];

        /** @var array<int, int> $appointmentCount */
        $appointmentCount = [];

        foreach ($appointments as $appointment) {
            $counts[$appointment->status->value]++;

            if (! $appointment->consumesChair()) {
                continue;
            }

            $booked[$appointment->barberId] = ($booked[$appointment->barberId] ?? 0)
                + $appointment->minutes();
            $appointmentCount[$appointment->barberId] = ($appointmentCount[$appointment->barberId] ?? 0) + 1;
        }

        $barberIds = array_unique(array_merge(
            array_keys($availableMinutesByBarber),
            array_keys($booked),
        ));

        sort($barberIds);

        /** @var array<int, ChairOccupancy> $chairs */
        $chairs = [];
        $totalBooked = 0;
        $totalAvailable = 0;

        foreach ($barberIds as $barberId) {
            $bookedMinutes = $booked[$barberId] ?? 0;
            $availableMinutes = $availableMinutesByBarber[$barberId] ?? 0;

            $chairs[$barberId] = new ChairOccupancy(
                barberId: $barberId,
                appointments: $appointmentCount[$barberId] ?? 0,
                bookedMinutes: $bookedMinutes,
                availableMinutes: $availableMinutes,
                occupancyPercentage: self::percentage($bookedMinutes, $availableMinutes),
            );

            $totalBooked += $bookedMinutes;
            $totalAvailable += $availableMinutes;
        }

        return new DailyMetrics(
            date: $date,
            appointmentsTotal: count($appointments),
            pending: $counts[AppointmentStatus::Pending->value],
            confirmed: $counts[AppointmentStatus::Confirmed->value],
            inChair: $counts[AppointmentStatus::InChair->value],
            completed: $counts[AppointmentStatus::Completed->value],
            cancelled: $counts[AppointmentStatus::Cancelled->value],
            noShows: $counts[AppointmentStatus::NoShow->value],
            bookedMinutes: $totalBooked,
            availableMinutes: $totalAvailable,
            occupancyPercentage: self::percentage($totalBooked, $totalAvailable),
            chairs: $chairs,
        );
    }

    public static function percentage(int $bookedMinutes, int $availableMinutes): float
    {
        if ($availableMinutes <= 0) {
            return 0.0;
        }

        return round($bookedMinutes / $availableMinutes * 100, 1);
    }
}
