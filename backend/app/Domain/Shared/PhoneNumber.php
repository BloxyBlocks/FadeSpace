<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Teléfono en formato E.164 (RN-03).
 *
 * Acepta números colombianos de 10 dígitos que empiezan por 3 y los normaliza
 * con el prefijo +57; cualquier otro valor debe llegar ya en E.164.
 */
final readonly class PhoneNumber
{
    private const E164_PATTERN = '/^\+[1-9]\d{7,14}$/';

    private function __construct(private string $value)
    {
    }

    public static function fromString(string $value): self
    {
        $candidate = preg_replace('/[\s().-]+/', '', trim($value)) ?? '';

        if ($candidate === '') {
            throw self::invalid();
        }

        if ($candidate[0] !== '+' && preg_match('/^3\d{9}$/', $candidate) === 1) {
            $candidate = '+57'.$candidate;
        }

        if (preg_match(self::E164_PATTERN, $candidate) !== 1) {
            throw self::invalid();
        }

        return new self($candidate);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function masked(): string
    {
        return '***'.substr($this->value, -4);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }

    private static function invalid(): DomainException
    {
        return new DomainException(
            'INVALID_PHONE',
            'El teléfono debe estar en formato E.164 (por ejemplo +573001234567).',
            422,
        );
    }
}
