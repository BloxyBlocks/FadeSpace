<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use DateTimeImmutable;

/**
 * "Primer disponible": franja más temprana y, ante empate, menor carga (RN-14).
 */
final readonly class FirstAvailableSelector
{
    /**
     * @param  list<BarberAvailability>  $candidates
     * @param  array<int, int>  $dailyLoads  Citas activas por barbero para la fecha
     */
    public function select(array $candidates, array $dailyLoads = []): ?SelectedSlot
    {
        $best = null;
        $bestStartAt = PHP_INT_MAX;
        $bestLoad = PHP_INT_MAX;

        foreach ($candidates as $candidate) {
            $load = $dailyLoads[$candidate->barberId] ?? 0;

            foreach ($candidate->slots as $slot) {
                $startAt = $slot->range->start->getTimestamp();

                if ($best === null
                    || $startAt < $bestStartAt
                    || ($startAt === $bestStartAt && ($load < $bestLoad
                        || ($load === $bestLoad && $candidate->barberId < $best->barberId)))) {
                    $best = new SelectedSlot($candidate->barberId, $slot);
                    $bestStartAt = $startAt;
                    $bestLoad = $load;
                }
            }
        }

        return $best;
    }

    /**
     * Elige el barbero de menor carga que tenga disponible un inicio exacto.
     *
     * @param  list<BarberAvailability>  $candidates
     * @param  array<int, int>  $dailyLoads
     */
    public function selectAt(
        array $candidates,
        DateTimeImmutable $start,
        array $dailyLoads = [],
    ): ?SelectedSlot {
        $best = null;
        $bestLoad = PHP_INT_MAX;

        foreach ($candidates as $candidate) {
            $load = $dailyLoads[$candidate->barberId] ?? 0;

            foreach ($candidate->slots as $slot) {
                if ($slot->range->start->getTimestamp() !== $start->getTimestamp()) {
                    continue;
                }

                if ($best === null
                    || $load < $bestLoad
                    || ($load === $bestLoad && $candidate->barberId < $best->barberId)) {
                    $best = new SelectedSlot($candidate->barberId, $slot);
                    $bestLoad = $load;
                }
            }
        }

        return $best;
    }
}
