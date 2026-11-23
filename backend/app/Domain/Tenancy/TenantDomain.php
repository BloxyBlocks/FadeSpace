<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Shared\DomainException;

/**
 * Dominio público del tenant (RN-02): minúsculas, `[a-z0-9-]`, al menos una
 * etiqueta y sin guiones al inicio ni al final de cada etiqueta.
 */
final readonly class TenantDomain
{
    private const PATTERN = '/^(?=.{3,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/';

    private function __construct(private string $value)
    {
    }

    public static function fromString(string $value): self
    {
        $normalized = strtolower(trim($value));

        if (preg_match(self::PATTERN, $normalized) !== 1) {
            throw new DomainException(
                'INVALID_TENANT_DOMAIN',
                'El dominio debe tener entre 3 y 253 caracteres y usar solo minúsculas, números, puntos y guiones.',
                422,
            );
        }

        return new self($normalized);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
