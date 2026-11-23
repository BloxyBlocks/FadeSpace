<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use App\Domain\Shared\DomainException;

final class InvalidCredentials extends DomainException
{
    public function __construct()
    {
        parent::__construct('INVALID_CREDENTIALS', 'El teléfono o la contraseña no son correctos.', 401);
    }
}
