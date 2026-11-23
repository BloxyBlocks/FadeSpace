<?php

declare(strict_types=1);

namespace App\Infrastructure\Tenancy;

use Closure;
use DateTimeInterface;
use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;
use RuntimeException;

/**
 * Caché y *locks* con prefijo obligatorio `t:{tenantId}:` (C-03, C-13).
 */
final readonly class TenantCache
{
    public function __construct(
        private CacheManager $cache,
        private TenantContext $context,
    ) {
    }

    public function prefix(): string
    {
        return 't:'.$this->context->requireId()->value().':';
    }

    public function key(string $suffix): string
    {
        return $this->prefix().ltrim($suffix, ':');
    }

    public function store(): Repository
    {
        return $this->cache->store();
    }

    /**
     * @param  Closure(): mixed  $callback
     */
    public function remember(string $suffix, DateTimeInterface|int|null $ttl, Closure $callback): mixed
    {
        return $this->store()->remember($this->key($suffix), $ttl, $callback);
    }

    public function get(string $suffix): mixed
    {
        return $this->store()->get($this->key($suffix));
    }

    public function put(string $suffix, mixed $value, DateTimeInterface|int|null $ttl = null): bool
    {
        return $this->store()->put($this->key($suffix), $value, $ttl);
    }

    public function forget(string $suffix): bool
    {
        return $this->store()->forget($this->key($suffix));
    }

    public function lock(string $suffix, int $seconds = 0): Lock
    {
        $store = $this->store();

        if (! $store instanceof LockProvider) {
            throw new RuntimeException('El almacén de caché configurado no soporta locks atómicos.');
        }

        return $store->lock($this->key($suffix), $seconds);
    }
}
