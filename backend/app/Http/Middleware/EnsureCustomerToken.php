<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Identity\Exceptions\TenantMismatch;
use App\Domain\Shared\DomainException;
use App\Infrastructure\Persistence\Eloquent\Models\Customer;
use App\Infrastructure\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verifica que el token Sanctum pertenezca al cliente y al tenant resuelto
 * (RF-10, RN-24).
 */
final readonly class EnsureCustomerToken
{
    public function __construct(private TenantContext $context)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $customer = $request->user();

        if (! $customer instanceof Customer) {
            throw new DomainException('UNAUTHENTICATED', 'La petición requiere autenticación.', 401);
        }

        if (! $customer->tokenCan('customer:booking')) {
            throw new DomainException('INSUFFICIENT_ABILITY', 'La credencial no permite reservar.', 403);
        }

        $tenantId = $this->context->requireId();

        if ($customer->tenant_id !== $tenantId->value()) {
            throw new TenantMismatch();
        }

        if ($customer->anonymized_at !== null) {
            throw new DomainException('CUSTOMER_ANONYMIZED', 'La cuenta del cliente fue anonimizada.', 403);
        }

        return $next($request);
    }
}
