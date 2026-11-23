<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Models;

use App\Domain\Identity\CommissionType;
use App\Domain\Identity\Role;
use App\Infrastructure\Persistence\Eloquent\Concerns\BelongsToTenant;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $tenant_id
 * @property string $name
 * @property string $phone
 * @property string|null $email
 * @property string $password
 * @property Role $role
 * @property CommissionType|null $commission_type
 * @property string|null $commission_rate
 * @property bool $is_active
 * @property \DateTimeInterface|null $last_login_at
 */
#[Fillable(['name', 'phone', 'email', 'password', 'role', 'commission_type', 'commission_rate', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    use BelongsToTenant;
    use HasApiTokens;
    /** @use HasFactory<UserFactory> */
    use HasFactory;
    use Notifiable;

    /**
     * El modelo no vive en App\Models, así que la resolución automática del
     * factory generaría Database\Factories\Infrastructure\...\UserFactory.
     *
     * @return UserFactory
     */
    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'commission_type' => CommissionType::class,
            'commission_rate' => 'decimal:2',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role->isAdmin();
    }

    public function isBarber(): bool
    {
        return $this->role->isBarber();
    }
}
