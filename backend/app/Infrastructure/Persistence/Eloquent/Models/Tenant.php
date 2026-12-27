<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Models;

use App\Domain\Tenancy\Plan;
use App\Domain\Tenancy\TenantStatus;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $domain
 * @property string $business_name
 * @property Plan $subscription_plan
 * @property TenantStatus $status
 * @property array<string, mixed> $settings
 */
#[Fillable(['domain', 'business_name', 'subscription_plan', 'status', 'settings'])]
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;
    use HasUuids;

    /**
     * El modelo no vive en App\Models, así que la resolución automática del
     * factory generaría Database\Factories\Infrastructure\...\TenantFactory.
     *
     * @return TenantFactory
     */
    protected static function newFactory(): TenantFactory
    {
        return TenantFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subscription_plan' => Plan::class,
            'status' => TenantStatus::class,
            'settings' => 'array',
        ];
    }
}
