<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Staff;

use App\Application\Identity\AuthenticateStaff;
use App\Application\Identity\AuthenticateStaffInput;
use App\Application\Identity\Ports\AccessTokenIssuer;
use App\Application\Identity\Ports\StaffStore;
use App\Application\Shared\AuditRecorder;
use App\Domain\Identity\Exceptions\StaffNotFound;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\PhoneNumber;
use App\Http\Requests\Api\V1\Staff\LoginRequest;
use App\Http\Resources\DeviceTokenResource;
use App\Http\Resources\StaffResource;
use App\Http\Resources\TenantResource;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use App\Infrastructure\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class AuthController
{
    public function __construct(
        private AuthenticateStaff $authenticate,
        private StaffStore $staff,
        private AccessTokenIssuer $tokens,
        private TenantContext $tenantContext,
        private AuditRecorder $audit,
    ) {
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $tenantId = $this->tenantContext->requireId();

        $session = $this->authenticate->handle(new AuthenticateStaffInput(
            tenantId: $tenantId,
            phone: PhoneNumber::fromString($request->string('phone')->toString()),
            password: $request->string('password')->toString(),
            deviceName: $request->filled('device_name')
                ? $request->string('device_name')->toString()
                : 'api',
        ));

        $tenant = $this->tenantContext->tenant();

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $session->token->plainTextToken,
            'expires_at' => $session->token->expiresAt->format(DATE_ATOM),
            'staff' => new StaffResource($session->staff),
            'tenant' => $tenant === null ? null : new TenantResource($tenant),
        ], 201);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $this->requireUser($request);
        $staff = $this->staff->findById((int) $user->id);

        if ($staff === null) {
            throw new StaffNotFound();
        }

        $tenant = $this->tenantContext->tenant();

        return response()->json([
            'staff' => new StaffResource($staff),
            'tenant' => $tenant === null ? null : new TenantResource($tenant),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $this->requireUser($request);

        $this->tokens->revokeCurrent();

        $this->audit->record(
            $this->tenantContext->requireId(),
            'auth.logout',
            actorId: (int) $user->id,
            entityType: 'user',
            entityId: (int) $user->id,
        );

        return response()->json(null, 204);
    }

    public function devices(Request $request): AnonymousResourceCollection
    {
        $user = $this->requireUser($request);

        return DeviceTokenResource::collection($this->tokens->listDevices((int) $user->id));
    }

    public function destroyDevice(Request $request, int $device): JsonResponse
    {
        $user = $this->requireUser($request);
        $revoked = $this->tokens->revoke((int) $user->id, $device);

        if (! $revoked) {
            throw new DomainException('DEVICE_NOT_FOUND', 'El dispositivo no existe o ya fue revocado.', 404);
        }

        $this->audit->record(
            $this->tenantContext->requireId(),
            'auth.device_revoked',
            actorId: (int) $user->id,
            entityType: 'access_token',
            entityId: $device,
        );

        return response()->json(null, 204);
    }

    private function requireUser(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new DomainException('UNAUTHENTICATED', 'La petición requiere autenticación.', 401);
        }

        return $user;
    }
}
