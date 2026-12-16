<?php

declare(strict_types=1);

namespace App\Application\Catalog;

final readonly class CreateServiceInput
{
    public function __construct(
        public string $name,
        public string $price,
        public int $durationMinutes,
        public int $bufferMinutes,
    ) {
    }
}
