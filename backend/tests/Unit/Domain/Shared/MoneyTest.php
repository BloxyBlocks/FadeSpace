<?php

declare(strict_types=1);

use App\Domain\Shared\DomainException;
use App\Domain\Shared\Money;
use App\Domain\Shared\TimeRange;

it('suma y multiplica montos sin errores de coma flotante', function (): void {
    $total = Money::zero()
        ->add(new Money('0.10'))
        ->add(new Money('0.20'));

    expect($total->toDecimalString())->toBe('0.30')
        ->and((new Money('19.99'))->multiply(3)->toDecimalString())->toBe('59.97')
        ->and((new Money('100'))->percentage('35')->toDecimalString())->toBe('35.00')
        ->and((new Money('10'))->subtract(new Money('10.00'))->isZero())->toBeTrue();
});

it('normaliza montos a dos decimales y rechaza formatos inválidos', function (): void {
    expect((new Money('25000.5'))->toDecimalString())->toBe('25000.50')
        ->and((new Money(25000))->toDecimalString())->toBe('25000.00');

    expect(fn () => new Money('10,50'))
        ->toThrow(DomainException::class, 'El monto no tiene un formato válido.');
});

it('detecta traslapes y duraciones de rangos semiabiertos', function (): void {
    $range = TimeRange::fromStrings('2026-12-07T14:00:00Z', '2026-12-07T15:00:00Z');

    expect($range->durationMinutes())->toBe(60)
        ->and($range->overlaps(TimeRange::fromStrings('2026-12-07T14:45:00Z', '2026-12-07T15:30:00Z')))->toBeTrue()
        ->and($range->overlaps(TimeRange::fromStrings('2026-12-07T15:00:00Z', '2026-12-07T16:00:00Z')))->toBeFalse()
        ->and($range->contains(new DateTimeImmutable('2026-12-07T14:00:00Z')))->toBeTrue()
        ->and($range->contains(new DateTimeImmutable('2026-12-07T15:00:00Z')))->toBeFalse();
});

it('rechaza rangos invertidos', function (): void {
    expect(fn () => TimeRange::fromStrings('2026-12-07T15:00:00Z', '2026-12-07T14:00:00Z'))
        ->toThrow(DomainException::class, 'El rango debe terminar después de su inicio.');
});
