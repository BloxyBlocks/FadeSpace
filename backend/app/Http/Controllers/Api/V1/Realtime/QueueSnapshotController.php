<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Realtime;

use App\Application\Booking\AppointmentRecord;
use App\Application\Booking\AppointmentServiceRecord;
use App\Application\Dashboard\GetDailyAgenda;
use App\Domain\Scheduling\AppointmentStatus;
use App\Domain\Shared\DomainException;
use App\Http\Requests\Api\V1\Realtime\QueueSnapshotRequest;
use App\Infrastructure\Realtime\CustomerDisplayName;
use App\Infrastructure\Realtime\RealtimePayload;
use App\Infrastructure\Tenancy\TenantChannelAuthorizer;
use App\Infrastructure\Tenancy\TenantContext;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;

/**
 * Snapshot de la fila virtual del día (T-205, ESC-21).
 *
 * Visible para personal, clientes con token de reserva y pantallas de TV con
 * display token. Los datos personales llegan minimizados (RN-29): solo nombre
 * de pila e inicial del apellido, sin teléfono.
 */
final readonly class QueueSnapshotController
{
    public function __construct(
        private GetDailyAgenda $agenda,
        private TenantChannelAuthorizer $authorizer,
        private TenantContext $context,
    ) {
    }

    public function __invoke(QueueSnapshotRequest $request): JsonResponse
    {
        $tenantId = $this->context->requireId();
        $principal = $request->user();

        if (! $principal instanceof Authenticatable
            || ! $this->authorizer->canAccessQueue($principal, $tenantId->value())) {
            throw new DomainException(
                'FORBIDDEN',
                'No tienes permisos para ver la fila.',
                403,
            );
        }

        $date = $request->filled('date') ? $request->string('date')->toString() : null;
        $agenda = $this->agenda->handle($tenantId, $date);

        /** @var list<array{appointment_id: int, barber_id: int, barber_name: string, queue_position: int|null, customer_display_name: string, status: string, is_walk_in: bool, start: string, end: string, service_names: list<string>}> $entries */
        $entries = [];

        foreach ($agenda->chairs as $chair) {
            foreach ($chair->appointments as $appointment) {
                if (! $appointment->status->occupiesAgenda()) {
                    continue;
                }

                $entries[] = $this->entry($appointment, $chair->barberId, $chair->name);
            }
        }

        usort($entries, self::compareEntries(...));

        return response()->json(RealtimePayload::envelope($tenantId->value(), [
            'date' => $agenda->date,
            'timezone' => $agenda->timezone,
            'entries' => $entries,
        ]));
    }

    /**
     * @return array{appointment_id: int, barber_id: int, barber_name: string, queue_position: int|null, customer_display_name: string, status: string, is_walk_in: bool, start: string, end: string, service_names: list<string>}
     */
    private function entry(AppointmentRecord $appointment, int $barberId, string $barberName): array
    {
        return [
            'appointment_id' => $appointment->id,
            'barber_id' => $barberId,
            'barber_name' => $barberName,
            'queue_position' => $appointment->isWalkIn ? $appointment->queuePosition : null,
            'customer_display_name' => CustomerDisplayName::from($appointment->customerName),
            'status' => $appointment->status->value,
            'is_walk_in' => $appointment->isWalkIn,
            'start' => RealtimePayload::instant($appointment->start),
            'end' => RealtimePayload::instant($appointment->end),
            'service_names' => array_map(
                static fn (AppointmentServiceRecord $service): string => $service->serviceName,
                $appointment->services,
            ),
        ];
    }

    /**
     * Primero quien está en silla; luego *walk-ins* por posición de fila; y
     * finalmente el resto por hora de inicio.
     *
     * @param  array{appointment_id: int, barber_id: int, barber_name: string, queue_position: int|null, customer_display_name: string, status: string, is_walk_in: bool, start: string, end: string, service_names: list<string>}  $left
     * @param  array{appointment_id: int, barber_id: int, barber_name: string, queue_position: int|null, customer_display_name: string, status: string, is_walk_in: bool, start: string, end: string, service_names: list<string>}  $right
     */
    private static function compareEntries(array $left, array $right): int
    {
        $leftRank = $left['status'] === AppointmentStatus::InChair->value ? 0 : 1;
        $rightRank = $right['status'] === AppointmentStatus::InChair->value ? 0 : 1;

        if ($leftRank !== $rightRank) {
            return $leftRank <=> $rightRank;
        }

        $leftPosition = $left['queue_position'];
        $rightPosition = $right['queue_position'];

        if ($leftPosition !== $rightPosition) {
            if ($leftPosition === null) {
                return 1;
            }

            if ($rightPosition === null) {
                return -1;
            }

            return $leftPosition <=> $rightPosition;
        }

        $byStart = strcmp($left['start'], $right['start']);

        return $byStart !== 0 ? $byStart : $left['appointment_id'] <=> $right['appointment_id'];
    }
}
