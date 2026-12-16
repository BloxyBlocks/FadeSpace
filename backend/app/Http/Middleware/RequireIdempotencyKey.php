<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Shared\DomainException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige `Idempotency-Key` en los POST críticos (RN-15).
 */
final readonly class RequireIdempotencyKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = trim((string) $request->header('Idempotency-Key', ''));

        if ($key === '' || mb_strlen($key) > 64) {
            throw new DomainException(
                'IDEMPOTENCY_KEY_REQUIRED',
                'La cabecera Idempotency-Key es obligatoria y no puede superar 64 caracteres.',
                422,
            );
        }

        $request->attributes->set('idempotency_key', $key);

        return $next($request);
    }
}
