<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Models;

use App\Domain\Scheduling\AppointmentSource;
use App\Domain\Scheduling\AppointmentStatus;
use App\Domain\Scheduling\CancelledBy;
use App\Infrastructure\Persistence\Eloquent\Concerns\BelongsToTenant;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $tenant_id
 * @property string $booking_reference
 * @property int $barber_id
 * @property int $customer_id
 * @property AppointmentStatus $status
 * @property \DateTimeInterface $scheduled_date
 * @property \DateTimeInterface $scheduled_start
 * @property \DateTimeInterface $scheduled_end
 * @property int $buffer_minutes
 * @property \DateTimeInterface|null $actual_start
 * @property \DateTimeInterface|null $actual_end
 * @property bool $is_walk_in
 * @property int|null $queue_position
 * @property string $total_price
 * @property AppointmentSource $source
 * @property string|null $idempotency_key
 * @property \DateTimeInterface|null $cancelled_at
 * @property CancelledBy|null $cancelled_by
 * @property string|null $cancel_reason
 */
#[Fillable(['booking_reference', 'barber_id', 'customer_id', 'status', 'scheduled_date', 'scheduled_start', 'scheduled_end', 'buffer_minutes', 'actual_start', 'actual_end', 'is_walk_in', 'queue_position', 'total_price', 'source', 'idempotency_key', 'cancelled_at', 'cancelled_by', 'cancel_reason'])]
class Appointment extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<AppointmentFactory> */
    use HasFactory;

    protected static function newFactory(): AppointmentFactory
    {
        return AppointmentFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AppointmentStatus::class,
            'scheduled_date' => 'date',
            'scheduled_start' => 'datetime',
            'scheduled_end' => 'datetime',
            'buffer_minutes' => 'integer',
            'actual_start' => 'datetime',
            'actual_end' => 'datetime',
            'is_walk_in' => 'boolean',
            'queue_position' => 'integer',
            'total_price' => 'decimal:2',
            'source' => AppointmentSource::class,
            'cancelled_at' => 'datetime',
            'cancelled_by' => CancelledBy::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function barber(): BelongsTo
    {
        return $this->belongsTo(User::class, 'barber_id');
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return HasMany<AppointmentService, $this>
     */
    public function services(): HasMany
    {
        return $this->hasMany(AppointmentService::class);
    }
}
