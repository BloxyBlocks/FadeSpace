<?php

declare(strict_types=1);

namespace App\Application\Catalog\Ports;

use App\Application\Catalog\ServiceDraft;
use App\Application\Catalog\ServiceRecord;

/**
 * Puerto de persistencia del catálogo. Las implementaciones aplican el
 * `TenantScope` global y mantienen la caché `t:{tenantId}:catalog`.
 */
interface ServiceStore
{
    /**
     * @return list<ServiceRecord>
     */
    public function list(bool $includeInactive = false): array;

    public function findById(int $id): ?ServiceRecord;

    /**
     * @param  list<int>  $ids
     * @return array<int, ServiceRecord> Indexado por id
     */
    public function findMany(array $ids): array;

    public function nameExists(string $name, ?int $exceptId = null): bool;

    public function create(ServiceDraft $draft): ServiceRecord;

    public function update(int $id, ServiceDraft $draft): ServiceRecord;

    public function setActive(int $id, bool $active): ServiceRecord;
}
