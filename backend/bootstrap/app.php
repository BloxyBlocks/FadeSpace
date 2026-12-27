<?php

declare(strict_types=1);

use App\Domain\Shared\DomainException;
use App\Http\Middleware\AssignRequestContext;
use App\Http\Middleware\EnsureCustomerToken;
use App\Http\Middleware\EnsureDashboardAdmin;
use App\Http\Middleware\EnsureStaffToken;
use App\Http\Middleware\EnsureTenantActive;
use App\Http\Middleware\RequireIdempotencyKey;
use App\Http\Middleware\ResolveRealtimePrincipal;
use App\Infrastructure\Tenancy\ResolveTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: null,
        health: '/up',
    )
    // El canal privado se autentica con sesión/token Sanctum o display token
    // (T-204); el tenant se resuelve por Host antes de validar el principal.
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['middleware' => ['web', 'tenant', 'tenant.active', 'realtime.principal']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(AssignRequestContext::class);

        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'tenant.active' => EnsureTenantActive::class,
            'staff.token' => EnsureStaffToken::class,
            'customer.token' => EnsureCustomerToken::class,
            'dashboard.admin' => EnsureDashboardAdmin::class,
            'idempotency' => RequireIdempotencyKey::class,
            'realtime.principal' => ResolveRealtimePrincipal::class,
        ]);

        // El tenant debe resolverse (y validarse) antes de autenticar: Sanctum
        // busca al usuario con el scope de tenant activo.
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: ResolveTenant::class,
        );

        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: EnsureTenantActive::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (DomainException $exception, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'code' => $exception->errorCode(),
                    'message' => $exception->getMessage(),
                    'details' => [],
                ], $exception->httpStatus());
            }

            // Los errores de una acción Livewire se manejan en el componente;
            // devolver HTML rompería el protocolo del update.
            if ($request->hasHeader('X-Livewire')) {
                return null;
            }

            return response()->view('errors.domain', [
                'errorCode' => $exception->errorCode(),
                'message' => $exception->getMessage(),
            ], $exception->httpStatus());
        });

        $exceptions->render(function (ValidationException $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'code' => 'VALIDATION_ERROR',
                'message' => 'Los datos enviados no son válidos.',
                'details' => $exception->errors(),
            ], 422);
        });

        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'code' => 'UNAUTHENTICATED',
                'message' => 'La petición requiere autenticación.',
                'details' => [],
            ], 401);
        });

        $exceptions->render(function (AuthorizationException $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'code' => 'FORBIDDEN',
                'message' => 'No tienes permisos para realizar esta acción.',
                'details' => [],
            ], 403);
        });

        $exceptions->render(function (AccessDeniedHttpException $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'code' => 'FORBIDDEN',
                'message' => 'No tienes permisos para realizar esta acción.',
                'details' => [],
            ], 403);
        });

        $exceptions->render(function (ThrottleRequestsException $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'code' => 'RATE_LIMITED',
                'message' => 'Demasiados intentos. Espera un momento antes de reintentar.',
                'details' => [],
            ], 429);
        });

        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'code' => 'NOT_FOUND',
                'message' => 'El recurso solicitado no existe.',
                'details' => [],
            ], 404);
        });
    })->create();
