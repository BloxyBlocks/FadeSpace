<?php

declare(strict_types=1);

use App\Domain\Scheduling\SlotGrid;

it('genera inicios alineados a la cuadrícula dejando espacio a la duración', function (): void {
    $starts = (new SlotGrid())->starts(
        new DateTimeImmutable('2026-12-07T09:00:00-05:00'),
        new DateTimeImmutable('2026-12-07T10:00:00-05:00'),
        15,
        40,
    );

    expect(array_map(static fn (DateTimeImmutable $start): string => $start->format('H:i'), $starts))
        ->toBe(['09:00', '09:15']);
});

it('no genera franjas cuando el servicio no cabe en la ventana', function (): void {
    $starts = (new SlotGrid())->starts(
        new DateTimeImmutable('2026-12-07T09:00:00-05:00'),
        new DateTimeImmutable('2026-12-07T09:30:00-05:00'),
        15,
        45,
    );

    expect($starts)->toBe([]);
});
