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
 * Autoriza el dashboard web solo para administradores activos del tenant
 * resuelto por dominio (RF-39, T-150, ESC-22).
 */
final readonly class EnsureDashboardAdmin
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

        $tenantId = $this->context->requireId();

        if ($user->tenant_id !== $tenantId->value()) {
            throw new TenantMismatch();
        }

        if (! $user->is_active) {
            throw new DomainException('STAFF_INACTIVE', 'El usuario está desactivado.', 403);
        }

        if (! $user->isAdmin()) {
            throw new DomainException(
                'FORBIDDEN',
                'El panel administrativo es solo para administradores.',
                403,
            );
        }

        return $next($request);
    }
}
