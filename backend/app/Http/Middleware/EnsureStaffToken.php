<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Identity\Exceptions\TenantMismatch;
use App\Domain\Shared\DomainException;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use App\Infrastructure\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verifica que el token Sanctum pertenezca al personal y al tenant resuelto.
 */
final readonly class EnsureStaffToken
{
    public function __construct(private TenantContext $context)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new DomainException('UNAUTHENTICATED', 'La petición requiere autenticación.', 401);
        }

        if (! $user->tokenCan('staff')) {
            throw new DomainException('INSUFFICIENT_ABILITY', 'La credencial no permite operar como personal.', 403);
        }

        $tenantId = $this->context->requireId();

        if ($user->tenant_id !== $tenantId->value()) {
            throw new TenantMismatch();
        }

        if (! $user->is_active) {
            throw new DomainException('STAFF_INACTIVE', 'El usuario está desactivado.', 403);
        }

        return $next($request);
    }
}
