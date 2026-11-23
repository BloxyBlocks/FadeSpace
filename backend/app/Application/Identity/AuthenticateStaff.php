<?php

declare(strict_types=1);

namespace App\Application\Identity;

use App\Application\Identity\Ports\AccessTokenIssuer;
use App\Application\Identity\Ports\PasswordHasher;
use App\Application\Identity\Ports\StaffStore;
use App\Application\Shared\AuditRecorder;
use App\Domain\Identity\Exceptions\InvalidCredentials;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;

/**
 * Autenticación del personal con Sanctum (RF-03, ADR-002).
 *
 * El token queda ligado al usuario, que a su vez pertenece a un solo tenant.
 * La comparación explícita de tenant evita que una credencial válida de otra
 * barbería opere en el dominio actual.
 */
final readonly class AuthenticateStaff
{
    private const TOKEN_TTL_DAYS = 90;

    public function __construct(
        private StaffStore $staff,
        private PasswordHasher $passwords,
        private AccessTokenIssuer $tokens,
        private AuditRecorder $audit,
        private Clock $clock,
    ) {
    }

    public function handle(AuthenticateStaffInput $input): StaffSession
    {
        $staff = $this->staff->findActiveByPhone($input->phone->value());

        if ($staff === null || ! $staff->tenantId->equals($input->tenantId)) {
            $this->audit->record(
                $input->tenantId,
                'auth.login_failed',
                after: ['phone' => $input->phone->masked()],
            );

            throw new InvalidCredentials();
        }

        if (! $this->passwords->verify($input->password, $staff->passwordHash)) {
            $this->audit->record(
                $input->tenantId,
                'auth.login_failed',
                entityType: 'user',
                entityId: $staff->id,
                after: ['phone' => $input->phone->masked()],
            );

            throw new InvalidCredentials();
        }

        $now = $this->clock->now();
        $deviceName = $this->normalizeDeviceName($input->deviceName);

        $this->staff->markLogin($staff->id, $now);

        $token = $this->tokens->issue(
            $staff,
            $deviceName,
            $now->modify(sprintf('+%d days', self::TOKEN_TTL_DAYS)),
        );

        $this->audit->record(
            $staff->tenantId,
            'auth.login',
            actorId: $staff->id,
            entityType: 'user',
            entityId: $staff->id,
            after: ['device' => $deviceName],
        );

        return new StaffSession($staff, $token);
    }

    private function normalizeDeviceName(string $deviceName): string
    {
        $name = trim($deviceName);

        if ($name === '') {
            $name = 'dispositivo-sin-nombre';
        }

        if (mb_strlen($name) > 100) {
            throw new DomainException(
                'INVALID_DEVICE_NAME',
                'El nombre del dispositivo no puede superar 100 caracteres.',
            );
        }

        return $name;
    }
}
