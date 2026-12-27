<?php

declare(strict_types=1);

use App\Domain\Scheduling\BarberAvailability;
use App\Domain\Scheduling\FirstAvailableSelector;
use App\Domain\Scheduling\Slot;
use App\Domain\Shared\TimeRange;

function slotAt(string $start, int $minutes = 30): Slot
{
    return new Slot(TimeRange::fromStrings(
        (new DateTimeImmutable($start))->format(DATE_ATOM),
        (new DateTimeImmutable($start))->modify(sprintf('+%d minutes', $minutes))->format(DATE_ATOM),
    ));
}

it('elige la franja más temprana entre barberos', function (): void {
    $selector = new FirstAvailableSelector();

    $selected = $selector->select([
        new BarberAvailability(8, [slotAt('2026-12-07T15:00:00Z')]),
        new BarberAvailability(3, [slotAt('2026-12-07T14:30:00Z')]),
    ]);

    expect($selected?->barberId)->toBe(3)
        ->and($selected?->slot->range->start->format('H:i'))->toBe('14:30');
});

it('desempata por menor carga y luego por id del barbero', function (): void {
    $selector = new FirstAvailableSelector();
    $candidates = [
        new BarberAvailability(9, [slotAt('2026-12-07T14:00:00Z')]),
        new BarberAvailability(4, [slotAt('2026-12-07T14:00:00Z')]),
    ];

    expect($selector->select($candidates, [9 => 1, 4 => 3])?->barberId)->toBe(9)
        ->and($selector->select($candidates, [9 => 2, 4 => 2])?->barberId)->toBe(4);
});

it('selecciona un inicio exacto para confirmar una reserva', function (): void {
    $selector = new FirstAvailableSelector();
    $start = new DateTimeImmutable('2026-12-07T14:00:00Z');

    $selected = $selector->selectAt([
        new BarberAvailability(1, [slotAt('2026-12-07T14:00:00Z')]),
        new BarberAvailability(2, [slotAt('2026-12-07T14:15:00Z')]),
    ], $start);

    expect($selected?->barberId)->toBe(1);
});
