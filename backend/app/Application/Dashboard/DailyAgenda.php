<?php

declare(strict_types=1);

namespace App\Application\Dashboard;

/**
 * Agenda diaria agrupada por silla (RF-17, T-152).
 */
final readonly class DailyAgenda
{
    /**
     * @param  list<AgendaChair>  $chairs
     */
    public function __construct(
        public string $date,
        public string $timezone,
        public array $chairs,
    ) {
    }
}
