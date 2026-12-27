<?php

declare(strict_types=1);

namespace App\Domain\Identity;

enum CommissionType: string
{
    case Percentage = 'percentage';
    case FixedService = 'fixed_service';
    case ChairRental = 'chair_rental';
}
