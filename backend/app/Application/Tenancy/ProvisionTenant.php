<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Application\Identity\Ports\PasswordHasher;
use App\Application\Identity\Ports\StaffStore;
use App\Application\Identity\StaffDraft;
use App\Application\Shared\AuditRecorder;
use App\Application\Shared\TransactionManager;
use App\Application\Tenancy\Ports\TenantStore;
use App\Domain\Identity\Role;
use App\Domain\Shared\DomainException;

/**
 * Aprovisionamiento de un tenant y su administrador inicial (RF-01).
 *
 * Todo ocurre en una sola transacción: si falla el administrador, no queda un
 * tenant huérfano. El `tenant_id` del administrador lo inyecta el trait
 * `BelongsToTenant` desde el contexto, nunca desde el cliente.
 */
final readonly class ProvisionTenant
{
    public function __construct(
        private TenantStore $tenants,
        private StaffStore $staff,
        private PasswordHasher $passwords,
        private TransactionManager $transactions,
        private AuditRecorder $audit,
    ) {
    }

    public function handle(ProvisionTenantInput $input): ProvisionedTenant
    {
        $this->assertValid($input);

        if ($this->tenants->findByDomain($input->domain) !== null) {
            throw new DomainException(
                'TENANT_DOMAIN_TAKEN',
                'Ya existe una barbería con ese dominio.',
                409,
            );
        }

        return $this->transactions->transactional(function () use ($input): ProvisionedTenant {
            $tenant = $this->tenants->create(new TenantDraft(
                domain: $input->domain,
                businessName: trim($input->businessName),
                plan: $input->plan,
                settings: $input->settings,
            ));

            $admin = $this->staff->create(new StaffDraft(
                tenantId: $tenant->id,
                name: trim($input->adminName),
                phone: $input->adminPhone->value(),
                email: $input->adminEmail,
                passwordHash: $this->passwords->hash($input->adminPassword),
                role: Role::Admin,
            ));

            $this->audit->record(
                $tenant->id,
                'tenant.created',
                actorId: $admin->id,
                entityType: 'tenant',
                entityId: $tenant->id->value(),
                after: [
                    'domain' => $tenant->domain->value(),
                    'plan' => $tenant->plan->value,
                    'status' => $tenant->status->value,
                ],
            );

            $this->audit->record(
                $tenant->id,
                'staff.created',
                actorId: $admin->id,
                entityType: 'user',
                entityId: $admin->id,
                after: ['role' => $admin->role->value],
            );

            return new ProvisionedTenant($tenant, $admin);
        });
    }

    private function assertValid(ProvisionTenantInput $input): void
    {
        $businessName = trim($input->businessName);
        $adminName = trim($input->adminName);

        if ($businessName === '' || mb_strlen($businessName) > 150) {
            throw new DomainException(
                'INVALID_TENANT_DATA',
                'El nombre del negocio es obligatorio y no puede superar 150 caracteres.',
            );
        }

        if ($adminName === '' || mb_strlen($adminName) > 100) {
            throw new DomainException(
                'INVALID_STAFF_DATA',
                'El nombre del administrador es obligatorio y no puede superar 100 caracteres.',
            );
        }

        if (mb_strlen($input->adminPassword) < 12) {
            throw new DomainException(
                'WEAK_PASSWORD',
                'La contraseña debe tener al menos 12 caracteres.',
            );
        }

        if ($input->adminEmail !== null && filter_var($input->adminEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new DomainException('INVALID_STAFF_DATA', 'El correo del administrador no es válido.');
        }
    }
}
