<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Tenancy\TenantSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TenantSettings
 */
final class TenantSettingsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var TenantSettings $settings */
        $settings = $this->resource;

        return $settings->toArray();
    }
}
