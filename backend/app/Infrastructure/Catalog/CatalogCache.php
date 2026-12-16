<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog;

use App\Infrastructure\Tenancy\TenantCache;
use Closure;

/**
 * Caché del catálogo de servicios con la clave `t:{tenantId}:catalog` (RF-05).
 *
 * Se invalida explícitamente en cada alta, edición o cambio de estado. No se
 * cachean listados administrativos que incluyen servicios inactivos.
 */
final readonly class CatalogCache
{
    private const KEY = 'catalog';

    public function __construct(private TenantCache $cache)
    {
    }

    /**
     * @param  Closure(): list<array<string, mixed>>  $loader
     * @return list<array<string, mixed>>
     */
    public function remember(Closure $loader): array
    {
        $cached = $this->cache->get(self::KEY);

        if (is_array($cached)) {
            /** @var list<array<string, mixed>> $cached */
            return $cached;
        }

        $services = $loader();
        $this->cache->put(self::KEY, $services, (int) config('tenancy.catalog_cache_ttl', 3600));

        return $services;
    }

    public function forget(): void
    {
        $this->cache->forget(self::KEY);
    }
}
