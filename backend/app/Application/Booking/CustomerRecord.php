<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Domain\Shared\TenantId;
use DateTimeImmutable;
use DateTimeInterface;

final readonly class CustomerRecord
{
    public function __construct(
        public int $id,
        public TenantId $tenantId,
        public string $name,
        public string $phone,
        public int $visitsCount,
        public bool $whatsappOptIn,
        public ?DateTimeImmutable $optInAt,
        public ?DateTimeImmutable $anonymizedAt,
    ) {
    }

    /**
     * @return array{id: int, name: string, phone: string, visits_count: int, whatsapp_opt_in: bool, opt_in_at: string|null}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'visits_count' => $this->visitsCount,
            'whatsapp_opt_in' => $this->whatsappOptIn,
            'opt_in_at' => $this->optInAt?->format(DateTimeInterface::ATOM),
        ];
    }
}
