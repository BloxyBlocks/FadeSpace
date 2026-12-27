<?php

declare(strict_types=1);

namespace App\Infrastructure\Identity;

use App\Application\Identity\Ports\PasswordHasher;
use Illuminate\Support\Facades\Hash;

final readonly class LaravelPasswordHasher implements PasswordHasher
{
    public function hash(string $plain): string
    {
        return Hash::make($plain);
    }

    public function verify(string $plain, string $hash): bool
    {
        return Hash::check($plain, $hash);
    }
}
