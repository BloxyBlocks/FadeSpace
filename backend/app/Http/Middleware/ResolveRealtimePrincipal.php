<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Infrastructure\Realtime\DisplayDeviceTokens;
use App\Infrastructure\Tenancy\TenantContext;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resuelve el principal de un canal o snapshot de tiempo real (T-204).
 *
 * Acepta, en este orden: sesión/token Sanctum (staff o cliente) o un display
 * token (`X-Display-Token`, `display_token` o `Authorization: Bearer fsd_...`).
 * El display token se valida contra el tenant resuelto por el Host y solo
 * produce un `DisplayPrincipal` de solo lectura.
 */
final readonly class ResolveRealtimePrincipal
{
    public function __construct(
        private AuthFactory $auth,
        private TenantContext $context,
        private DisplayDeviceTokens $displayTokens,
    ) {
    }

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $this->auth->guard('sanctum')->user();

        if ($user instanceof Authenticatable) {
            $request->setUserResolver(static fn (): Authenticatable => $user);

            return $next($request);
        }

        $displayToken = $this->displayTokenFrom($request);

        if ($displayToken !== null) {
            $principal = $this->displayTokens->authenticate($displayToken, $this->context->requireId()->value());

            if ($principal !== null) {
                $request->setUserResolver(static fn (): Authenticatable => $principal);

                return $next($request);
            }
        }

        throw new AuthenticationException();
    }

    private function displayTokenFrom(Request $request): ?string
    {
        foreach ([$request->header('X-Display-Token'), $request->input('display_token')] as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        $bearer = $request->bearerToken();

        if (is_string($bearer) && str_starts_with($bearer, 'fsd_')) {
            return $bearer;
        }

        return null;
    }
}
