<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Application\Booking\AppointmentRecord;
use App\Application\Booking\AppointmentServiceRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AppointmentRecord
 */
final class AppointmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var AppointmentRecord $appointment */
        $appointment = $this->resource;

        return [
            'id' => $appointment->id,
            'booking_reference' => $appointment->bookingReference,
            'barber_id' => $appointment->barberId,
            'customer_id' => $appointment->customerId,
            'status' => $appointment->status->value,
            'scheduled_date' => $appointment->scheduledDate,
            'start' => $appointment->start->format(DATE_ATOM),
            'end' => $appointment->end->format(DATE_ATOM),
            'buffer_minutes' => $appointment->bufferMinutes,
            'total_price' => $appointment->totalPrice,
            'source' => $appointment->source->value,
            'is_walk_in' => $appointment->isWalkIn,
            'cancelled_at' => $appointment->cancelledAt?->format(DATE_ATOM),
            'cancelled_by' => $appointment->cancelledBy?->value,
            'cancel_reason' => $appointment->cancelReason,
            'services' => array_map(
                static fn (AppointmentServiceRecord $service): array => $service->toArray(),
                $appointment->services,
            ),
        ];
    }
}
