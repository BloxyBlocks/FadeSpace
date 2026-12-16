<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Application\Catalog\ManageSchedule;
use App\Application\Identity\ManageBarber;
use App\Domain\Catalog\ScheduleWindow;
use App\Domain\Shared\DomainException;
use App\Livewire\Concerns\InteractsWithDashboard;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Horario semanal de cada silla (RF-07, RN-09, T-151).
 *
 * El panel reemplaza el horario completo del barbero en una sola operación
 * transaccional; `ManageSchedule` sigue siendo la autoridad sobre solapes y
 * horario de atención.
 */
#[Layout('components.layouts.app')]
#[Title('Horarios')]
final class Schedules extends Component
{
    use InteractsWithDashboard;

    public int|string|null $barberId = null;

    /** @var list<array{weekday: int|string, starts_at: string, ends_at: string}> */
    public array $windows = [];

    public string $errorMessage = '';

    public string $statusMessage = '';

    public function mount(): void
    {
        $barbers = app(ManageBarber::class)->list($this->tenantId(), true);

        if ($barbers !== []) {
            $this->loadSchedule((int) $barbers[0]->id);
        }
    }

    public function updatedBarberId(int|string|null $value): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $this->loadSchedule($value);
    }

    public function loadSchedule(int|string $barberId): void
    {
        $this->resetFeedback();
        $this->barberId = $barberId;
        $this->windows = [];

        try {
            $records = app(ManageSchedule::class)->list($this->tenantId(), (int) $barberId);
        } catch (DomainException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        foreach ($records as $record) {
            $this->windows[] = [
                'weekday' => $record->weekday,
                'starts_at' => $record->startTime,
                'ends_at' => $record->endTime,
            ];
        }

        $this->resetValidation();
    }

    public function addWindow(): void
    {
        $this->resetFeedback();

        $this->windows[] = [
            'weekday' => $this->nextWeekday(),
            'starts_at' => '09:00',
            'ends_at' => '18:00',
        ];
    }

    public function removeWindow(int $index): void
    {
        $this->resetFeedback();

        if (array_key_exists($index, $this->windows)) {
            $remaining = $this->windows;
            unset($remaining[$index]);
            $this->windows = array_values($remaining);
        }
    }

    public function save(ManageSchedule $schedules): void
    {
        $this->resetFeedback();
        $this->validate([
            'barberId' => ['required', 'integer'],
            'windows' => ['required', 'array', 'min:1'],
            'windows.*.weekday' => ['required', 'integer', 'between:0,6'],
            'windows.*.starts_at' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'windows.*.ends_at' => ['required', 'regex:/^\d{2}:\d{2}$/'],
        ]);

        try {
            $windows = array_map(
                static fn (array $window): ScheduleWindow => new ScheduleWindow(
                    weekday: (int) $window['weekday'],
                    startsAt: (string) $window['starts_at'],
                    endsAt: (string) $window['ends_at'],
                ),
                array_values($this->windows),
            );

            $schedules->replace($this->tenantId(), (int) $this->barberId, $windows);
        } catch (DomainException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $this->loadSchedule((int) $this->barberId);
        $this->statusMessage = 'Horario actualizado.';
    }

    public function clear(ManageSchedule $schedules): void
    {
        $this->resetFeedback();

        if ($this->barberId === null) {
            $this->errorMessage = 'Selecciona un barbero.';

            return;
        }

        try {
            $schedules->clear($this->tenantId(), (int) $this->barberId);
        } catch (DomainException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $this->windows = [];
        $this->statusMessage = 'Horario vaciado: la silla no aceptará reservas.';
    }

    public function render(ManageBarber $barbers): View
    {
        return view('livewire.admin.schedules', [
            'barberList' => $barbers->list($this->tenantId(), true),
            'weekdayOptions' => self::weekdayOptions(),
        ]);
    }

    /**
     * @return array<int, string>
     */
    public static function weekdayOptions(): array
    {
        return [
            0 => 'Domingo',
            1 => 'Lunes',
            2 => 'Martes',
            3 => 'Miércoles',
            4 => 'Jueves',
            5 => 'Viernes',
            6 => 'Sábado',
        ];
    }

    private function nextWeekday(): int
    {
        $used = array_map(
            static fn (array $window): int => (int) $window['weekday'],
            $this->windows,
        );

        foreach (array_keys(self::weekdayOptions()) as $weekday) {
            if (! in_array($weekday, $used, true)) {
                return $weekday;
            }
        }

        return 1;
    }

    private function resetFeedback(): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';
    }
}
