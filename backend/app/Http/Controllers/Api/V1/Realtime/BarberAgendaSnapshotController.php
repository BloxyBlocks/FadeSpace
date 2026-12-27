<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Realtime;

use App\Application\Booking\AppointmentRecord;
use App\Application\Dashboard\AgendaChair;
use App\Application\Dashboard\GetDailyAgenda;
use App\Domain\Identity\Exceptions\StaffNotFound;
use App\Domain\Shared\DomainException;
use App\Http\Requests\Api\V1\Realtime\BarberAgendaSnapshotRequest;
use App\Infrastructure\Realtime\RealtimeAppointmentPayload;
use App\Infrastructure\Realtime\RealtimePayload;
use App\Infrastructure\Tenancy\TenantChannelAuthorizer;
use App\Infrastructure\Tenancy\TenantContext;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;

/**
 * Snapshot de la agenda diaria de un barbero (T-205, ESC-21).
 *
 * Solo el propio barbero o un administrador activo del tenant pueden leerlo;
 * incluye nombre y teléfono del cliente porque es un canal de personal.
 */
final readonly class BarberAgendaSnapshotController
{
    public function __construct(
        private GetDailyAgenda $agenda,
        private TenantChannelAuthorizer $authorizer,
        private TenantContext $context,
    ) {
    }

    public function __invoke(BarberAgendaSnapshotRequest $request, int $barber): JsonResponse
    {
        $tenantId = $this->context->requireId();
        $principal = $request->user();

        if (! $principal instanceof Authenticatable
            || ! $this->authorizer->canAccessBarber($principal, $tenantId->value(), $barber)) {
            throw new DomainException(
                'FORBIDDEN',
                'No tienes permisos para ver esta agenda.',
                403,
            );
        }

        $date = $request->filled('date') ? $request->string('date')->toString() : null;
        $agenda = $this->agenda->handle($tenantId, $date);
        $chair = $this->findChair($agenda->chairs, $barber);

        if ($chair === null) {
            throw new StaffNotFound();
        }

        $appointments = array_map(
            static fn (AppointmentRecord $record): array => RealtimeAppointmentPayload::forStaffAgenda($record),
            $chair->appointments,
        );

        return response()->json(RealtimePayload::envelope($tenantId->value(), [
            'date' => $agenda->date,
            'timezone' => $agenda->timezone,
            'barber' => [
                'id' => $chair->barberId,
                'name' => $chair->name,
                'is_active' => $chair->isActive,
            ],
            'appointments' => $appointments,
        ]));
    }

    /**
     * @param  list<AgendaChair>  $chairs
     */
    private function findChair(array $chairs, int $barberId): ?AgendaChair
    {
        foreach ($chairs as $chair) {
            if ($chair->barberId === $barberId) {
                return $chair;
            }
        }

        return null;
    }
}
