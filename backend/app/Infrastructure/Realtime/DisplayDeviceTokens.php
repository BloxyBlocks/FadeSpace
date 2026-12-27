<?php

declare(strict_types=1);

namespace App\Infrastructure\Realtime;

use App\Domain\Shared\DomainException;
use App\Domain\Shared\TenantId;
use App\Infrastructure\Persistence\Eloquent\Models\DisplayDevice;
use App\Infrastructure\Tenancy\TenantContext;
use App\Infrastructure\Tenancy\TenantScope;

/**
 * Emisión y verificación de display tokens (RN-29, T-204).
 *
 * El token en claro (`fsd_...`) nunca se persiste: solo su hash SHA-256. La
 * verificación es *fail-closed* por tenant y rechaza dispositivos revocados.
 */
final readonly class DisplayDeviceTokens
{
    private const PREFIX = 'fsd_';

    private const LAST_USED_RESOLUTION_SECONDS = 30;

    public function __construct(private TenantContext $context)
    {
    }

    /**
     * Emite un display token y devuelve el valor en claro una única vez.
     */
    public function issue(TenantId $tenantId, string $name): string
    {
        $normalized = trim($name);

        if ($normalized === '' || mb_strlen($normalized) > 100) {
            throw new DomainException(
                'INVALID_DISPLAY_DEVICE_NAME',
                'El nombre del dispositivo debe tener entre 1 y 100 caracteres.',
                422,
            );
        }

        $current = $this->context->id();

        if ($current !== null && $current->value() !== $tenantId->value()) {
            throw new DomainException(
                'TENANT_MISMATCH',
                'El dispositivo no pertenece al tenant activo.',
                403,
            );
        }

        $plain = self::PREFIX.bin2hex(random_bytes(24));

        $device = new DisplayDevice();
        $device->forceFill([
            'tenant_id' => $tenantId->value(),
            'name' => $normalized,
            'token_hash' => $this->hash($plain),
        ])->save();

        return $plain;
    }

    public function authenticate(string $plainToken, string $tenantId): ?DisplayPrincipal
    {
        if (! str_starts_with($plainToken, self::PREFIX) || strlen($plainToken) < 40) {
            return null;
        }

        $device = DisplayDevice::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenantId)
            ->where('token_hash', $this->hash($plainToken))
            ->whereNull('revoked_at')
            ->first();

        if (! $device instanceof DisplayDevice) {
            return null;
        }

        $now = now();
        $lastUsed = $device->last_used_at;

        if (
            $lastUsed === null
            || $lastUsed->getTimestamp() < $now->getTimestamp() - self::LAST_USED_RESOLUTION_SECONDS
        ) {
            $device->forceFill(['last_used_at' => $now])->save();
        }

        return new DisplayPrincipal((int) $device->id, $tenantId, $device->name);
    }

    public function revoke(int $deviceId, string $tenantId): bool
    {
        $updated = DisplayDevice::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenantId)
            ->whereKey($deviceId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        return $updated > 0;
    }

    private function hash(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }
}
