<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Exceptions;

use App\Domain\Shared\DomainException;

final class TenantSuspended extends DomainException
{
    public function __construct()
    {
        parent::__construct(
            'TENANT_SUSPENDED',
            'La cuenta de la barbería está suspendida. Contacta al administrador.',
            403,
        );
    }
}
