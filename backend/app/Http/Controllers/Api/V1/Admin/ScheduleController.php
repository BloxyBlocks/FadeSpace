<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Application\Catalog\ManageSchedule;
use App\Domain\Catalog\ScheduleWindow;
use App\Http\Requests\Api\V1\Admin\UpdateScheduleRequest;
use App\Http\Resources\BarberScheduleResource;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use App\Infrastructure\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

final readonly class ScheduleController
{
    public function __construct(
        private ManageSchedule $schedules,
        private TenantContext $tenantContext,
    ) {
    }

    public function index(int $barber): AnonymousResourceCollection
    {
        Gate::authorize('manageSchedules', User::class);

        return BarberScheduleResource::collection(
            $this->schedules->list($this->tenantContext->requireId(), $barber),
        );
    }

    public function replace(UpdateScheduleRequest $request, int $barber): AnonymousResourceCollection
    {
        Gate::authorize('manageSchedules', User::class);

        /** @var list<array{weekday: int|string, start_time: string, end_time: string}> $rows */
        $rows = $request->validated('schedules');

        $windows = array_map(
            static fn (array $row): ScheduleWindow => new ScheduleWindow(
                weekday: (int) $row['weekday'],
                startsAt: (string) $row['start_time'],
                endsAt: (string) $row['end_time'],
            ),
            $rows,
        );

        return BarberScheduleResource::collection(
            $this->schedules->replace(
                $this->tenantContext->requireId(),
                $barber,
                array_values($windows),
            ),
        );
    }

    public function clear(int $barber): JsonResponse
    {
        Gate::authorize('manageSchedules', User::class);

        $this->schedules->clear($this->tenantContext->requireId(), $barber);

        return response()->json(null, 204);
    }
}
