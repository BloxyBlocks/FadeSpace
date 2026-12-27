<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Application\Catalog\CreateTimeBlockInput;
use App\Application\Catalog\ManageTimeBlock;
use App\Domain\Catalog\TimeBlockReason;
use App\Http\Requests\Api\V1\Admin\ListTimeBlocksRequest;
use App\Http\Requests\Api\V1\Admin\StoreTimeBlockRequest;
use App\Http\Resources\TimeBlockResource;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use App\Infrastructure\Tenancy\TenantContext;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

final readonly class TimeBlockController
{
    public function __construct(
        private ManageTimeBlock $blocks,
        private TenantContext $tenantContext,
    ) {
    }

    public function index(ListTimeBlocksRequest $request, int $barber): AnonymousResourceCollection
    {
        Gate::authorize('manageSchedules', User::class);

        $from = $request->filled('from')
            ? new DateTimeImmutable($request->string('from')->toString())
            : null;
        $to = $request->filled('to')
            ? new DateTimeImmutable($request->string('to')->toString())
            : null;

        return TimeBlockResource::collection(
            $this->blocks->list($this->tenantContext->requireId(), $barber, $from, $to),
        );
    }

    public function store(StoreTimeBlockRequest $request, int $barber): JsonResponse
    {
        Gate::authorize('manageSchedules', User::class);

        $user = $request->user();

        $block = $this->blocks->create(
            $this->tenantContext->requireId(),
            $barber,
            new CreateTimeBlockInput(
                startsAt: new DateTimeImmutable($request->string('starts_at')->toString()),
                endsAt: new DateTimeImmutable($request->string('ends_at')->toString()),
                reason: TimeBlockReason::from($request->string('reason')->toString()),
                createdBy: $user instanceof User ? (int) $user->id : null,
            ),
        );

        return TimeBlockResource::make($block)->response()->setStatusCode(201);
    }

    public function destroy(int $barber, int $block): JsonResponse
    {
        Gate::authorize('manageSchedules', User::class);

        $this->blocks->delete($this->tenantContext->requireId(), $barber, $block);

        return response()->json(null, 204);
    }
}
