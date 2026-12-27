<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Application\Booking\Ports\CustomerStore;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;

/**
 * Alta o actualización del cliente por teléfono (RF-14, RN-25).
 */
final readonly class CustomerResolver
{
    public function __construct(
        private CustomerStore $customers,
        private Clock $clock,
    ) {
    }

    public function resolve(ResolveCustomerInput $input): CustomerRecord
    {
        $existing = $this->customers->findByPhone($input->phone);

        if ($existing !== null) {
            if ($input->name !== '' && $input->name !== $existing->name) {
                $existing = $this->customers->updateProfile($existing->id, $input->name);
            }

            return $this->customers->updateConsent(
                $existing->id,
                $input->whatsappOptIn,
                $input->consent,
                $this->clock->now(),
            );
        }

        if (! $input->consent) {
            throw new DomainException(
                'CONSENT_REQUIRED',
                'Debes aceptar el tratamiento de datos para reservar.',
                422,
            );
        }

        if (trim($input->name) === '') {
            throw new DomainException(
                'CUSTOMER_NAME_REQUIRED',
                'El nombre del cliente es obligatorio.',
                422,
            );
        }

        return $this->customers->create(
            new CustomerDraft(
                name: trim($input->name),
                phone: $input->phone,
                consent: $input->consent,
                whatsappOptIn: $input->whatsappOptIn,
            ),
            $this->clock->now(),
        );
    }
}
