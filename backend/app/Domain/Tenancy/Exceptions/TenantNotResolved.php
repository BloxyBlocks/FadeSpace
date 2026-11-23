<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Exceptions;

use App\Domain\Shared\DomainException;

final class TenantNotResolved extends DomainException
{
    public function __construct(string $message = 'No hay un tenant resuelto para esta operación.')
    {
        parent::__construct('TENANT_NOT_RESOLVED', $message, 500);
    }
}
