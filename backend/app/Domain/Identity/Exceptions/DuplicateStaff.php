<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use App\Domain\Shared\DomainException;

final class DuplicateStaff extends DomainException
{
    public static function phone(): self
    {
        return new self('DUPLICATE_STAFF_PHONE', 'Ya existe un miembro del personal con ese teléfono.', 409);
    }

    public static function email(): self
    {
        return new self('DUPLICATE_STAFF_EMAIL', 'Ya existe un miembro del personal con ese correo.', 409);
    }
}
