<?php

declare(strict_types=1);

namespace App\Application\Booking\Ports;

use App\Application\Booking\AppointmentDraft;
use App\Application\Booking\AppointmentRecord;
use App\Domain\Scheduling\AppointmentStatus;
use App\Domain\Scheduling\CancelledBy;
use App\Domain\Shared\TimeRange;
use DateTimeImmutable;

interface AppointmentStore
{
    public function findByIdempotencyKey(string $key): ?AppointmentRecord;

    public function bookingReferenceExists(string $reference): bool;

    public function findById(int $id): ?AppointmentRecord;

    public function findForCustomer(int $customerId, int $id): ?AppointmentRecord;

    /**
     * @return list<AppointmentRecord>
     */
    public function listForCustomer(int $customerId): array;

    /**
     * @param  list<int>  $barberIds
     * @return list<AppointmentRecord>
     */
    public function listActiveForBarbersOnDate(array $barberIds, string $localDate): array;

    /**
     * @return list<AppointmentRecord>
     */
    public function listForDate(?int $barberId, string $localDate): array;

    /**
     * Citas confirmadas cuyo inicio ya superó el umbral de gracia (RN-20).
     *
     * @return list<AppointmentRecord>
     */
    public function listConfirmedStartedBefore(DateTimeImmutable $threshold): array;

    /**
     * Serializa las escrituras de agenda de una silla (ADR-003).
     */
    public function lockBarber(int $barberId): void;

    public function overlaps(int $barberId, TimeRange $range, ?int $exceptId = null): bool;

    public function create(AppointmentDraft $draft): AppointmentRecord;

    public function updateStatus(
        int $id,
        AppointmentStatus $status,
        ?DateTimeImmutable $cancelledAt = null,
        ?CancelledBy $cancelledBy = null,
        ?string $cancelReason = null,
    ): AppointmentRecord;

    public function reschedule(
        int $id,
        string $scheduledDate,
        DateTimeImmutable $start,
        DateTimeImmutable $end,
    ): AppointmentRecord;

    /**
     * @return list<AppointmentRecord>
     */
    public function listPendingCreatedBefore(DateTimeImmutable $cutoff): array;
}
