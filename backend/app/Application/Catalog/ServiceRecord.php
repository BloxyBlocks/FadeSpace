<?php

declare(strict_types=1);

namespace App\Application\Catalog;

/**
 * Vista de un servicio del catálogo (RF-05).
 */
final readonly class ServiceRecord
{
    public function __construct(
        public int $id,
        public string $name,
        public string $price,
        public int $durationMinutes,
        public int $bufferMinutes,
        public bool $isActive,
    ) {
    }

    /**
     * @return array{id: int, name: string, price: string, duration_minutes: int, buffer_minutes: int, is_active: bool}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'price' => $this->price,
            'duration_minutes' => $this->durationMinutes,
            'buffer_minutes' => $this->bufferMinutes,
            'is_active' => $this->isActive,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (int) $data['id'],
            name: (string) $data['name'],
            price: (string) $data['price'],
            durationMinutes: (int) $data['duration_minutes'],
            bufferMinutes: (int) $data['buffer_minutes'],
            isActive: (bool) $data['is_active'],
        );
    }
}
