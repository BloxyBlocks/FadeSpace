<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Public;

use App\Application\Booking\ConfirmAppointment;
use App\Application\Booking\ConfirmAppointmentInput;
use App\Domain\Scheduling\AppointmentSource;
use App\Domain\Shared\DomainException;
use App\Http\Requests\Api\V1\Public\ConfirmAppointmentRequest;
use App\Http\Resources\AppointmentResource;
use App\Infrastructure\Persistence\Eloquent\Models\Customer;
use App\Infrastructure\Tenancy\TenantContext;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class AppointmentController
{
    public function __construct(
        private ConfirmAppointment $confirm,
        private TenantContext $tenantContext,
    ) {
    }

    public function store(ConfirmAppointmentRequest $request): JsonResponse
    {
        $customer = $this->requireCustomer($request);

        /** @var list<int> $serviceIds */
        $serviceIds = array_map(
            static fn (mixed $id): int => (int) $id,
            (array) $request->input('service_ids', []),
        );

        $appointment = $this->confirm->confirm(new ConfirmAppointmentInput(
            tenantId: $this->tenantContext->requireId(),
            customerId: (int) $customer->id,
            barberId: $request->integer('barber_id'),
            serviceIds: $serviceIds,
            start: new DateTimeImmutable($request->string('start')->toString()),
            idempotencyKey: (string) $request->attributes->get('idempotency_key', ''),
            holdId: $request->filled('hold_id') ? $request->string('hold_id')->toString() : null,
            source: AppointmentSource::Web,
        ));

        return AppointmentResource::make($appointment)->response()->setStatusCode(201);
    }

    private function requireCustomer(Request $request): Customer
    {
        $customer = $request->user();

        if (! $customer instanceof Customer) {
            throw new DomainException('UNAUTHENTICATED', 'La petición requiere autenticación.', 401);
        }

        return $customer;
    }
}
