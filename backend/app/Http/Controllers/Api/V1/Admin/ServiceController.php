<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Application\Catalog\CreateServiceInput;
use App\Application\Catalog\ManageService;
use App\Application\Catalog\UpdateServiceInput;
use App\Http\Requests\Api\V1\Admin\StoreServiceRequest;
use App\Http\Requests\Api\V1\Admin\UpdateServiceRequest;
use App\Http\Resources\ServiceResource;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use App\Infrastructure\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

final readonly class ServiceController
{
    public function __construct(
        private ManageService $services,
        private TenantContext $tenantContext,
    ) {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('manageServices', User::class);

        return ServiceResource::collection(
            $this->services->list(
                $this->tenantContext->requireId(),
                $request->boolean('include_inactive'),
            ),
        );
    }

    public function show(int $service): JsonResponse
    {
        Gate::authorize('manageServices', User::class);

        return ServiceResource::make(
            $this->services->find($this->tenantContext->requireId(), $service),
        )->response();
    }

    public function store(StoreServiceRequest $request): JsonResponse
    {
        Gate::authorize('manageServices', User::class);

        $service = $this->services->create(
            $this->tenantContext->requireId(),
            new CreateServiceInput(
                name: $request->string('name')->toString(),
                price: $request->string('price')->toString(),
                durationMinutes: $request->integer('duration_minutes'),
                bufferMinutes: $request->integer('buffer_minutes', 0),
            ),
        );

        return ServiceResource::make($service)->response()->setStatusCode(201);
    }

    public function update(UpdateServiceRequest $request, int $service): JsonResponse
    {
        Gate::authorize('manageServices', User::class);

        $updated = $this->services->update(
            $this->tenantContext->requireId(),
            $service,
            new UpdateServiceInput(
                name: $request->exists('name') ? $request->string('name')->toString() : null,
                price: $request->exists('price') ? $request->string('price')->toString() : null,
                durationMinutes: $request->exists('duration_minutes')
                    ? $request->integer('duration_minutes')
                    : null,
                bufferMinutes: $request->exists('buffer_minutes')
                    ? $request->integer('buffer_minutes')
                    : null,
            ),
        );

        return ServiceResource::make($updated)->response();
    }

    public function deactivate(int $service): JsonResponse
    {
        Gate::authorize('manageServices', User::class);

        return ServiceResource::make(
            $this->services->deactivate($this->tenantContext->requireId(), $service),
        )->response();
    }

    public function activate(int $service): JsonResponse
    {
        Gate::authorize('manageServices', User::class);

        return ServiceResource::make(
            $this->services->activate($this->tenantContext->requireId(), $service),
        )->response();
    }
}
