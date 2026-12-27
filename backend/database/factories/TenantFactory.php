<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Tenancy\Plan;
use App\Domain\Tenancy\TenantSettings;
use App\Domain\Tenancy\TenantStatus;
use App\Infrastructure\Persistence\Eloquent\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    /**
     * @var class-string<Tenant>
     */
    protected $model = Tenant::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $slug = strtolower(fake()->unique()->bothify('barber-####'));

        return [
            'domain' => $slug.'.fadespace.test',
            'business_name' => fake()->company(),
            'subscription_plan' => Plan::FreeChair->value,
            'status' => TenantStatus::Active->value,
            'settings' => TenantSettings::defaults()->toArray(),
        ];
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TenantStatus::Suspended->value,
        ]);
    }

    public function plan(Plan $plan): static
    {
        return $this->state(fn (array $attributes): array => [
            'subscription_plan' => $plan->value,
        ]);
    }
}
