<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Application\Catalog\Ports\ServiceStore;
use App\Application\Catalog\ServiceRecord;
use App\Domain\Scheduling\ServiceDuration;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\Money;

/**
 * Valida y resuelve los servicios de una reserva (RF-08, RN-06, RN-08).
 */
final readonly class BookingServiceResolver
{
    public function __construct(private ServiceStore $services)
    {
    }

    /**
     * @param  list<int>  $serviceIds
     */
    public function resolve(array $serviceIds): ResolvedBooking
    {
        $ids = array_values(array_unique($serviceIds));

        if ($ids === []) {
            throw new DomainException(
                'SERVICES_REQUIRED',
                'Selecciona al menos un servicio.',
                422,
            );
        }

        $found = $this->services->findMany($ids);
        $services = [];
        $durations = [];
        $total = Money::zero();

        foreach ($ids as $id) {
            $service = $found[$id] ?? null;

            if (! $service instanceof ServiceRecord || ! $service->isActive) {
                throw new DomainException(
                    'SERVICE_NOT_FOUND',
                    'Uno de los servicios no existe o está inactivo.',
                    404,
                );
            }

            $services[] = $service;
            $durations[] = new ServiceDuration($service->durationMinutes, $service->bufferMinutes);
            $total = $total->add(new Money($service->price));
        }

        return new ResolvedBooking(
            services: $services,
            durations: $durations,
            occupiedMinutes: ServiceDuration::occupiedMinutes($durations),
            bufferMinutes: ServiceDuration::maxBuffer($durations),
            totalPrice: $total->toDecimalString(),
        );
    }
}
