<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog;

use App\Application\Catalog\CreateTimeBlockInput;
use App\Application\Catalog\Ports\TimeBlockStore;
use App\Application\Catalog\TimeBlockRecord;
use App\Infrastructure\Persistence\Eloquent\Models\TimeBlock;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;

final readonly class EloquentTimeBlockStore implements TimeBlockStore
{
    private const DATETIME_FORMAT = 'Y-m-d H:i:s';

    public function listForBarber(int $barberId, ?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array
    {
        $query = TimeBlock::query()
            ->where('barber_id', $barberId)
            ->orderBy('starts_at');

        if ($from !== null) {
            $query->where('ends_at', '>', $this->toDatabase($from));
        }

        if ($to !== null) {
            $query->where('starts_at', '<', $this->toDatabase($to));
        }

        $blocks = $query->get();

        return array_values($blocks->map(
            fn (TimeBlock $block): TimeBlockRecord => $this->toRecord($block),
        )->all());
    }

    public function listForBarbersBetween(
        array $barberIds,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): array {
        $grouped = [];

        foreach ($barberIds as $barberId) {
            $grouped[$barberId] = [];
        }

        if ($barberIds === []) {
            return $grouped;
        }

        $blocks = TimeBlock::query()
            ->whereIn('barber_id', $barberIds)
            ->where('ends_at', '>', $this->toDatabase($from))
            ->where('starts_at', '<', $this->toDatabase($to))
            ->orderBy('starts_at')
            ->get();

        foreach ($blocks as $block) {
            $grouped[(int) $block->barber_id][] = $this->toRecord($block);
        }

        return $grouped;
    }

    public function findForBarber(int $barberId, int $blockId): ?TimeBlockRecord
    {
        $block = TimeBlock::query()
            ->where('barber_id', $barberId)
            ->find($blockId);

        return $block instanceof TimeBlock ? $this->toRecord($block) : null;
    }

    public function create(int $barberId, CreateTimeBlockInput $input): TimeBlockRecord
    {
        $block = new TimeBlock();
        $block->forceFill([
            'barber_id' => $barberId,
            'starts_at' => $this->toDatabase($input->startsAt),
            'ends_at' => $this->toDatabase($input->endsAt),
            'reason' => $input->reason->value,
            'created_by' => $input->createdBy,
        ])->save();

        return $this->toRecord($block);
    }

    public function delete(int $blockId): void
    {
        TimeBlock::query()->whereKey($blockId)->delete();
    }

    public function overlaps(
        int $barberId,
        DateTimeImmutable $startsAt,
        DateTimeImmutable $endsAt,
        ?int $exceptId = null,
    ): bool {
        return TimeBlock::query()
            ->where('barber_id', $barberId)
            ->where('starts_at', '<', $this->toDatabase($endsAt))
            ->where('ends_at', '>', $this->toDatabase($startsAt))
            ->when($exceptId !== null, function (Builder $query) use ($exceptId): void {
                $query->whereKeyNot($exceptId);
            })
            ->exists();
    }

    private function toRecord(TimeBlock $block): TimeBlockRecord
    {
        return new TimeBlockRecord(
            id: (int) $block->id,
            barberId: (int) $block->barber_id,
            startsAt: $this->toImmutable($block->starts_at),
            endsAt: $this->toImmutable($block->ends_at),
            reason: $block->reason,
            createdBy: $block->created_by === null ? null : (int) $block->created_by,
        );
    }

    private function toImmutable(DateTimeInterface $value): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone('UTC'));
    }

    private function toDatabase(DateTimeImmutable $value): string
    {
        return $value->setTimezone(new DateTimeZone('UTC'))->format(self::DATETIME_FORMAT);
    }
}
