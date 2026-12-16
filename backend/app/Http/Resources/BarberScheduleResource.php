<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Application\Catalog\BarberScheduleRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BarberScheduleRecord
 */
final class BarberScheduleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var BarberScheduleRecord $schedule */
        $schedule = $this->resource;

        return $schedule->toArray();
    }
}
