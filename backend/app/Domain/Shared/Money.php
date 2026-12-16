<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use Stringable;

/**
 * Monto monetario exacto con dos decimales (C-06).
 *
 * Usa `bcmath` para no introducir errores de coma flotante. No conoce moneda:
 * el tenant define `COP` y la presentación se encarga del formato.
 */
final readonly class Money implements Stringable
{
    /** @var numeric-string */
    private string $amount;

    public function __construct(string|int $amount)
    {
        $this->amount = bcadd(self::normalize($amount), '0', 2);
    }

    public static function zero(): self
    {
        return new self('0');
    }

    public function add(self $other): self
    {
        return new self(bcadd($this->amount, $other->amount, 2));
    }

    public function subtract(self $other): self
    {
        return new self(bcsub($this->amount, $other->amount, 2));
    }

    public function multiply(string|int $factor): self
    {
        return new self(bcmul($this->amount, self::normalize($factor), 2));
    }

    /**
     * Porcentaje entre 0 y 100, redondeado *half-up* a dos decimales (RN-32).
     */
    public function percentage(string|int $rate): self
    {
        $result = bcdiv(bcmul($this->amount, self::normalize($rate), 6), '100', 2);

        return new self($result);
    }

    public function equals(self $other): bool
    {
        return bccomp($this->amount, $other->amount, 2) === 0;
    }

    public function isZero(): bool
    {
        return bccomp($this->amount, '0', 2) === 0;
    }

    public function isNegative(): bool
    {
        return bccomp($this->amount, '0', 2) < 0;
    }

    public function toDecimalString(): string
    {
        return $this->amount;
    }

    /**
     * @return numeric-string
     */
    private static function normalize(string|int $value): string
    {
        $value = trim((string) $value);

        if (preg_match('/^-?\d+(\.\d+)?$/', $value) !== 1 || ! is_numeric($value)) {
            throw new DomainException('INVALID_MONEY', 'El monto no tiene un formato válido.', 422);
        }

        return $value;
    }

    public function __toString(): string
    {
        return $this->amount;
    }
}
