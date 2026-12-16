<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Infrastructure\Persistence\Eloquent\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * @var class-string<Customer>
     */
    protected $model = Customer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '+57310'.fake()->unique()->numerify('#######'),
            'visits_count' => 0,
            'last_visit_at' => null,
            'preferred_barber_id' => null,
            'notes' => null,
            'whatsapp_opt_in' => false,
            'opt_in_at' => null,
            'anonymized_at' => null,
        ];
    }

    public function withConsent(bool $whatsappOptIn = false): static
    {
        return $this->state(fn (): array => [
            'opt_in_at' => now(),
            'whatsapp_opt_in' => $whatsappOptIn,
        ]);
    }
}
