<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Application\Identity\CreateBarberInput;
use App\Application\Identity\ManageBarber;
use App\Application\Identity\UpdateBarberInput;
use App\Domain\Identity\CommissionType;
use App\Domain\Shared\PhoneNumber;
use App\Http\Requests\Api\V1\Admin\DeactivateBarberRequest;
use App\Http\Requests\Api\V1\Admin\StoreBarberRequest;
use App\Http\Requests\Api\V1\Admin\UpdateBarberRequest;
use App\Http\Resources\StaffResource;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use App\Infrastructure\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

final readonly class BarberController
{
    public function __construct(
        private ManageBarber $barbers,
        private TenantContext $tenantContext,
    ) {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('manageBarbers', User::class);

        return StaffResource::collection(
            $this->barbers->list($this->tenantContext->requireId(), $request->boolean('include_inactive')),
        );
    }

    public function show(int $barber): JsonResponse
    {
        Gate::authorize('manageBarbers', User::class);

        return StaffResource::make(
            $this->barbers->find($this->tenantContext->requireId(), $barber),
        )->response();
    }

    public function store(StoreBarberRequest $request): JsonResponse
    {
        Gate::authorize('manageBarbers', User::class);

        $barber = $this->barbers->create($this->tenantContext->requireId(), new CreateBarberInput(
            name: $request->string('name')->toString(),
            phone: PhoneNumber::fromString($request->string('phone')->toString()),
            email: $request->filled('email') ? $request->string('email')->toString() : null,
            password: $request->string('password')->toString(),
            commissionType: CommissionType::from($request->string('commission_type')->toString()),
            commissionRate: $request->string('commission_rate')->toString(),
        ));

        return StaffResource::make($barber)->response()->setStatusCode(201);
    }

    public function update(UpdateBarberRequest $request, int $barber): JsonResponse
    {
        Gate::authorize('manageBarbers', User::class);

        $commissionType = $request->filled('commission_type')
            ? CommissionType::from($request->string('commission_type')->toString())
            : null;

        $updated = $this->barbers->update(
            $this->tenantContext->requireId(),
            $barber,
            new UpdateBarberInput(
                name: $request->filled('name') ? $request->string('name')->toString() : null,
                email: $request->exists('email')
                    ? ($request->filled('email') ? $request->string('email')->toString() : null)
                    : null,
                commissionType: $commissionType,
                commissionRate: $request->filled('commission_rate')
                    ? $request->string('commission_rate')->toString()
                    : null,
            ),
        );

        return StaffResource::make($updated)->response();
    }

    public function deactivate(DeactivateBarberRequest $request, int $barber): JsonResponse
    {
        Gate::authorize('manageBarbers', User::class);

        $deactivated = $this->barbers->deactivate(
            $this->tenantContext->requireId(),
            $barber,
            $request->filled('reassign_to') ? $request->integer('reassign_to') : null,
        );

        return StaffResource::make($deactivated)->response();
    }

    public function activate(int $barber): JsonResponse
    {
        Gate::authorize('manageBarbers', User::class);

        return StaffResource::make(
            $this->barbers->activate($this->tenantContext->requireId(), $barber),
        )->response();
    }
}
