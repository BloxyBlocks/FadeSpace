<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Identity\CommissionType;
use App\Domain\Shared\TenantId;
use App\Domain\Tenancy\Plan;
use App\Domain\Tenancy\TenantSettings;
use App\Domain\Tenancy\TenantStatus;
use App\Infrastructure\Persistence\Eloquent\Models\BarberSchedule;
use App\Infrastructure\Persistence\Eloquent\Models\Service;
use App\Infrastructure\Persistence\Eloquent\Models\Tenant;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use App\Infrastructure\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Datos de demostración para desarrollo local (C-15, T-123).
 *
 * Es idempotente: se puede ejecutar varias veces sin duplicar el tenant, el
 * personal, los servicios ni los horarios.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->firstOrCreate(
            ['domain' => 'demo.fadespace.test'],
            [
                'business_name' => 'FadeSpace Demo',
                'subscription_plan' => Plan::ProBarbershop->value,
                'status' => TenantStatus::Active->value,
                'settings' => TenantSettings::defaults()->toArray(),
            ],
        );

        app(TenantContext::class)->set(TenantId::fromString($tenant->id));

        try {
            $this->seedAdmin();
            $barbers = $this->seedBarbers();
            $this->seedServices();
            $this->seedSchedules($barbers);
        } finally {
            app(TenantContext::class)->forget();
        }
    }

    private function seedAdmin(): void
    {
        if (User::query()->where('phone', '+573001234567')->exists()) {
            return;
        }

        User::factory()->admin()->create([
            'name' => 'Administrador Demo',
            'phone' => '+573001234567',
            'email' => 'admin@fadespace.test',
            'password' => Hash::make('FadeSpace123!'),
        ]);
    }

    /**
     * @return list<User>
     */
    private function seedBarbers(): array
    {
        $definitions = [
            ['name' => 'Andrés Pérez', 'phone' => '+573001112233', 'type' => CommissionType::Percentage, 'rate' => '35.00'],
            ['name' => 'Camilo Rojas', 'phone' => '+573001112244', 'type' => CommissionType::FixedService, 'rate' => '8000.00'],
            ['name' => 'Valentina Díaz', 'phone' => '+573001112255', 'type' => CommissionType::ChairRental, 'rate' => '25000.00'],
        ];

        $barbers = [];

        foreach ($definitions as $definition) {
            $barber = User::query()->where('phone', $definition['phone'])->first();

            if (! $barber instanceof User) {
                $barber = User::factory()
                    ->commission($definition['type'], $definition['rate'])
                    ->create([
                        'name' => $definition['name'],
                        'phone' => $definition['phone'],
                        'email' => null,
                        'password' => Hash::make('FadeSpace123!'),
                    ]);
            }

            $barbers[] = $barber;
        }

        return $barbers;
    }

    private function seedServices(): void
    {
        $services = [
            ['name' => 'Corte clásico', 'price' => '25000.00', 'duration_minutes' => 30, 'buffer_minutes' => 5],
            ['name' => 'Corte + barba', 'price' => '35000.00', 'duration_minutes' => 45, 'buffer_minutes' => 10],
            ['name' => 'Barba', 'price' => '15000.00', 'duration_minutes' => 20, 'buffer_minutes' => 5],
            ['name' => 'Corte niño', 'price' => '20000.00', 'duration_minutes' => 25, 'buffer_minutes' => 5],
        ];

        foreach ($services as $service) {
            Service::query()->firstOrCreate(
                ['name' => $service['name']],
                [
                    'price' => $service['price'],
                    'duration_minutes' => $service['duration_minutes'],
                    'buffer_minutes' => $service['buffer_minutes'],
                    'is_active' => true,
                ],
            );
        }
    }

    /**
     * @param  list<User>  $barbers
     */
    private function seedSchedules(array $barbers): void
    {
        foreach ($barbers as $barber) {
            foreach ([1, 2, 3, 4, 5, 6] as $weekday) {
                $this->schedule($barber, $weekday, '09:00:00', '13:00:00');
                $this->schedule($barber, $weekday, '14:00:00', '19:00:00');
            }
        }
    }

    private function schedule(User $barber, int $weekday, string $start, string $end): void
    {
        BarberSchedule::query()->firstOrCreate(
            [
                'barber_id' => $barber->id,
                'weekday' => $weekday,
                'start_time' => $start,
            ],
            ['end_time' => $end],
        );
    }
}
