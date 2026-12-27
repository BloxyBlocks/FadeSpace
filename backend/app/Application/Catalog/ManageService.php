<?php

declare(strict_types=1);

namespace App\Application\Catalog;

use App\Application\Catalog\Ports\ServiceStore;
use App\Application\Shared\AuditRecorder;
use App\Domain\Catalog\Exceptions\DuplicateService;
use App\Domain\Catalog\Exceptions\ServiceNotFound;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\TenantId;

/**
 * Gestión del catálogo de servicios (RF-05, RN-05, RN-06).
 *
 * Los servicios con historial no se borran: se desactivan. Toda mutación
 * invalida la caché del catálogo del tenant.
 */
final readonly class ManageService
{
    public function __construct(
        private ServiceStore $services,
        private AuditRecorder $audit,
    ) {
    }

    /**
     * @return list<ServiceRecord>
     */
    public function list(TenantId $tenantId, bool $includeInactive = false): array
    {
        return $this->services->list($includeInactive);
    }

    public function find(TenantId $tenantId, int $serviceId): ServiceRecord
    {
        return $this->requireService($serviceId);
    }

    public function create(TenantId $tenantId, CreateServiceInput $input): ServiceRecord
    {
        $name = $this->assertName($input->name);

        if ($this->services->nameExists($name)) {
            throw DuplicateService::name();
        }

        $service = $this->services->create(new ServiceDraft(
            name: $name,
            price: $this->normalizePrice($input->price),
            durationMinutes: $this->assertDuration($input->durationMinutes),
            bufferMinutes: $this->assertBuffer($input->bufferMinutes),
        ));

        $this->audit->record(
            $tenantId,
            'service.created',
            entityType: 'service',
            entityId: $service->id,
            after: $service->toArray(),
        );

        return $service;
    }

    public function update(TenantId $tenantId, int $serviceId, UpdateServiceInput $input): ServiceRecord
    {
        $current = $this->requireService($serviceId);

        if (! $input->hasChanges()) {
            return $current;
        }

        $name = $input->name !== null ? $this->assertName($input->name) : $current->name;

        if ($name !== $current->name && $this->services->nameExists($name, $serviceId)) {
            throw DuplicateService::name();
        }

        $service = $this->services->update($serviceId, new ServiceDraft(
            name: $name,
            price: $input->price !== null ? $this->normalizePrice($input->price) : $current->price,
            durationMinutes: $input->durationMinutes !== null
                ? $this->assertDuration($input->durationMinutes)
                : $current->durationMinutes,
            bufferMinutes: $input->bufferMinutes !== null
                ? $this->assertBuffer($input->bufferMinutes)
                : $current->bufferMinutes,
        ));

        $this->audit->record(
            $tenantId,
            'service.updated',
            entityType: 'service',
            entityId: $service->id,
            before: $current->toArray(),
            after: $service->toArray(),
        );

        return $service;
    }

    public function deactivate(TenantId $tenantId, int $serviceId): ServiceRecord
    {
        $service = $this->requireService($serviceId);
        $service = $this->services->setActive($serviceId, false);

        $this->audit->record(
            $tenantId,
            'service.deactivated',
            entityType: 'service',
            entityId: $service->id,
            after: ['is_active' => false],
        );

        return $service;
    }

    public function activate(TenantId $tenantId, int $serviceId): ServiceRecord
    {
        $service = $this->requireService($serviceId);
        $service = $this->services->setActive($serviceId, true);

        $this->audit->record(
            $tenantId,
            'service.activated',
            entityType: 'service',
            entityId: $service->id,
            after: ['is_active' => true],
        );

        return $service;
    }

    private function requireService(int $serviceId): ServiceRecord
    {
        $service = $this->services->findById($serviceId);

        if ($service === null) {
            throw new ServiceNotFound();
        }

        return $service;
    }

    private function assertName(string $name): string
    {
        $normalized = trim($name);

        if ($normalized === '' || mb_strlen($normalized) > 100) {
            throw new DomainException(
                'INVALID_SERVICE_DATA',
                'El nombre del servicio es obligatorio y no puede superar 100 caracteres.',
            );
        }

        return $normalized;
    }

    private function normalizePrice(string $price): string
    {
        $normalized = trim(str_replace(',', '.', $price));

        if (preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $normalized) !== 1) {
            throw new DomainException(
                'INVALID_SERVICE_DATA',
                'El precio debe ser un número positivo con máximo dos decimales.',
            );
        }

        [$integer, $decimals] = array_pad(explode('.', $normalized), 2, '');
        $hundredths = ((int) $integer) * 100 + (int) str_pad($decimals, 2, '0');

        if ($hundredths > 9_999_999_999) {
            throw new DomainException(
                'INVALID_SERVICE_DATA',
                'El precio supera el máximo permitido.',
            );
        }

        return sprintf('%d.%02d', intdiv($hundredths, 100), $hundredths % 100);
    }

    private function assertDuration(int $duration): int
    {
        if ($duration < 1 || $duration > 480) {
            throw new DomainException(
                'INVALID_SERVICE_DATA',
                'La duración debe estar entre 1 y 480 minutos.',
            );
        }

        return $duration;
    }

    private function assertBuffer(int $buffer): int
    {
        if ($buffer < 0 || $buffer > 120) {
            throw new DomainException(
                'INVALID_SERVICE_DATA',
                'El buffer debe estar entre 0 y 120 minutos.',
            );
        }

        return $buffer;
    }
}
