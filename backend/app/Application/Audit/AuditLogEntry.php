<?php

declare(strict_types=1);

namespace App\Application\Audit;

use DateTimeImmutable;

/**
 * Entrada de auditoría lista para presentar (RF-38, US-21).
 */
final readonly class AuditLogEntry
{
    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function __construct(
        public int $id,
        public string $action,
        public ?int $actorId,
        public ?string $actorName,
        public ?string $entityType,
        public ?string $entityId,
        public ?string $ip,
        public DateTimeImmutable $createdAt,
        public array $before,
        public array $after,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        return [
            'before' => $this->before,
            'after' => $this->after,
        ];
    }
}
