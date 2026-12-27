<?php

declare(strict_types=1);

namespace App\Infrastructure\Tenancy;

use App\Application\Tenancy\Ports\TenantStore;
use App\Application\Tenancy\TenantDraft;
use App\Application\Tenancy\TenantRecord;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\TenantId;
use App\Domain\Tenancy\TenantDomain;
use App\Domain\Tenancy\TenantSettings;
use App\Domain\Tenancy\TenantStatus;
use App\Infrastructure\Persistence\Eloquent\Models\Tenant;
use Illuminate\Cache\CacheManager;
use Illuminate\Database\QueryException;

final readonly class EloquentTenantStore implements TenantStore
{
    public function __construct(private CacheManager $cache)
    {
    }

    public function create(TenantDraft $draft): TenantRecord
    {
        try {
            $tenant = Tenant::query()->create([
                'domain' => $draft->domain->value(),
                'business_name' => $draft->businessName,
                'subscription_plan' => $draft->plan->value,
                'status' => TenantStatus::Active->value,
                'settings' => $draft->settings->toArray(),
            ]);
        } catch (QueryException) {
            throw new DomainException(
                'TENANT_DOMAIN_TAKEN',
                'Ya existe una barbería con ese dominio.',
                409,
            );
        }

        $this->cache->store()->forget($this->domainKey($draft->domain->value()));

        return $this->toRecord($tenant);
    }

    public function findByDomain(TenantDomain $domain): ?TenantRecord
    {
        $tenant = Tenant::query()->where('domain', $domain->value())->first();

        return $tenant === null ? null : $this->toRecord($tenant);
    }

    public function findById(TenantId $id): ?TenantRecord
    {
        $tenant = Tenant::query()->find($id->value());

        return $tenant === null ? null : $this->toRecord($tenant);
    }

    public function listAll(): array
    {
        return array_values(Tenant::query()
            ->where('status', TenantStatus::Active->value)
            ->orderBy('id')
            ->get()
            ->map(fn (Tenant $tenant): TenantRecord => $this->toRecord($tenant))
            ->all());
    }

    public function updateSettings(TenantId $id, TenantSettings $settings): TenantRecord
    {
        $tenant = Tenant::query()->find($id->value());

        if ($tenant === null) {
            throw new DomainException('TENANT_NOT_FOUND', 'La barbería no existe.', 404);
        }

        $tenant->forceFill(['settings' => $settings->toArray()])->save();

        // La resolución dominio -> tenant guarda el TenantRecord completo:
        // sin esta invalidación, los cambios tardarían hasta el TTL en verse.
        $this->cache->store()->forget($this->domainKey($tenant->domain));

        return $this->toRecord($tenant);
    }

    private function toRecord(Tenant $tenant): TenantRecord
    {
        return new TenantRecord(
            id: TenantId::fromString($tenant->id),
            domain: TenantDomain::fromString($tenant->domain),
            businessName: $tenant->business_name,
            plan: $tenant->subscription_plan,
            status: $tenant->status,
            settings: TenantSettings::fromArray($tenant->settings ?? []),
        );
    }

    private function domainKey(string $domain): string
    {
        return 'tenant:domain:'.$domain;
    }
}
