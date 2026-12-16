<?php

declare(strict_types=1);

namespace App\Application\Booking\Events;

use App\Application\Booking\AppointmentRecord;

/**
 * Evento de dominio: una cita confirmada superó la gracia y sugiere `no_show` (RN-20).
 */
final readonly class AppointmentNoShowSuggested
{
    public function __construct(public AppointmentRecord $appointment)
    {
    }
}
