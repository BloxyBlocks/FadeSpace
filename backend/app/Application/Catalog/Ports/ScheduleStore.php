<?php

declare(strict_types=1);

namespace App\Application\Catalog\Ports;

use App\Application\Catalog\BarberScheduleRecord;
use App\Domain\Catalog\ScheduleWindow;

interface ScheduleStore
{
    /**
     * @return list<BarberScheduleRecord>
     */
    public function listForBarber(int $barberId): array;

    /**
     * @param  list<int>  $barberIds
     * @return array<int, list<BarberScheduleRecord>> Indexado por barbero
     */
    public function listForBarbers(array $barberIds): array;

    /**
     * Reemplaza de forma atómica el horario semanal del barbero.
     *
     * @param  list<ScheduleWindow>  $windows
     * @return list<BarberScheduleRecord>
     */
    public function replaceForBarber(int $barberId, array $windows): array;

    public function clearForBarber(int $barberId): void;
}
