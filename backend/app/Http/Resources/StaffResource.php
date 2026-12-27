<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Application\Identity\StaffRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StaffRecord
 */
final class StaffResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var StaffRecord $staff */
        $staff = $this->resource;

        return [
            'id' => $staff->id,
            'name' => $staff->name,
            'phone' => $staff->phone,
            'email' => $staff->email,
            'role' => $staff->role->value,
            'commission_type' => $staff->commissionType?->value,
            'commission_rate' => $staff->commissionRate,
            'is_active' => $staff->isActive,
            'last_login_at' => $staff->lastLoginAt?->format(DATE_ATOM),
        ];
    }
}
