<?php

declare(strict_types=1);

namespace App\Application\Booking\Events;

use App\Application\Booking\AppointmentRecord;

/**
 * Evento de dominio: cambió el estado operativo de una cita (RF-27).
 */
final readonly class AppointmentStatusChanged
{
    public function __construct(public AppointmentRecord $appointment)
    {
    }
}
