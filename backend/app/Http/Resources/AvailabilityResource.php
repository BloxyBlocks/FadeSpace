<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Application\Booking\AvailabilityBarber;
use App\Application\Booking\AvailabilityResult;
use App\Application\Booking\AvailabilitySlot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AvailabilityResult
 */
final class AvailabilityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var AvailabilityResult $result */
        $result = $this->resource;

        return [
            'date' => $result->date,
            'timezone' => $result->timezone,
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
                    'start' => $slot->range->start->format(DATE_ATOM),
                    'end' => $slot->range->end->format(DATE_ATOM),
                    'barber_ids' => $slot->barberIds,
                ],
                $result->slots,
            ),
        ];
    }
}
