<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

enum CancelledBy: string
{
    case Customer = 'customer';
    case Barber = 'barber';
    case Admin = 'admin';
    case System = 'system';
}
