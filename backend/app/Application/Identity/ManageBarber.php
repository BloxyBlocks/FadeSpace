<?php

declare(strict_types=1);

namespace App\Application\Identity;

use App\Application\Identity\Ports\FutureAppointmentReassigner;
use App\Application\Identity\Ports\PasswordHasher;
use App\Application\Identity\Ports\StaffStore;
use App\Application\Shared\AuditRecorder;
use App\Application\Shared\TransactionManager;
use App\Application\Tenancy\Ports\TenantStore;
use App\Application\Tenancy\TenantRecord;
use App\Domain\Identity\CommissionType;
use App\Domain\Identity\Exceptions\DuplicateStaff;
use App\Domain\Identity\Exceptions\StaffNotFound;
use App\Domain\Identity\Role;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\TenantId;
use App\Domain\Tenancy\Exceptions\TenantNotFound;
use App\Domain\Tenancy\Plan;
use App\Domain\Tenancy\PlanGate;

/**
 * Gestión de barberos (RF-04, RN-05, RN-44).
 *
 * Cada operación comprueba pertenencia al tenant y, al activar una silla,
 * aplica el límite del plan con `PlanGate`.
 */
final readonly class ManageBarber
{
    public function __construct(
        private StaffStore $staff,
        private TenantStore $tenants,
        private PasswordHasher $passwords,
        private PlanGate $planGate,
        private FutureAppointmentReassigner $reassigner,
        private TransactionManager $transactions,
        private AuditRecorder $audit,
    ) {
    }

    /**
     * @return list<StaffRecord>
     */
    public function list(TenantId $tenantId, bool $includeInactive = false): array
    {
        $this->requireTenant($tenantId);

        return $this->staff->listBarbers($includeInactive);
    }

    public function find(TenantId $tenantId, int $barberId): StaffRecord
    {
        $this->requireTenant($tenantId);

        return $this->requireBarber($barberId);
    }

    public function create(TenantId $tenantId, CreateBarberInput $input): StaffRecord
    {
        $tenant = $this->requireTenant($tenantId);
        $this->assertPlanAllowsAnotherBarber($tenant->plan);

        if ($this->staff->phoneExists($input->phone->value())) {
            throw DuplicateStaff::phone();
        }

        $email = $this->normalizeEmail($input->email);
        $rate = $this->normalizeCommissionRate($input->commissionType, $input->commissionRate);
        $name = $this->assertName($input->name);
        $passwordHash = $this->passwords->hash($this->assertPassword($input->password));

        $barber = $this->transactions->transactional(
            fn (): StaffRecord => $this->staff->create(new StaffDraft(
                tenantId: $tenantId,
                name: $name,
                phone: $input->phone->value(),
                email: $email,
                passwordHash: $passwordHash,
                role: Role::Barber,
                commissionType: $input->commissionType,
                commissionRate: $rate,
            )),
        );

        $this->audit->record(
            $tenantId,
            'staff.created',
            entityType: 'user',
            entityId: $barber->id,
            after: ['role' => $barber->role->value, 'commission_type' => $barber->commissionType?->value],
        );

        return $barber;
    }

    public function update(TenantId $tenantId, int $barberId, UpdateBarberInput $input): StaffRecord
    {
        $this->requireTenant($tenantId);
        $barber = $this->requireBarber($barberId);

        if ($input->name !== null || $input->email !== null) {
            $barber = $this->staff->updateProfile(
                $barber->id,
                $input->name !== null ? $this->assertName($input->name) : $barber->name,
                $input->email !== null
                    ? $this->normalizeEmail($input->email, $barber->id)
                    : $barber->email,
            );
        }

        if ($input->hasCommissionChange()) {
            $type = $input->commissionType;

            if ($type === null) {
                throw new DomainException(
                    'INVALID_COMMISSION_RULE',
                    'El tipo de comisión es obligatorio cuando se envía la tarifa.',
                );
            }

            $rate = $this->normalizeCommissionRate($type, $input->commissionRate ?? '');
            $barber = $this->staff->updateCommission($barber->id, $type, $rate);
        }

        $this->audit->record(
            $tenantId,
            'staff.updated',
            entityType: 'user',
            entityId: $barber->id,
            after: [
                'name' => $barber->name,
                'commission_type' => $barber->commissionType?->value,
                'commission_rate' => $barber->commissionRate,
            ],
        );

        return $barber;
    }

    public function deactivate(TenantId $tenantId, int $barberId, ?int $reassignToId = null): StaffRecord
    {
        $this->requireTenant($tenantId);
        $barber = $this->requireBarber($barberId);

        if ($reassignToId !== null) {
            if ($reassignToId === $barber->id) {
                throw new DomainException(
                    'INVALID_REASSIGNMENT',
                    'No se puede reasignar las citas al mismo barbero que se desactiva.',
                );
            }

            $target = $this->requireBarber($reassignToId);

            if (! $target->isActive) {
                throw new DomainException(
                    'INVALID_REASSIGNMENT',
                    'El barbero de destino debe estar activo.',
                );
            }
        }

        $barber = $this->transactions->transactional(function () use ($barber, $reassignToId): StaffRecord {
            $this->reassigner->reassign($barber->id, $reassignToId);

            return $this->staff->setActive($barber->id, false);
        });

        $this->audit->record(
            $tenantId,
            'staff.deactivated',
            entityType: 'user',
            entityId: $barber->id,
            after: ['reassigned_to' => $reassignToId],
        );

        return $barber;
    }

    public function activate(TenantId $tenantId, int $barberId): StaffRecord
    {
        $tenant = $this->requireTenant($tenantId);
        $barber = $this->requireBarber($barberId);

        if (! $barber->isActive) {
            $this->assertPlanAllowsAnotherBarber($tenant->plan);
        }

        $barber = $this->staff->setActive($barber->id, true);

        $this->audit->record(
            $tenantId,
            'staff.activated',
            entityType: 'user',
            entityId: $barber->id,
        );

        return $barber;
    }

    private function requireTenant(TenantId $tenantId): TenantRecord
    {
        $tenant = $this->tenants->findById($tenantId);

        if ($tenant === null) {
            throw TenantNotFound::forId($tenantId->value());
        }

        return $tenant;
    }

    private function requireBarber(int $barberId): StaffRecord
    {
        $barber = $this->staff->findById($barberId);

        if ($barber === null || ! $barber->isBarber()) {
            throw new StaffNotFound();
        }

        return $barber;
    }

    private function assertPlanAllowsAnotherBarber(Plan $plan): void
    {
        $this->planGate->assertCanActivateBarber($plan, $this->staff->countActiveBarbers());
    }

    private function assertName(string $name): string
    {
        $normalized = trim($name);

        if ($normalized === '' || mb_strlen($normalized) > 100) {
            throw new DomainException(
                'INVALID_STAFF_DATA',
                'El nombre es obligatorio y no puede superar 100 caracteres.',
            );
        }

        return $normalized;
    }

    private function assertPassword(string $password): string
    {
        if (mb_strlen($password) < 12) {
            throw new DomainException(
                'WEAK_PASSWORD',
                'La contraseña debe tener al menos 12 caracteres.',
            );
        }

        return $password;
    }

    private function normalizeEmail(?string $email, ?int $exceptId = null): ?string
    {
        if ($email === null) {
            return null;
        }

        $normalized = strtolower(trim($email));

        if ($normalized === '') {
            return null;
        }

        if (filter_var($normalized, FILTER_VALIDATE_EMAIL) === false) {
            throw new DomainException('INVALID_STAFF_DATA', 'El correo no es válido.');
        }

        if ($this->staff->emailExists($normalized, $exceptId)) {
            throw DuplicateStaff::email();
        }

        return $normalized;
    }

    private function normalizeCommissionRate(CommissionType $type, string $rate): string
    {
        $normalized = trim(str_replace(',', '.', $rate));

        if (preg_match('/^\d{1,6}(?:\.\d{1,2})?$/', $normalized) !== 1) {
            throw new DomainException(
                'INVALID_COMMISSION_RULE',
                'La comisión debe ser un número positivo con máximo dos decimales.',
            );
        }

        [$integer, $decimals] = array_pad(explode('.', $normalized), 2, '');
        $hundredths = ((int) $integer) * 100 + (int) str_pad($decimals, 2, '0');

        if ($type === CommissionType::Percentage && $hundredths > 10_000) {
            throw new DomainException(
                'INVALID_COMMISSION_RULE',
                'Una comisión porcentual no puede superar el 100 %.',
            );
        }

        return sprintf('%d.%02d', intdiv($hundredths, 100), $hundredths % 100);
    }
}
