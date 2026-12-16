<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking;

use App\Application\Booking\CustomerDraft;
use App\Application\Booking\CustomerRecord;
use App\Application\Booking\Ports\CustomerStore;
use App\Domain\Shared\PhoneNumber;
use App\Domain\Shared\TenantId;
use App\Infrastructure\Persistence\Eloquent\Models\Customer;
use DateTimeImmutable;
use DateTimeInterface;

final readonly class EloquentCustomerStore implements CustomerStore
{
    public function findByPhone(PhoneNumber $phone): ?CustomerRecord
    {
        $customer = Customer::query()->where('phone', $phone->value())->first();

        return $customer instanceof Customer ? $this->toRecord($customer) : null;
    }

    public function findById(int $id): ?CustomerRecord
    {
        $customer = Customer::query()->find($id);

        return $customer instanceof Customer ? $this->toRecord($customer) : null;
    }

    public function create(CustomerDraft $draft, DateTimeImmutable $now): CustomerRecord
    {
        $customer = new Customer();
        $customer->forceFill([
            'name' => $draft->name,
            'phone' => $draft->phone->value(),
            'visits_count' => 0,
            'whatsapp_opt_in' => $draft->consent && $draft->whatsappOptIn,
            'opt_in_at' => $draft->consent ? $now : null,
        ])->save();

        return $this->toRecord($customer);
    }

    public function updateProfile(int $id, string $name): CustomerRecord
    {
        $customer = $this->requireCustomer($id);
        $customer->forceFill(['name' => $name])->save();

        return $this->toRecord($customer);
    }

    public function updateConsent(
        int $id,
        bool $whatsappOptIn,
        bool $recordConsent,
        DateTimeImmutable $now,
    ): CustomerRecord {
        $customer = $this->requireCustomer($id);
        $changes = [];

        if ($recordConsent) {
            if ($customer->opt_in_at === null) {
                $changes['opt_in_at'] = $now;
            }

            $changes['whatsapp_opt_in'] = $whatsappOptIn;
        }

        if ($changes !== []) {
            $customer->forceFill($changes)->save();
        }

        return $this->toRecord($customer);
    }

    private function requireCustomer(int $id): Customer
    {
        $customer = Customer::query()->find($id);

        if (! $customer instanceof Customer) {
            throw new \RuntimeException('El cliente no existe en esta barbería.');
        }

        return $customer;
    }

    private function toRecord(Customer $customer): CustomerRecord
    {
        return new CustomerRecord(
            id: (int) $customer->id,
            tenantId: TenantId::fromString($customer->tenant_id),
            name: $customer->name,
            phone: $customer->phone,
            visitsCount: (int) $customer->visits_count,
            whatsappOptIn: (bool) $customer->whatsapp_opt_in,
            optInAt: $this->toImmutable($customer->opt_in_at),
            anonymizedAt: $this->toImmutable($customer->anonymized_at),
        );
    }

    private function toImmutable(?DateTimeInterface $value): ?DateTimeImmutable
    {
        return $value === null ? null : DateTimeImmutable::createFromInterface($value);
    }
}
