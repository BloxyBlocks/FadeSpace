<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Application\Booking\SlotHold;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SlotHold
 */
final class SlotHoldResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var SlotHold $hold */
        $hold = $this->resource;

        return $hold->toArray();
    }
}
