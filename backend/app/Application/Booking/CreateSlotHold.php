<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Application\Booking\Ports\SlotHoldStore;
use App\Application\Tenancy\Ports\TenantStore;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\TenantId;
use App\Domain\Shared\TimeRange;
use DateTimeZone;

/**
 * Reserva provisional de una franja durante 180 s (RF-09, RN-11, RN-12).
 */
final readonly class CreateSlotHold
{
    public function __construct(
        private GetAvailability $availability,
        private SlotHoldStore $holds,
        private TenantStore $tenants,
        private BookingPolicy $policy,
    ) {
    }

    public function create(TenantId $tenantId, CreateSlotHoldInput $input): SlotHold
    {
        $tenant = $this->tenants->findById($tenantId);

        if ($tenant === null) {
            throw new DomainException('TENANT_NOT_FOUND', 'La barbería no existe.', 404);
        }

        $timezone = new DateTimeZone($tenant->settings->timezone);
        $localDate = $input->start->setTimezone($timezone)->format('Y-m-d');
        $previous = $this->holds->findBySession($input->sessionId);

        $availability = $this->availability->forDate(
            $tenantId,
            new AvailabilityQuery($input->serviceIds, $input->barberId, $localDate),
            $previous?->id,
        );

        $matching = array_filter(
            $availability->slots,
            static fn (AvailabilitySlot $slot): bool => $slot->range->start->getTimestamp() === $input->start->getTimestamp(),
        );

        if ($matching === []) {
            throw new DomainException(
                'SLOT_TAKEN',
                'La franja ya no está disponible. Elige otra.',
                409,
            );
        }

        /** @var TimeRange $slot */
        $slot = array_values($matching)[0]->range;
        $draft = new SlotHoldDraft(
            sessionId: $input->sessionId,
            barberId: $input->barberId,
            localDate: $localDate,
            start: $slot->start,
            end: $slot->end,
            ttlSeconds: $this->policy->holdTtlSeconds,
        );

        return $this->holds->create($draft);
    }

    public function release(string $holdId, ?string $sessionId = null): bool
    {
        return $this->holds->release($holdId, $sessionId);
    }
}
