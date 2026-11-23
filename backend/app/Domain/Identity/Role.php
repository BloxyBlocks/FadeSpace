<?php

declare(strict_types=1);

namespace App\Domain\Identity;

enum Role: string
{
    case Admin = 'admin';
    case Barber = 'barber';

    public function isAdmin(): bool
    {
        return $this === self::Admin;
    }

    public function isBarber(): bool
    {
        return $this === self::Barber;
    }
}
