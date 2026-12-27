<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Application\Shared\AuditRecorder;
use App\Application\Shared\TransactionManager;
use App\Application\Tenancy\Ports\TenantStore;
use App\Domain\Shared\TenantId;
use App\Domain\Tenancy\Exceptions\TenantNotFound;
use App\Domain\Tenancy\TenantSettings;

/**
 * Actualización de la configuración del tenant (RF-06, RN-07, RN-10, RN-16, RN-40).
 */
final readonly class UpdateTenantSettings
{
    /** @var list<string> */
    private const ALLOWED_KEYS = [
        'timezone',
        'currency',
        'locale',
        'slot_grid_minutes',
        'min_advance_minutes',
        'max_advance_days',
        'cancel_window_minutes',
        'grace_minutes',
        'payment_methods',
        'business_hours',
        'brand',
    ];

    public function __construct(
        private TenantStore $tenants,
        private TransactionManager $transactions,
        private AuditRecorder $audit,
    ) {
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public function handle(TenantId $tenantId, array $changes): TenantRecord
    {
        $tenant = $this->tenants->findById($tenantId);

        if ($tenant === null) {
            throw TenantNotFound::forId($tenantId->value());
        }

        $before = $tenant->settings->toArray();
        $updatedSettings = TenantSettings::fromArray($this->merge($before, $changes));

        $updated = $this->transactions->transactional(
            fn (): TenantRecord => $this->tenants->updateSettings($tenantId, $updatedSettings),
        );

        $this->audit->record(
            $tenantId,
            'settings.updated',
            entityType: 'tenant',
            entityId: $tenantId->value(),
            before: $before,
            after: $updated->settings->toArray(),
        );

        return $updated;
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function merge(array $current, array $changes): array
    {
        foreach (self::ALLOWED_KEYS as $key) {
            if (! array_key_exists($key, $changes)) {
                continue;
            }

            $value = $changes[$key];

            if ($key === 'brand' && is_array($value)) {
                $currentBrand = $current['brand'] ?? [];

                if (! is_array($currentBrand)) {
                    $currentBrand = [];
                }

                $current[$key] = array_merge($currentBrand, $value);

                continue;
            }

            $current[$key] = $value;
        }

        return $current;
    }
}
