<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Application\Identity\DeviceToken;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DeviceToken
 */
final class DeviceTokenResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var DeviceToken $device */
        $device = $this->resource;

        return [
            'id' => $device->id,
            'name' => $device->name,
            'last_used_at' => $device->lastUsedAt?->format(DATE_ATOM),
            'expires_at' => $device->expiresAt?->format(DATE_ATOM),
            'created_at' => $device->createdAt?->format(DATE_ATOM),
        ];
    }
}
