<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

enum AppointmentSource: string
{
    case Web = 'web';
    case BarberApp = 'barber_app';
    case Admin = 'admin';
    case Rescue = 'rescue';
}
