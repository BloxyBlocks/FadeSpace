<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog;

use App\Application\Catalog\Ports\ServiceStore;
use App\Application\Catalog\ServiceDraft;
use App\Application\Catalog\ServiceRecord;
use App\Domain\Catalog\Exceptions\ServiceNotFound;
use App\Infrastructure\Persistence\Eloquent\Models\Service;
use Illuminate\Database\Eloquent\Builder;

final readonly class EloquentServiceStore implements ServiceStore
{
    public function __construct(private CatalogCache $cache)
    {
    }

    public function list(bool $includeInactive = false): array
    {
        if ($includeInactive) {
            return $this->mapRecords($this->queryAll());
        }

        $rows = $this->cache->remember(function (): array {
            return array_map(
                fn (Service $service): array => $this->toRecord($service)->toArray(),
                $this->queryActive(),
            );
        });

        return array_map(
            static fn (array $row): ServiceRecord => ServiceRecord::fromArray($row),
            $rows,
        );
    }

    public function findById(int $id): ?ServiceRecord
    {
        $service = Service::query()->find($id);

        return $service instanceof Service ? $this->toRecord($service) : null;
    }

    public function findMany(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $services = Service::query()->whereKey($ids)->get();
        $records = [];

        foreach ($services as $service) {
            $records[(int) $service->id] = $this->toRecord($service);
        }

        return $records;
    }

    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        return Service::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($exceptId !== null, function (Builder $query) use ($exceptId): void {
                $query->whereKeyNot($exceptId);
            })
            ->exists();
    }

    public function create(ServiceDraft $draft): ServiceRecord
    {
        $service = new Service();
        $service->forceFill([
            'name' => $draft->name,
            'price' => $draft->price,
            'duration_minutes' => $draft->durationMinutes,
            'buffer_minutes' => $draft->bufferMinutes,
            'is_active' => true,
        ])->save();

        $this->cache->forget();

        return $this->toRecord($service);
    }

    public function update(int $id, ServiceDraft $draft): ServiceRecord
    {
        $service = $this->requireService($id);
        $service->forceFill([
            'name' => $draft->name,
            'price' => $draft->price,
            'duration_minutes' => $draft->durationMinutes,
            'buffer_minutes' => $draft->bufferMinutes,
        ])->save();

        $this->cache->forget();

        return $this->toRecord($service);
    }

    public function setActive(int $id, bool $active): ServiceRecord
    {
        $service = $this->requireService($id);
        $service->forceFill(['is_active' => $active])->save();

        $this->cache->forget();

        return $this->toRecord($service);
    }

    private function requireService(int $id): Service
    {
        $service = Service::query()->find($id);

        if (! $service instanceof Service) {
            throw new ServiceNotFound();
        }

        return $service;
    }

    /**
     * @return list<Service>
     */
    private function queryActive(): array
    {
        return array_values(
            Service::query()->where('is_active', true)->orderBy('name')->get()->all(),
        );
    }

    /**
     * @return list<Service>
     */
    private function queryAll(): array
    {
        return array_values(Service::query()->orderBy('name')->get()->all());
    }

    /**
     * @param  list<Service>  $services
     * @return list<ServiceRecord>
     */
    private function mapRecords(array $services): array
    {
        return array_map(
            fn (Service $service): ServiceRecord => $this->toRecord($service),
            $services,
        );
    }

    private function toRecord(Service $service): ServiceRecord
    {
        return new ServiceRecord(
            id: (int) $service->id,
            name: $service->name,
            price: (string) $service->price,
            durationMinutes: (int) $service->duration_minutes,
            bufferMinutes: (int) $service->buffer_minutes,
            isActive: (bool) $service->is_active,
        );
    }
}
