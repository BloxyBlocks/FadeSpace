<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Public;

use App\Application\Booking\CreateSlotHold;
use App\Application\Booking\CreateSlotHoldInput;
use App\Domain\Shared\DomainException;
use App\Http\Requests\Api\V1\Public\CreateHoldRequest;
use App\Http\Resources\SlotHoldResource;
use App\Infrastructure\Tenancy\TenantContext;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class HoldController
{
    public function __construct(
        private CreateSlotHold $holds,
        private TenantContext $tenantContext,
    ) {
    }

    public function store(CreateHoldRequest $request): JsonResponse
    {
        /** @var list<int> $serviceIds */
        $serviceIds = array_map(
            static fn (mixed $id): int => (int) $id,
            (array) $request->input('service_ids', []),
        );

        $hold = $this->holds->create(
            $this->tenantContext->requireId(),
            new CreateSlotHoldInput(
                serviceIds: $serviceIds,
                barberId: $request->integer('barber_id'),
                start: new DateTimeImmutable($request->string('start')->toString()),
                sessionId: $request->string('session_id')->toString(),
            ),
        );

        return SlotHoldResource::make($hold)->response()->setStatusCode(201);
    }

    public function destroy(Request $request, string $hold): JsonResponse
    {
        $sessionId = trim((string) ($request->input('session_id') ?? $request->query('session_id', '')));

        if ($sessionId === '') {
            throw new DomainException(
                'BOOKING_SESSION_REQUIRED',
                'La sesión de reserva es obligatoria para liberar la franja.',
                422,
            );
        }

        if (! $this->holds->release($hold, $sessionId)) {
            throw new DomainException('HOLD_NOT_FOUND', 'La reserva provisional no existe.', 404);
        }

        return response()->json(null, 204);
    }
}
