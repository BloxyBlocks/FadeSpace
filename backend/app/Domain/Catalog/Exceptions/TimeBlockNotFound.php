<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Exceptions;

use App\Domain\Shared\DomainException;

final class TimeBlockNotFound extends DomainException
{
    public function __construct()
    {
        parent::__construct('TIME_BLOCK_NOT_FOUND', 'El bloqueo no existe para este barbero.', 404);
    }
}
