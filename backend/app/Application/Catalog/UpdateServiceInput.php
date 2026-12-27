<?php

declare(strict_types=1);

namespace App\Application\Catalog;

final readonly class UpdateServiceInput
{
    public function __construct(
        public ?string $name = null,
        public ?string $price = null,
        public ?int $durationMinutes = null,
        public ?int $bufferMinutes = null,
    ) {
    }

    public function hasChanges(): bool
    {
        return $this->name !== null
            || $this->price !== null
            || $this->durationMinutes !== null
            || $this->bufferMinutes !== null;
    }
}
