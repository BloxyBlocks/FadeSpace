<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Public;

use App\Application\Booking\AvailabilityQuery;
use App\Application\Booking\GetAvailability;
use App\Http\Requests\Api\V1\Public\AvailabilityRequest;
use App\Http\Resources\AvailabilityResource;
use App\Infrastructure\Tenancy\TenantContext;

final readonly class AvailabilityController
{
    public function __construct(
        private GetAvailability $availability,
        private TenantContext $tenantContext,
    ) {
    }

    public function __invoke(AvailabilityRequest $request): AvailabilityResource
    {
        /** @var list<int> $serviceIds */
        $serviceIds = array_map(
            static fn (mixed $id): int => (int) $id,
            (array) $request->input('service_ids', []),
        );

        $query = new AvailabilityQuery(
            serviceIds: $serviceIds,
            barberId: $request->filled('barber_id') ? $request->integer('barber_id') : null,
            date: $request->string('date')->toString(),
        );

        return AvailabilityResource::make(
            $this->availability->forDate($this->tenantContext->requireId(), $query),
        );
    }
}
