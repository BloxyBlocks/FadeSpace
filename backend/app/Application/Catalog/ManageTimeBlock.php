<?php

declare(strict_types=1);

namespace App\Application\Catalog;

use App\Application\Catalog\Events\ChairBlocked;
use App\Application\Catalog\Ports\TimeBlockEventPublisher;
use App\Application\Catalog\Ports\TimeBlockStore;
use App\Application\Identity\Ports\StaffStore;
use App\Application\Identity\StaffRecord;
use App\Application\Shared\AuditRecorder;
use App\Domain\Catalog\Exceptions\TimeBlockNotFound;
use App\Domain\Identity\Exceptions\StaffNotFound;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\TenantId;
use DateTimeImmutable;

/**
 * Bloqueos de tiempo de una silla (RF-07, RN-09, RN-21).
 *
 * La validación de traslapes con citas se completará cuando exista la agenda
 * (T-130/T-132); aquí se impide que dos bloqueos del mismo barbero se pisen.
 */
final readonly class ManageTimeBlock
{
    public function __construct(
        private StaffStore $staff,
        private TimeBlockStore $blocks,
        private TimeBlockEventPublisher $events,
        private AuditRecorder $audit,
    ) {
    }

    /**
     * @return list<TimeBlockRecord>
     */
    public function list(
        TenantId $tenantId,
        int $barberId,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): array {
        $this->requireBarber($barberId);

        return $this->blocks->listForBarber($barberId, $from, $to);
    }

    public function create(TenantId $tenantId, int $barberId, CreateTimeBlockInput $input): TimeBlockRecord
    {
        $barber = $this->requireBarber($barberId);

        if ($input->startsAt >= $input->endsAt) {
            throw new DomainException(
                'INVALID_TIME_BLOCK',
                'El bloqueo debe terminar después de su inicio.',
            );
        }

        if ($this->blocks->overlaps($barberId, $input->startsAt, $input->endsAt)) {
            throw new DomainException(
                'TIME_BLOCK_OVERLAP',
                'El bloqueo se traslapa con otro bloqueo del mismo barbero.',
                409,
            );
        }

        $block = $this->blocks->create($barberId, $input);

        $this->audit->record(
            $tenantId,
            'time_block.created',
            entityType: 'user',
            entityId: $barber->id,
            after: $block->toArray(),
        );

        $this->events->chairBlocked($tenantId, $barberId, $block, ChairBlocked::ACTION_CREATED);

        return $block;
    }

    public function delete(TenantId $tenantId, int $barberId, int $blockId): void
    {
        $barber = $this->requireBarber($barberId);
        $block = $this->blocks->findForBarber($barberId, $blockId);

        if ($block === null) {
            throw new TimeBlockNotFound();
        }

        $this->blocks->delete($blockId);

        $this->audit->record(
            $tenantId,
            'time_block.deleted',
            entityType: 'user',
            entityId: $barber->id,
            before: $block->toArray(),
        );

        $this->events->chairBlocked($tenantId, $barberId, $block, ChairBlocked::ACTION_DELETED);
    }

    private function requireBarber(int $barberId): StaffRecord
    {
        $barber = $this->staff->findById($barberId);

        if ($barber === null || ! $barber->isBarber()) {
            throw new StaffNotFound();
        }

        return $barber;
    }
}
