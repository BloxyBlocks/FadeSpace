<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use DateTimeImmutable;

/**
 * Puerto de reloj para que los casos de uso sean deterministas en pruebas.
 */
interface Clock
{
    public function now(): DateTimeImmutable;
}
