<?php

declare(strict_types=1);

use App\Domain\Shared\DomainException;
use App\Domain\Shared\PhoneNumber;

it('normaliza un celular colombiano a E.164', function (): void {
    expect(PhoneNumber::fromString('300 123 4567')->value())->toBe('+573001234567');
});

it('acepta un número que ya está en E.164', function (): void {
    expect(PhoneNumber::fromString('+1 415 555 2671')->value())->toBe('+14155552671');
});

it('enmascara el teléfono para logs y auditoría', function (): void {
    expect(PhoneNumber::fromString('3001234567')->masked())->toBe('***4567');
});

it('rechaza teléfonos inválidos', function (): void {
    expect(fn () => PhoneNumber::fromString('123'))
        ->toThrow(DomainException::class);
});
