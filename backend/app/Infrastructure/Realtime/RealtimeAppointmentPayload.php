<?php

declare(strict_types=1);

namespace App\Infrastructure\Realtime;

use App\Application\Booking\AppointmentRecord;
use App\Application\Booking\AppointmentServiceRecord;

/**
 * Representación pública y minimizada de una cita para eventos y snapshots
 * (RF-27, RN-29, T-203/T-205).
 */
final class RealtimeAppointmentPayload
{
    /**
     * Payload apto para canales de personal, clientes y TV: nunca incluye
     * teléfono ni apellido completo del cliente.
     *
     * @return array<string, mixed>
     */
    public static function for(AppointmentRecord $appointment): array
    {
        return [
            'appointment_id' => $appointment->id,
            'booking_reference' => $appointment->bookingReference,
            'barber_id' => $appointment->barberId,
            'status' => $appointment->status->value,
            'scheduled_date' => $appointment->scheduledDate,
            'start' => RealtimePayload::instant($appointment->start),
            'end' => RealtimePayload::instant($appointment->end),
            'buffer_minutes' => $appointment->bufferMinutes,
            'total_price' => $appointment->totalPrice,
            'source' => $appointment->source->value,
            'is_walk_in' => $appointment->isWalkIn,
            'queue_position' => $appointment->queuePosition,
            'customer_display_name' => CustomerDisplayName::from($appointment->customerName),
            'service_names' => array_map(
                static fn (AppointmentServiceRecord $service): string => $service->serviceName,
                $appointment->services,
            ),
            'cancelled_at' => $appointment->cancelledAt === null
                ? null
                : RealtimePayload::instant($appointment->cancelledAt),
            'cancelled_by' => $appointment->cancelledBy?->value,
            'cancel_reason' => $appointment->cancelReason,
        ];
    }

    /**
     * Payload enriquecido para la agenda privada del barbero (T-205/T-222):
     * incluye nombre y teléfono completos solo para el personal autorizado.
     *
     * @return array<string, mixed>
     */
    public static function forStaffAgenda(AppointmentRecord $appointment): array
    {
        return [
            ...self::for($appointment),
            'customer_name' => $appointment->customerName,
            'customer_phone' => $appointment->customerPhone,
            'services' => array_map(
                static fn (AppointmentServiceRecord $service): array => $service->toArray(),
                $appointment->services,
            ),
        ];
    }
}
