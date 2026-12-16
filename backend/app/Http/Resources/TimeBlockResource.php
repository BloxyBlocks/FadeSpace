<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Application\Catalog\TimeBlockRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TimeBlockRecord
 */
final class TimeBlockResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var TimeBlockRecord $block */
        $block = $this->resource;

        return [
            'id' => $block->id,
            'barber_id' => $block->barberId,
            'starts_at' => $block->startsAt->format(DATE_ATOM),
            'ends_at' => $block->endsAt->format(DATE_ATOM),
            'reason' => $block->reason->value,
            'created_by' => $block->createdBy,
        ];
    }
}
