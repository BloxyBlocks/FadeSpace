<?php

declare(strict_types=1);

namespace App\Application\Catalog\Ports;

use App\Application\Catalog\CreateTimeBlockInput;
use App\Application\Catalog\TimeBlockRecord;
use DateTimeImmutable;

interface TimeBlockStore
{
    /**
     * @return list<TimeBlockRecord>
     */
    public function listForBarber(int $barberId, ?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array;

    /**
     * @param  list<int>  $barberIds
     * @return array<int, list<TimeBlockRecord>> Indexado por barbero
     */
    public function listForBarbersBetween(
        array $barberIds,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array;

    public function findForBarber(int $barberId, int $blockId): ?TimeBlockRecord;

    public function create(int $barberId, CreateTimeBlockInput $input): TimeBlockRecord;

    public function delete(int $blockId): void;

    public function overlaps(int $barberId, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt, ?int $exceptId = null): bool;
}
