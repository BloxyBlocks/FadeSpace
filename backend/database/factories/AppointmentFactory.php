<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Scheduling\AppointmentSource;
use App\Domain\Scheduling\AppointmentStatus;
use App\Infrastructure\Persistence\Eloquent\Models\Appointment;
use App\Infrastructure\Persistence\Eloquent\Models\Customer;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    /**
     * @var class-string<Appointment>
     */
    protected $model = Appointment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = new DateTimeImmutable('2026-12-07 14:00:00');

        return [
            'booking_reference' => strtoupper(fake()->unique()->bothify('??####??')),
            'barber_id' => User::factory(),
            'customer_id' => Customer::factory(),
            'status' => AppointmentStatus::Confirmed->value,
            'scheduled_date' => $start->format('Y-m-d'),
            'scheduled_start' => $start->format('Y-m-d H:i:s'),
            'scheduled_end' => $start->modify('+30 minutes')->format('Y-m-d H:i:s'),
            'buffer_minutes' => 0,
            'is_walk_in' => false,
            'total_price' => '0.00',
            'source' => AppointmentSource::Web->value,
        ];
    }
}
