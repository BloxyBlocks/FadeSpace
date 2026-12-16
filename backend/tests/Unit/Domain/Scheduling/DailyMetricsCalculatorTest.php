<?php

declare(strict_types=1);

use App\Domain\Scheduling\AppointmentMetric;
use App\Domain\Scheduling\AppointmentStatus;
use App\Domain\Scheduling\DailyMetricsCalculator;

function appointmentMetric(
    int $barberId,
    string $start,
    string $end,
    AppointmentStatus $status,
): AppointmentMetric {
    return new AppointmentMetric(
        barberId: $barberId,
        start: new DateTimeImmutable($start),
        end: new DateTimeImmutable($end),
        status: $status,
    );
}

it('cuenta citas por estado y calcula la ocupación de la jornada', function (): void {
    $appointments = [
        appointmentMetric(1, '2026-12-07 14:00:00', '2026-12-07 14:30:00', AppointmentStatus::Pending),
        appointmentMetric(1, '2026-12-07 15:00:00', '2026-12-07 16:00:00', AppointmentStatus::Confirmed),
        appointmentMetric(1, '2026-12-07 16:00:00', '2026-12-07 16:30:00', AppointmentStatus::InChair),
        appointmentMetric(1, '2026-12-07 17:00:00', '2026-12-07 17:45:00', AppointmentStatus::Completed),
        appointmentMetric(1, '2026-12-07 18:00:00', '2026-12-07 18:30:00', AppointmentStatus::Cancelled),
        appointmentMetric(1, '2026-12-07 19:00:00', '2026-12-07 19:30:00', AppointmentStatus::NoShow),
    ];

    $metrics = (new DailyMetricsCalculator())->calculate('2026-12-07', $appointments, [1 => 480]);

    expect($metrics->appointmentsTotal)->toBe(6)
        ->and($metrics->pending)->toBe(1)
        ->and($metrics->confirmed)->toBe(1)
        ->and($metrics->inChair)->toBe(1)
        ->and($metrics->completed)->toBe(1)
        ->and($metrics->cancelled)->toBe(1)
        ->and($metrics->noShows)->toBe(1)
        ->and($metrics->bookedMinutes)->toBe(165)
        ->and($metrics->availableMinutes)->toBe(480)
        ->and($metrics->occupancyPercentage)->toBe(34.4)
        ->and($metrics->attended())->toBe(2)
        ->and($metrics->activeAppointments())->toBe(3)
        ->and($metrics->chairs[1]->appointments)->toBe(4)
        ->and($metrics->chairs[1]->bookedMinutes)->toBe(165)
        ->and($metrics->chairs[1]->occupancyPercentage)->toBe(34.4);
});

it('incluye sillas sin citas y trata una capacidad cero como ocupación cero', function (): void {
    $metrics = (new DailyMetricsCalculator())->calculate(
        '2026-12-07',
        [appointmentMetric(3, '2026-12-07 14:00:00', '2026-12-07 14:30:00', AppointmentStatus::Confirmed)],
        [2 => 300, 3 => 0],
    );

    expect($metrics->chairs)->toHaveCount(2)
        ->and($metrics->chairs[2]->appointments)->toBe(0)
        ->and($metrics->chairs[2]->occupancyPercentage)->toBe(0.0)
        ->and($metrics->chairs[3]->bookedMinutes)->toBe(30)
        ->and($metrics->chairs[3]->occupancyPercentage)->toBe(0.0)
        ->and($metrics->occupancyPercentage)->toBe(10.0)
        ->and($metrics->availableMinutes)->toBe(300);
});

it('mide la ocupación sobre las citas que consumen la silla', function (): void {
    $metrics = (new DailyMetricsCalculator())->calculate(
        '2026-12-07',
        [
            appointmentMetric(1, '2026-12-07 14:00:00', '2026-12-07 15:00:00', AppointmentStatus::Completed),
            appointmentMetric(1, '2026-12-07 15:00:00', '2026-12-07 16:00:00', AppointmentStatus::Cancelled),
            appointmentMetric(1, '2026-12-07 16:00:00', '2026-12-07 17:00:00', AppointmentStatus::NoShow),
        ],
        [1 => 240],
    );

    expect($metrics->chairs[1]->appointments)->toBe(1)
        ->and($metrics->chairs[1]->bookedMinutes)->toBe(60)
        ->and($metrics->chairs[1]->occupancyPercentage)->toBe(25.0)
        ->and($metrics->appointmentsTotal)->toBe(3);
});

it('no divide entre cero al calcular porcentajes', function (): void {
    expect(DailyMetricsCalculator::percentage(30, 0))->toBe(0.0)
        ->and(DailyMetricsCalculator::percentage(30, -10))->toBe(0.0)
        ->and(DailyMetricsCalculator::percentage(60, 240))->toBe(25.0)
        ->and(DailyMetricsCalculator::percentage(1, 3))->toBe(33.3);
});
