<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Realtime;

use App\Application\Booking\AvailabilityBarber;
use App\Application\Booking\AvailabilityQuery;
use App\Application\Booking\AvailabilitySlot;
use App\Application\Booking\GetAvailability;
use App\Domain\Shared\DomainException;
use App\Http\Requests\Api\V1\Realtime\AvailabilitySnapshotRequest;
use App\Infrastructure\Realtime\RealtimePayload;
use App\Infrastructure\Tenancy\TenantChannelAuthorizer;
use App\Infrastructure\Tenancy\TenantContext;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;

/**
 * Snapshot de disponibilidad de un barbero (T-205, ESC-21).
 *
 * Disponible para personal activo del tenant o clientes con token de reserva;
 * un display token de TV nunca puede acceder (RN-29).
 */
final readonly class AvailabilitySnapshotController
{
    public function __construct(
        private GetAvailability $availability,
        private TenantChannelAuthorizer $authorizer,
        private TenantContext $context,
    ) {
    }

    public function __invoke(AvailabilitySnapshotRequest $request): JsonResponse
    {
        $tenantId = $this->context->requireId();
        $principal = $request->user();
        $barberId = $request->integer('barber_id');

        if (! $principal instanceof Authenticatable
            || ! $this->authorizer->canAccessAvailability($principal, $tenantId->value(), $barberId)) {
            throw new DomainException(
                'FORBIDDEN',
                'No tienes permisos para ver esta disponibilidad.',
                403,
            );
        }

        /** @var list<int> $serviceIds */
        $serviceIds = array_map(
            static fn (mixed $id): int => (int) $id,
            (array) $request->input('service_ids', []),
        );

        $result = $this->availability->forDate($tenantId, new AvailabilityQuery(
            serviceIds: $serviceIds,
            barberId: $barberId,
            date: $request->string('date')->toString(),
        ));

        return response()->json(RealtimePayload::envelope($tenantId->value(), [
            'date' => $result->date,
            'timezone' => $result->timezone,
            'barber_id' => $barberId,
            'occupied_minutes' => $result->occupiedMinutes,
            'buffer_minutes' => $result->bufferMinutes,
            'barbers' => array_map(
                static fn (AvailabilityBarber $barber): array => [
                    'id' => $barber->id,
                    'name' => $barber->name,
                ],
                $result->barbers,
            ),
            'slots' => array_map(
                static fn (AvailabilitySlot $slot): array => [
                    'start' => RealtimePayload::instant($slot->range->start),
                    'end' => RealtimePayload::instant($slot->range->end),
                    'barber_ids' => $slot->barberIds,
                ],
                $result->slots,
            ),
        ]));
    }
}
