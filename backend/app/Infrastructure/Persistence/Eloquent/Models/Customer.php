<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\BelongsToTenant;
use Database\Factories\CustomerFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $tenant_id
 * @property string $name
 * @property string $phone
 * @property int $visits_count
 * @property \DateTimeInterface|null $last_visit_at
 * @property int|null $preferred_barber_id
 * @property string|null $notes
 * @property bool $whatsapp_opt_in
 * @property \DateTimeInterface|null $opt_in_at
 * @property \DateTimeInterface|null $anonymized_at
 */
#[Fillable(['name', 'phone', 'visits_count', 'last_visit_at', 'preferred_barber_id', 'notes', 'whatsapp_opt_in', 'opt_in_at', 'anonymized_at'])]
class Customer extends Model implements AuthenticatableContract
{
    use Authenticatable;
    use BelongsToTenant;
    use HasApiTokens;
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    protected static function newFactory(): CustomerFactory
    {
        return CustomerFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visits_count' => 'integer',
            'last_visit_at' => 'datetime',
            'whatsapp_opt_in' => 'boolean',
            'opt_in_at' => 'datetime',
            'anonymized_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function preferredBarber(): BelongsTo
    {
        return $this->belongsTo(User::class, 'preferred_barber_id');
    }
}
