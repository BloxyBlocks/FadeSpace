<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Booking\ExpirePendingAppointments;
use App\Application\Tenancy\Ports\TenantStore;
use App\Infrastructure\Tenancy\TenantContext;
use Illuminate\Console\Command;

/**
 * Expira las citas `pending` de todos los tenants (RN-18, T-145).
 */
final class ExpirePendingAppointmentsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'appointments:expire-pending';

    /**
     * @var string
     */
    protected $description = 'Cancela las citas pendientes que superaron el tiempo de expiración.';

    public function __construct(
        private readonly TenantStore $tenants,
        private readonly ExpirePendingAppointments $expire,
        private readonly TenantContext $context,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $expired = 0;

        foreach ($this->tenants->listAll() as $tenant) {
            $this->context->set($tenant->id, $tenant);

            try {
                $expired += $this->expire->expire($tenant->id);
            } finally {
                $this->context->forget();
            }
        }

        $this->info(sprintf('Citas pendientes expiradas: %d.', $expired));

        return self::SUCCESS;
    }
}
