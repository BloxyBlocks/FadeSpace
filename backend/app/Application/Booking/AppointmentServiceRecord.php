<?php

declare(strict_types=1);

namespace App\Application\Booking;

final readonly class AppointmentServiceRecord
{
    public function __construct(
        public int $id,
        public int $serviceId,
        public string $serviceName,
        public string $price,
        public int $durationMinutes,
        public int $bufferMinutes,
        public int $position,
    ) {
    }

    /**
     * @return array{id: int, service_id: int, service_name: string, price: string, duration_minutes: int, buffer_minutes: int, position: int}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'service_id' => $this->serviceId,
            'service_name' => $this->serviceName,
            'price' => $this->price,
            'duration_minutes' => $this->durationMinutes,
            'buffer_minutes' => $this->bufferMinutes,
            'position' => $this->position,
        ];
    }
}
