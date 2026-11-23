<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Exceptions;

use App\Domain\Shared\DomainException;

final class TenantNotFound extends DomainException
{
    private function __construct(string $message)
    {
        parent::__construct('TENANT_NOT_FOUND', $message, 404);
    }

    public static function forDomain(string $domain): self
    {
        return new self(sprintf('No existe una barbería configurada para el dominio "%s".', $domain));
    }

    public static function forId(string $id): self
    {
        return new self(sprintf('No existe la barbería con identificador "%s".', $id));
    }
}
