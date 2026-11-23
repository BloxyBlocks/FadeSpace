<?php

declare(strict_types=1);

namespace App\Infrastructure\Identity;

use App\Application\Identity\Ports\StaffStore;
use App\Application\Identity\StaffDraft;
use App\Application\Identity\StaffRecord;
use App\Domain\Identity\CommissionType;
use App\Domain\Identity\Exceptions\StaffNotFound;
use App\Domain\Identity\Role;
use App\Domain\Shared\TenantId;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;

final readonly class EloquentStaffStore implements StaffStore
{
    public function create(StaffDraft $draft): StaffRecord
    {
        $user = new User();
        $user->forceFill([
            // Valor explícito de confianza: el trait lo sobrescribe si hay contexto.
            'tenant_id' => $draft->tenantId->value(),
            'name' => $draft->name,
            'phone' => $draft->phone,
            'email' => $draft->email,
            'password' => $draft->passwordHash,
            'role' => $draft->role->value,
            'commission_type' => $draft->commissionType?->value,
            'commission_rate' => $draft->commissionRate,
            'is_active' => $draft->isActive,
            'email_verified_at' => null,
        ]);
        $user->save();

        return $this->toRecord($user);
    }

    public function findById(int $id): ?StaffRecord
    {
        $user = User::query()->find($id);

        return $user instanceof User ? $this->toRecord($user) : null;
    }

    public function findActiveByPhone(string $phone): ?StaffRecord
    {
        $user = User::query()->where('phone', $phone)->where('is_active', true)->first();

        return $user instanceof User ? $this->toRecord($user) : null;
    }

    public function phoneExists(string $phone, ?int $exceptId = null): bool
    {
        return User::query()
            ->where('phone', $phone)
            ->when($exceptId !== null, function (Builder $query) use ($exceptId): void {
                $query->whereKeyNot($exceptId);
            })
            ->exists();
    }

    public function emailExists(string $email, ?int $exceptId = null): bool
    {
        return User::query()
            ->where('email', $email)
            ->when($exceptId !== null, function (Builder $query) use ($exceptId): void {
                $query->whereKeyNot($exceptId);
            })
            ->exists();
    }

    public function countActiveBarbers(): int
    {
        return (int) User::query()
            ->where('role', Role::Barber->value)
            ->where('is_active', true)
            ->count();
    }

    public function listBarbers(bool $includeInactive = false): array
    {
        $query = User::query()->where('role', Role::Barber->value);

        if (! $includeInactive) {
            $query->where('is_active', true);
        }

        $users = $query->orderBy('name')->get();

        $records = $users->map(fn (User $user): StaffRecord => $this->toRecord($user));

        return array_values($records->all());
    }

    public function updateProfile(int $id, string $name, ?string $email): StaffRecord
    {
        $user = $this->requireUser($id);
        $user->forceFill(['name' => $name, 'email' => $email])->save();

        return $this->toRecord($user);
    }

    public function updateCommission(int $id, CommissionType $type, string $rate): StaffRecord
    {
        $user = $this->requireUser($id);
        $user->forceFill(['commission_type' => $type->value, 'commission_rate' => $rate])->save();

        return $this->toRecord($user);
    }

    public function setActive(int $id, bool $active): StaffRecord
    {
        $user = $this->requireUser($id);
        $user->forceFill(['is_active' => $active])->save();

        return $this->toRecord($user);
    }

    public function markLogin(int $id, DateTimeImmutable $at): void
    {
        $this->requireUser($id)->forceFill(['last_login_at' => $at])->save();
    }

    private function requireUser(int $id): User
    {
        $user = User::query()->find($id);

        if (! $user instanceof User) {
            throw new StaffNotFound();
        }

        return $user;
    }

    private function toRecord(User $user): StaffRecord
    {
        return new StaffRecord(
            id: (int) $user->id,
            tenantId: TenantId::fromString($user->tenant_id),
            name: $user->name,
            phone: $user->phone,
            email: $user->email,
            passwordHash: $user->password,
            role: $user->role,
            commissionType: $user->commission_type,
            commissionRate: $user->commission_rate,
            isActive: $user->is_active,
            lastLoginAt: $this->toImmutable($user->last_login_at),
        );
    }

    private function toImmutable(?DateTimeInterface $value): ?DateTimeImmutable
    {
        return $value === null ? null : DateTimeImmutable::createFromInterface($value);
    }
}
