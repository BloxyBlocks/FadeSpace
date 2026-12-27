<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Application\Tenancy\UpdateTenantSettings;
use App\Domain\Tenancy\Exceptions\TenantNotFound;
use App\Http\Requests\Api\V1\Admin\UpdateTenantSettingsRequest;
use App\Http\Resources\TenantSettingsResource;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use App\Infrastructure\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final readonly class SettingsController
{
    public function __construct(
        private UpdateTenantSettings $settings,
        private TenantContext $tenantContext,
    ) {
    }

    public function show(): JsonResponse
    {
        Gate::authorize('manageSettings', User::class);

        $tenant = $this->tenantContext->tenant();

        if ($tenant === null) {
            throw TenantNotFound::forId($this->tenantContext->requireId()->value());
        }

        return TenantSettingsResource::make($tenant->settings)->response();
    }

    public function update(UpdateTenantSettingsRequest $request): JsonResponse
    {
        Gate::authorize('manageSettings', User::class);

        $updated = $this->settings->handle(
            $this->tenantContext->requireId(),
            $request->validated(),
        );

        $this->tenantContext->set($updated->id, $updated);

        return TenantSettingsResource::make($updated->settings)->response();
    }
}
