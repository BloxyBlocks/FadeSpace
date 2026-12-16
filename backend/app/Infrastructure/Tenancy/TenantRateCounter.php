<?php

declare(strict_types=1);

namespace App\Infrastructure\Tenancy;

use App\Domain\Shared\RateCounter;

/**
 * Contador de tasa aislado por tenant (`t:{tenantId}:...`).
 */
final readonly class TenantRateCounter implements RateCounter
{
    public function __construct(private TenantCache $cache)
    {
    }

    public function increment(string $key, int $ttlSeconds): int
    {
        $store = $this->cache->store();
        $cacheKey = $this->cache->key('rate:'.$key);

        if ($store->add($cacheKey, 1, $ttlSeconds)) {
            return 1;
        }

        $value = $store->increment($cacheKey);

        return is_int($value) ? $value : (int) $store->get($cacheKey);
    }
}
