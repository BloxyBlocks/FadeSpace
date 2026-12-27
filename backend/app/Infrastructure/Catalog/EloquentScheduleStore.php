<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog;

use App\Application\Catalog\BarberScheduleRecord;
use App\Application\Catalog\Ports\ScheduleStore;
use App\Domain\Catalog\ScheduleWindow;
use App\Infrastructure\Persistence\Eloquent\Models\BarberSchedule;

final readonly class EloquentScheduleStore implements ScheduleStore
{
    public function listForBarber(int $barberId): array
    {
        $schedules = BarberSchedule::query()
            ->where('barber_id', $barberId)
            ->orderBy('weekday')
            ->orderBy('start_time')
            ->get();

        return array_values($schedules->map(
            fn (BarberSchedule $schedule): BarberScheduleRecord => $this->toRecord($schedule),
        )->all());
    }

    public function listForBarbers(array $barberIds): array
    {
        $grouped = [];

        foreach ($barberIds as $barberId) {
            $grouped[$barberId] = [];
        }

        if ($barberIds === []) {
            return $grouped;
        }

        $schedules = BarberSchedule::query()
            ->whereIn('barber_id', $barberIds)
            ->orderBy('weekday')
            ->orderBy('start_time')
            ->get();

        foreach ($schedules as $schedule) {
            $grouped[(int) $schedule->barber_id][] = $this->toRecord($schedule);
        }

        return $grouped;
    }

    /**
     * @param  list<ScheduleWindow>  $windows
     * @return list<BarberScheduleRecord>
     */
    public function replaceForBarber(int $barberId, array $windows): array
    {
        BarberSchedule::query()->where('barber_id', $barberId)->delete();

        foreach ($windows as $window) {
            BarberSchedule::query()->create([
                'barber_id' => $barberId,
                'weekday' => $window->weekday,
                'start_time' => $window->startsAt.':00',
                'end_time' => $window->endsAt.':00',
            ]);
        }

        return $this->listForBarber($barberId);
    }

    public function clearForBarber(int $barberId): void
    {
        BarberSchedule::query()->where('barber_id', $barberId)->delete();
    }

    private function toRecord(BarberSchedule $schedule): BarberScheduleRecord
    {
        return new BarberScheduleRecord(
            id: (int) $schedule->id,
            barberId: (int) $schedule->barber_id,
            weekday: (int) $schedule->weekday,
            startTime: substr((string) $schedule->start_time, 0, 5),
            endTime: substr((string) $schedule->end_time, 0, 5),
        );
    }
}
