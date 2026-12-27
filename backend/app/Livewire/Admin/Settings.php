<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Application\Tenancy\UpdateTenantSettings;
use App\Domain\Shared\DomainException;
use App\Domain\Tenancy\TenantSettings;
use App\Livewire\Concerns\InteractsWithDashboard;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Configuración del tenant: horario de atención, marca y reglas de reserva
 * (RF-06, RN-07, RN-10, T-151).
 */
#[Layout('components.layouts.app')]
#[Title('Configuración')]
final class Settings extends Component
{
    use InteractsWithDashboard;

    /** @var list<int> */
    public const SLOT_GRIDS = [5, 10, 15, 20, 30];

    /** @var list<string> */
    public const PAYMENT_METHODS = ['cash', 'nequi', 'daviplata', 'card', 'transfer'];

    public string $timezone = 'America/Bogota';

    public string $currency = 'COP';

    public string $locale = 'es_CO';

    public int|string $slotGridMinutes = 15;

    public int|string $minAdvanceMinutes = 30;

    public int|string $maxAdvanceDays = 30;

    public int|string $cancelWindowMinutes = 60;

    public int|string $graceMinutes = 15;

    /** @var list<string> */
    public array $paymentMethods = ['cash', 'nequi', 'daviplata', 'card', 'transfer'];

    /** @var list<array{weekday: int, is_open: bool, opens_at: string, closes_at: string}> */
    public array $days = [];

    public string $primaryColor = '#0F172A';

    public string $secondaryColor = '#F97316';

    public string $accentColor = '#22C55E';

    public string $errorMessage = '';

    public string $statusMessage = '';

    public function mount(): void
    {
        $this->fillFrom($this->tenant()->settings);
    }

    public function save(UpdateTenantSettings $update): void
    {
        $this->resetFeedback();
        $this->validate([
            'timezone' => ['required', 'timezone:all'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'locale' => ['required', 'regex:/^[a-z]{2}(?:_[A-Z]{2})?$/'],
            'slotGridMinutes' => ['required', 'integer', 'in:5,10,15,20,30'],
            'minAdvanceMinutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'maxAdvanceDays' => ['required', 'integer', 'min:1', 'max:365'],
            'cancelWindowMinutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'graceMinutes' => ['required', 'integer', 'min:0', 'max:240'],
            'paymentMethods' => ['required', 'array', 'min:1'],
            'paymentMethods.*' => ['required', 'in:cash,nequi,daviplata,card,transfer', 'distinct'],
            'days' => ['required', 'array', 'size:7'],
            'days.*.weekday' => ['required', 'integer', 'between:0,6'],
            'days.*.is_open' => ['required', 'boolean'],
            'days.*.opens_at' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'days.*.closes_at' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'primaryColor' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'secondaryColor' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accentColor' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        try {
            $updated = $update->handle($this->tenantId(), [
                'timezone' => $this->timezone,
                'currency' => strtoupper($this->currency),
                'locale' => $this->locale,
                'slot_grid_minutes' => (int) $this->slotGridMinutes,
                'min_advance_minutes' => (int) $this->minAdvanceMinutes,
                'max_advance_days' => (int) $this->maxAdvanceDays,
                'cancel_window_minutes' => (int) $this->cancelWindowMinutes,
                'grace_minutes' => (int) $this->graceMinutes,
                'payment_methods' => array_values($this->paymentMethods),
                'business_hours' => array_map(
                    static fn (array $day): array => [
                        'weekday' => (int) $day['weekday'],
                        'is_open' => (bool) $day['is_open'],
                        'opens_at' => (string) $day['opens_at'],
                        'closes_at' => (string) $day['closes_at'],
                    ],
                    array_values($this->days),
                ),
                'brand' => [
                    'primary_color' => strtoupper($this->primaryColor),
                    'secondary_color' => strtoupper($this->secondaryColor),
                    'accent_color' => strtoupper($this->accentColor),
                ],
            ]);
        } catch (DomainException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $this->fillFrom($updated->settings);
        $this->statusMessage = 'Configuración guardada.';
    }

    public function render(): View
    {
        return view('livewire.admin.settings', [
            'weekdayOptions' => Schedules::weekdayOptions(),
            'slotGridOptions' => self::SLOT_GRIDS,
            'paymentMethodOptions' => self::paymentMethodLabels(),
            'commonTimezones' => [
                'America/Bogota',
                'America/Mexico_City',
                'America/Lima',
                'America/Santiago',
                'America/Argentina/Buenos_Aires',
                'America/Caracas',
                'America/Panama',
                'America/New_York',
                'Europe/Madrid',
                'UTC',
            ],
        ]);
    }

    /**
     * @return array<string, string>
     */
    public static function paymentMethodLabels(): array
    {
        return [
            'cash' => 'Efectivo',
            'nequi' => 'Nequi',
            'daviplata' => 'Daviplata',
            'card' => 'Tarjeta',
            'transfer' => 'Transferencia',
        ];
    }

    private function fillFrom(TenantSettings $settings): void
    {
        $this->timezone = $settings->timezone;
        $this->currency = $settings->currency;
        $this->locale = $settings->locale;
        $this->slotGridMinutes = $settings->slotGridMinutes;
        $this->minAdvanceMinutes = $settings->minAdvanceMinutes;
        $this->maxAdvanceDays = $settings->maxAdvanceDays;
        $this->cancelWindowMinutes = $settings->cancelWindowMinutes;
        $this->graceMinutes = $settings->graceMinutes;
        $this->paymentMethods = $settings->paymentMethods;

        $this->days = [];

        foreach ($settings->businessHours->days as $day) {
            $this->days[] = [
                'weekday' => $day->weekday,
                'is_open' => $day->isOpen,
                'opens_at' => $day->opensAt,
                'closes_at' => $day->closesAt,
            ];
        }

        $this->primaryColor = $settings->brand->primary;
        $this->secondaryColor = $settings->brand->secondary;
        $this->accentColor = $settings->brand->accent;
    }

    private function resetFeedback(): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';
    }
}
