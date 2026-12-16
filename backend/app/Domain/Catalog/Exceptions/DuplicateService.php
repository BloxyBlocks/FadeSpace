<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Exceptions;

use App\Domain\Shared\DomainException;

final class DuplicateService extends DomainException
{
    public static function name(): self
    {
        return new self('DUPLICATE_SERVICE_NAME', 'Ya existe un servicio con ese nombre.', 409);
    }
}
