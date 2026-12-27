<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Application\Catalog\ServiceRecord;
use App\Domain\Scheduling\ServiceDuration;

/**
 * Servicios resueltos de una reserva con sus totales (RN-06, RN-08).
 */
final readonly class ResolvedBooking
{
    /**
     * @param  list<ServiceRecord>  $services
     * @param  list<ServiceDuration>  $durations
     */
    public function __construct(
        public array $services,
        public array $durations,
        public int $occupiedMinutes,
        public int $bufferMinutes,
        public string $totalPrice,
    ) {
    }
}
