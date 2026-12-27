<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Exceptions;

use App\Domain\Shared\DomainException;

final class ServiceNotFound extends DomainException
{
    public function __construct()
    {
        parent::__construct('SERVICE_NOT_FOUND', 'El servicio no existe en esta barbería.', 404);
    }
}
