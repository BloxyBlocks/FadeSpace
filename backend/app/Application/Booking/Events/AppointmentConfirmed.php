<?php

declare(strict_types=1);

namespace App\Application\Booking\Events;

use App\Application\Booking\AppointmentRecord;

/**
 * Evento de dominio: una cita quedó confirmada (RF-27).
 */
final readonly class AppointmentConfirmed
{
    public function __construct(public AppointmentRecord $appointment)
    {
    }
}
