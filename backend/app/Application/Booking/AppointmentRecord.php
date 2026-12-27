<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Domain\Scheduling\AppointmentSource;
use App\Domain\Scheduling\AppointmentStatus;
use App\Domain\Scheduling\CancelledBy;
use App\Domain\Shared\TenantId;
use DateTimeImmutable;

final readonly class AppointmentRecord
{
    /**
     * @param  list<AppointmentServiceRecord>  $services
     */
    public function __construct(
        public int $id,
        public TenantId $tenantId,
        public string $bookingReference,
        public int $barberId,
        public int $customerId,
        public AppointmentStatus $status,
        public string $scheduledDate,
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
        public int $bufferMinutes,
        public string $totalPrice,
        public AppointmentSource $source,
        public bool $isWalkIn,
        public ?DateTimeImmutable $cancelledAt,
        public ?CancelledBy $cancelledBy,
        public ?string $cancelReason,
        public array $services = [],
        public ?string $customerName = null,
        public ?string $customerPhone = null,
        public ?string $barberName = null,
        public ?int $queuePosition = null,
    ) {
    }

    /**
     * Servicios de la cita en texto, para la agenda del dashboard.
     */
    public function servicesLabel(): string
    {
        $names = array_map(
            static fn (AppointmentServiceRecord $service): string => $service->serviceName,
            $this->services,
        );

        return $names === [] ? 'Sin servicios' : implode(' + ', $names);
    }
}
