<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Application\Catalog\ServiceRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ServiceRecord
 */
final class ServiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ServiceRecord $service */
        $service = $this->resource;

        return $service->toArray();
    }
}
