<?php

declare(strict_types=1);

namespace App\Application\Audit;

/**
 * Página de resultados de auditoría (T-154).
 */
final readonly class AuditLogPage
{
    /**
     * @param  list<AuditLogEntry>  $entries
     */
    public function __construct(
        public array $entries,
        public int $total,
        public int $page,
        public int $perPage,
    ) {
    }

    public function lastPage(): int
    {
        if ($this->total === 0) {
            return 1;
        }

        return (int) ceil($this->total / $this->perPage);
    }

    public function hasPrevious(): bool
    {
        return $this->page > 1;
    }

    public function hasNext(): bool
    {
        return $this->page < $this->lastPage();
    }
}
