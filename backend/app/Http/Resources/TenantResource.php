<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Application\Tenancy\TenantRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TenantRecord
 */
final class TenantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var TenantRecord $tenant */
        $tenant = $this->resource;

        return [
            'id' => $tenant->id->value(),
            'domain' => $tenant->domain->value(),
            'business_name' => $tenant->businessName,
            'plan' => $tenant->plan->value,
            'status' => $tenant->status->value,
            'settings' => $tenant->settings->toArray(),
        ];
    }
}
