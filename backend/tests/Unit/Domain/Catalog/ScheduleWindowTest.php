<?php

declare(strict_types=1);

use App\Domain\Catalog\ScheduleWindow;
use App\Domain\Shared\DomainException;

it('crea una franja válida y la serializa', function (): void {
    $window = new ScheduleWindow(1, '09:00', '13:00');

    expect($window->toArray())->toBe([
        'weekday' => 1,
        'start_time' => '09:00',
        'end_time' => '13:00',
    ]);
});

it('detecta traslapes solo en el mismo día', function (): void {
    $morning = new ScheduleWindow(1, '09:00', '13:00');
    $overlap = new ScheduleWindow(1, '12:00', '15:00');
    $touching = new ScheduleWindow(1, '13:00', '17:00');
    $otherDay = new ScheduleWindow(2, '09:00', '13:00');

    expect($morning->overlaps($overlap))->toBeTrue()
        ->and($morning->overlaps($touching))->toBeFalse()
        ->and($morning->overlaps($otherDay))->toBeFalse();
});

it('rechaza días y horas inválidas', function (): void {
    expect(fn () => new ScheduleWindow(7, '09:00', '13:00'))
        ->toThrow(DomainException::class);

    expect(fn () => new ScheduleWindow(1, '9:00', '13:00'))
        ->toThrow(DomainException::class);

    expect(fn () => new ScheduleWindow(1, '13:00', '09:00'))
        ->toThrow(DomainException::class);
});
