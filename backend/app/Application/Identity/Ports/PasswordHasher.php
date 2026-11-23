<?php

declare(strict_types=1);

namespace App\Application\Identity\Ports;

/**
 * Verificación y generación de contraseñas. La implementación usa `bcrypt`
 * (ADR-002) y nunca expone el hash fuera de infraestructura.
 */
interface PasswordHasher
{
    public function hash(string $plain): string;

    public function verify(string $plain, string $hash): bool;
}
