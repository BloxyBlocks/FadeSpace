<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use App\Domain\Shared\DomainException;

final class StaffNotFound extends DomainException
{
    public function __construct()
    {
        parent::__construct('STAFF_NOT_FOUND', 'El miembro del personal no existe en esta barbería.', 404);
    }
}
