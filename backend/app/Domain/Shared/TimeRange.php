<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Rango temporal semiabierto `[start, end)` inmutable (RN-09, C-18).
 */
final readonly class TimeRange
{
    public DateTimeImmutable $start;

    public DateTimeImmutable $end;

    public function __construct(DateTimeImmutable $start, DateTimeImmutable $end)
    {
        if ($start >= $end) {
            throw new DomainException(
                'INVALID_TIME_RANGE',
                'El rango debe terminar después de su inicio.',
                422,
            );
        }

        $this->start = $start;
        $this->end = $end;
    }

    public static function fromStrings(string $start, string $end): self
    {
        return new self(new DateTimeImmutable($start), new DateTimeImmutable($end));
    }

    public function overlaps(self $other): bool
    {
        return $this->start < $other->end && $other->start < $this->end;
    }

    public function contains(DateTimeImmutable $instant): bool
    {
        return $this->start <= $instant && $instant < $this->end;
    }

    public function containsRange(self $other): bool
    {
        return $this->start <= $other->start && $other->end <= $this->end;
    }

    public function durationMinutes(): int
    {
        return intdiv($this->end->getTimestamp() - $this->start->getTimestamp(), 60);
    }

    /**
     * @return array{start: string, end: string}
     */
    public function toArray(): array
    {
        return [
            'start' => $this->start->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM),
            'end' => $this->end->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM),
        ];
    }
}
