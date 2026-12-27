<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Booking\Ports\BookingEventPublisher;
use App\Application\Booking\SuggestNoShowAppointments;
use App\Application\Tenancy\Ports\TenantStore;
use App\Infrastructure\Tenancy\TenantContext;
use Illuminate\Console\Command;

/**
 * Emite sugerencias de `no_show` para las citas que superaron la gracia (RN-20, T-144).
 */
final class SuggestNoShowAppointmentsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'appointments:suggest-no-show';

    /**
     * @var string
     */
    protected $description = 'Emite las sugerencias de inasistencia para las citas que superaron el tiempo de gracia.';

    public function __construct(
        private readonly TenantStore $tenants,
        private readonly SuggestNoShowAppointments $suggestions,
        private readonly BookingEventPublisher $events,
        private readonly TenantContext $context,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $suggested = 0;

        foreach ($this->tenants->listAll() as $tenant) {
            $this->context->set($tenant->id, $tenant);

            try {
                foreach ($this->suggestions->list($tenant->id) as $appointment) {
                    $this->events->appointmentNoShowSuggested($appointment);
                    $suggested++;
                }
            } finally {
                $this->context->forget();
            }
        }

        $this->info(sprintf('Sugerencias de inasistencia: %d.', $suggested));

        return self::SUCCESS;
    }
}
