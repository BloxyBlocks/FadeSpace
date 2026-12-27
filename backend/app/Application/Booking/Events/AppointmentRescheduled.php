<?php

declare(strict_types=1);

namespace App\Application\Booking\Events;

use App\Application\Booking\AppointmentRecord;

/**
 * Evento de dominio: una cita cambió de franja (RF-13).
 */
final readonly class AppointmentRescheduled
{
    public function __construct(public AppointmentRecord $appointment)
    {
    }
}
