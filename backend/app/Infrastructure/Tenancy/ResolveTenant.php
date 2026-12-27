<?php

declare(strict_types=1);

namespace App\Infrastructure\Tenancy;

use App\Application\Tenancy\Ports\TenantStore;
use App\Application\Tenancy\TenantRecord;
use App\Domain\Shared\DomainException;
use App\Domain\Tenancy\Exceptions\TenantNotFound;
use App\Domain\Tenancy\TenantDomain;
use App\Infrastructure\Observability\RequestContext;
use Closure;
use Illuminate\Cache\CacheManager;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resuelve el tenant por el dominio de la petición (RF-02, RN-02).
 *
 * El cliente nunca puede elegir el tenant con una cabecera o un campo del
 * cuerpo: solo cuenta el `Host` de la petición. La resolución se cachea
 * durante `tenancy.domain_cache_ttl` segundos.
 */
final readonly class ResolveTenant
{
    public function __construct(
        private TenantStore $tenants,
        private CacheManager $cache,
        private TenantContext $context,
        private RequestContext $requestContext,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower($request->getHost());
        $ttl = (int) config('tenancy.domain_cache_ttl', 600);

        /** @var TenantRecord|false $record */
        $record = $this->cache->store()->remember(
            'tenant:domain:'.$host,
            $ttl,
            function () use ($host): TenantRecord|false {
                try {
                    $domain = TenantDomain::fromString($host);
                } catch (DomainException) {
                    return false;
                }

                return $this->tenants->findByDomain($domain) ?? false;
            },
        );

        if (! $record instanceof TenantRecord) {
            throw TenantNotFound::forDomain($host);
        }

        $this->context->set($record->id, $record);
        $this->requestContext->assignTenant($record->id->value());

        $request->attributes->set('tenant_id', $record->id->value());
        $request->attributes->set('tenant', $record);

        return $next($request);
    }
}
