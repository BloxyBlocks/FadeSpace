<?php

declare(strict_types=1);

use App\Domain\Catalog\ScheduleWindow;
use App\Domain\Scheduling\AvailabilityCalculator;
use App\Domain\Scheduling\ServiceDuration;
use App\Domain\Shared\TimeRange;
use App\Domain\Tenancy\TenantSettings;

/**
 * @param  array<string, mixed>  $overrides
 */
function availabilitySettings(array $overrides = []): TenantSettings
{
    $defaults = TenantSettings::defaults()->toArray();

    return TenantSettings::fromArray(array_replace($defaults, $overrides));
}

it('calcula franjas dentro del horario del barbero y del negocio', function (): void {
    $calculator = new AvailabilityCalculator();
    $settings = availabilitySettings();

    $slots = $calculator->calculate(
        new DateTimeImmutable('2026-12-07', new DateTimeZone('America/Bogota')),
        $settings,
        [new ScheduleWindow(1, '09:00', '12:00')],
        [new ServiceDuration(30, 10)],
        [],
        new DateTimeImmutable('2026-12-07T13:00:00Z'),
    );

    $bogota = new DateTimeZone('America/Bogota');

    expect($slots)->toHaveCount(10)
        ->and($slots[0]->range->start->setTimezone($bogota)->format('H:i'))->toBe('09:00')
        ->and($slots[9]->range->start->setTimezone($bogota)->format('H:i'))->toBe('11:15')
        ->and($slots[0]->range->durationMinutes())->toBe(40);
});

it('excluye citas, bloqueos y holds que se traslapan', function (): void {
    $calculator = new AvailabilityCalculator();
    $settings = availabilitySettings();

    $slots = $calculator->calculate(
        new DateTimeImmutable('2026-12-07', new DateTimeZone('America/Bogota')),
        $settings,
        [new ScheduleWindow(1, '09:00', '12:00')],
        [new ServiceDuration(30, 10)],
        [TimeRange::fromStrings('2026-12-07T15:00:00Z', '2026-12-07T15:30:00Z')],
        new DateTimeImmutable('2026-12-07T13:00:00Z'),
    );

    $bogota = new DateTimeZone('America/Bogota');

    expect(array_map(
        static fn ($slot): string => $slot->range->start->setTimezone($bogota)->format('H:i'),
        $slots,
    ))->toBe(['09:00', '09:15', '10:30', '10:45', '11:00', '11:15']);
});

it('respeta la antelación mínima y máxima', function (): void {
    $calculator = new AvailabilityCalculator();
    $settings = availabilitySettings();

    $slots = $calculator->calculate(
        new DateTimeImmutable('2026-12-07', new DateTimeZone('America/Bogota')),
        $settings,
        [new ScheduleWindow(1, '09:00', '12:00')],
        [new ServiceDuration(30, 10)],
        [],
        new DateTimeImmutable('2026-12-07T14:10:00Z'),
    );

    expect($slots[0]->range->start->setTimezone(new DateTimeZone('America/Bogota'))->format('H:i'))->toBe('09:45');

    expect($calculator->calculate(
        new DateTimeImmutable('2027-01-20', new DateTimeZone('America/Bogota')),
        $settings,
        [new ScheduleWindow(3, '09:00', '12:00')],
        [new ServiceDuration(30)],
        [],
        new DateTimeImmutable('2026-12-07T14:00:00Z'),
    ))->toBe([]);
});

it('devuelve vacío en días cerrados o sin horario del barbero', function (): void {
    $calculator = new AvailabilityCalculator();
    $settings = availabilitySettings();

    expect($calculator->calculate(
        new DateTimeImmutable('2026-12-06', new DateTimeZone('America/Bogota')),
        $settings,
        [new ScheduleWindow(0, '09:00', '12:00')],
        [new ServiceDuration(30)],
        [],
        new DateTimeImmutable('2026-12-01T00:00:00Z'),
    ))->toBe([]);

    expect($calculator->calculate(
        new DateTimeImmutable('2026-12-07', new DateTimeZone('America/Bogota')),
        $settings,
        [],
        [new ServiceDuration(30)],
        [],
        new DateTimeImmutable('2026-12-01T00:00:00Z'),
    ))->toBe([]);
});

it('aplica la duración ocupada de varios servicios y el mayor buffer una vez', function (): void {
    $calculator = new AvailabilityCalculator();
    $slots = $calculator->calculate(
        new DateTimeImmutable('2026-12-07', new DateTimeZone('America/Bogota')),
        availabilitySettings(),
        [new ScheduleWindow(1, '09:00', '10:00')],
        [new ServiceDuration(20, 5), new ServiceDuration(15, 10)],
        [],
        new DateTimeImmutable('2026-12-07T13:00:00Z'),
    );

    expect($slots[0]->range->durationMinutes())->toBe(45);
});
