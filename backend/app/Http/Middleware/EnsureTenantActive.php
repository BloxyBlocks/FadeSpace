<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Application\Tenancy\TenantRecord;
use App\Domain\Tenancy\Exceptions\TenantNotResolved;
use App\Domain\Tenancy\Exceptions\TenantSuspended;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bloquea las peticiones de un tenant suspendido (RN-45).
 */
final readonly class EnsureTenantActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $request->attributes->get('tenant');

        if (! $tenant instanceof TenantRecord) {
            throw new TenantNotResolved('La petición requiere un tenant resuelto.');
        }

        if (! $tenant->status->isActive()) {
            throw new TenantSuspended();
        }

        return $next($request);
    }
}
