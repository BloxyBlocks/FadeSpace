<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use App\Domain\Shared\DomainException;

final class TenantMismatch extends DomainException
{
    public function __construct()
    {
        parent::__construct('TENANT_MISMATCH', 'La credencial no pertenece a esta barbería.', 403);
    }
}
