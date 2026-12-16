<?php

declare(strict_types=1);

namespace App\Application\Booking\Ports;

use App\Application\Booking\CustomerDraft;
use App\Application\Booking\CustomerRecord;
use App\Domain\Shared\PhoneNumber;
use DateTimeImmutable;

interface CustomerStore
{
    public function findByPhone(PhoneNumber $phone): ?CustomerRecord;

    public function findById(int $id): ?CustomerRecord;

    public function create(CustomerDraft $draft, DateTimeImmutable $now): CustomerRecord;

    public function updateProfile(int $id, string $name): CustomerRecord;

    public function updateConsent(
        int $id,
        bool $whatsappOptIn,
        bool $recordConsent,
        DateTimeImmutable $now,
    ): CustomerRecord;
}
