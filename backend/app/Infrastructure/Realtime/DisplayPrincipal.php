<?php

declare(strict_types=1);

namespace App\Infrastructure\Realtime;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Identidad de solo lectura de una pantalla de TV/kiosco autenticada por
 * display token (RN-29, T-204). Nunca puede escribir ni acceder a canales de
 * personal o clientes.
 */
final readonly class DisplayPrincipal implements Authenticatable
{
    public function __construct(
        public int $deviceId,
        public string $tenantId,
        public string $name,
    ) {
    }

    public function getAuthIdentifierName(): string
    {
        return 'display_device_id';
    }

    public function getAuthIdentifier(): int
    {
        return $this->deviceId;
    }

    public function getAuthPassword(): string
    {
        return '';
    }

    public function getAuthPasswordName(): string
    {
        return 'password';
    }

    public function getRememberToken(): string
    {
        return '';
    }

    public function setRememberToken($value): void
    {
        // Un display token no usa tokens "remember me".
    }

    public function getRememberTokenName(): string
    {
        return '';
    }
}
