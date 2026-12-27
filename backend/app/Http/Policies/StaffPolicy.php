<?php

declare(strict_types=1);

namespace App\Http\Policies;

use App\Infrastructure\Persistence\Eloquent\Models\User;

/**
 * Autorización por rol del personal (RF-03, ESC-22).
 */
final class StaffPolicy
{
    public function manageBarbers(User $user): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    public function manageServices(User $user): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    public function manageSettings(User $user): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    public function manageSchedules(User $user): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    public function viewStaff(User $user, User $staff): bool
    {
        return $user->is_active
            && ($user->isAdmin() || (int) $user->id === (int) $staff->id);
    }

    public function updateCommission(User $user): bool
    {
        return $user->is_active && $user->isAdmin();
    }
}
