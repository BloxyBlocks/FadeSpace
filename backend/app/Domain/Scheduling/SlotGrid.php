<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\Shared\DomainException;
use DateTimeImmutable;

/**
 * Genera inicios de franja sobre una cuadrícula configurable (RN-07).
 */
final readonly class SlotGrid
{
    /**
     * @return list<DateTimeImmutable>
     */
    public function starts(
        DateTimeImmutable $opensAt,
        DateTimeImmutable $closesAt,
        int $gridMinutes,
        int $occupiedMinutes,
    ): array {
        if ($gridMinutes < 1) {
            throw new DomainException(
                'INVALID_SLOT_GRID',
                'La cuadrícula debe ser mayor que cero.',
                422,
            );
        }

        if ($occupiedMinutes < 1) {
            throw new DomainException(
                'INVALID_SLOT_GRID',
                'La duración ocupada debe ser mayor que cero.',
                422,
            );
        }

        if ($opensAt >= $closesAt) {
            return [];
        }

        $starts = [];
        $cursor = $opensAt;
        $limit = 0;

        while ($cursor->modify(sprintf('+%d minutes', $occupiedMinutes)) <= $closesAt) {
            $starts[] = $cursor;
            $cursor = $cursor->modify(sprintf('+%d minutes', $gridMinutes));

            if (++$limit > 2_000) {
                throw new DomainException(
                    'SLOT_GRID_TOO_LARGE',
                    'La ventana de disponibilidad es demasiado amplia.',
                    422,
                );
            }
        }

        return $starts;
    }
}
