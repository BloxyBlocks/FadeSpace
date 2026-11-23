<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Identidad de un tenant (UUID v4/v7 en formato canónico).
 *
 * Es un *value object* de PHP puro: el dominio no conoce Eloquent ni el scope
 * global. La generación del UUID ocurre en infraestructura (ADR-001).
 */
final readonly class TenantId
{
    private const PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    private function __construct(private string $value)
    {
    }

    public static function fromString(string $value): self
    {
        $normalized = strtolower(trim($value));

        if (preg_match(self::PATTERN, $normalized) !== 1) {
            throw new DomainException('INVALID_TENANT_ID', 'El identificador del tenant no es un UUID válido.', 400);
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
