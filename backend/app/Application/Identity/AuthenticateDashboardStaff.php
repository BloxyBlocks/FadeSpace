<?php

declare(strict_types=1);

namespace App\Application\Identity;

use App\Application\Identity\Ports\PasswordHasher;
use App\Application\Identity\Ports\StaffStore;
use App\Application\Shared\AuditRecorder;
use App\Domain\Identity\Exceptions\InvalidCredentials;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\PhoneNumber;
use App\Domain\Shared\TenantId;

/**
 * Autenticación del administrador en el dashboard web (ADR-002, T-150).
 *
 * Reutiliza la verificación de credenciales del personal y añade la regla de
 * rol: el panel administrativo es solo para cuentas `admin` activas del
 * tenant resuelto por dominio.
 */
final readonly class AuthenticateDashboardStaff
{
    public function __construct(
        private StaffStore $staff,
        private PasswordHasher $passwords,
        private AuditRecorder $audit,
    ) {
    }

    public function handle(TenantId $tenantId, PhoneNumber $phone, string $password): StaffRecord
    {
        $staff = $this->staff->findActiveByPhone($phone->value());

        if ($staff === null || ! $staff->tenantId->equals($tenantId)) {
            $this->audit->record(
                $tenantId,
                'auth.login_failed',
                after: ['phone' => $phone->masked(), 'channel' => 'dashboard'],
            );

            throw new InvalidCredentials();
        }

        if (! $this->passwords->verify($password, $staff->passwordHash)) {
            $this->audit->record(
                $tenantId,
                'auth.login_failed',
                entityType: 'user',
                entityId: $staff->id,
                after: ['phone' => $phone->masked(), 'channel' => 'dashboard'],
            );

            throw new InvalidCredentials();
        }

        if (! $staff->isAdmin()) {
            throw new DomainException(
                'FORBIDDEN',
                'Esta cuenta no tiene acceso al panel administrativo.',
                403,
            );
        }

        $this->audit->record(
            $tenantId,
            'auth.login',
            actorId: $staff->id,
            entityType: 'user',
            entityId: $staff->id,
            after: ['channel' => 'dashboard'],
        );

        return $staff;
    }
}
