<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Public;

use App\Application\Booking\CancelAppointment;
use App\Application\Booking\CancelAppointmentInput;
use App\Application\Booking\Ports\AppointmentStore;
use App\Application\Booking\RescheduleAppointment;
use App\Application\Booking\RescheduleAppointmentInput;
use App\Domain\Scheduling\CancelledBy;
use App\Domain\Shared\DomainException;
use App\Http\Requests\Api\V1\Public\CancelAppointmentRequest;
use App\Http\Requests\Api\V1\Public\RescheduleAppointmentRequest;
use App\Http\Resources\AppointmentResource;
use App\Infrastructure\Persistence\Eloquent\Models\Customer;
use App\Infrastructure\Tenancy\TenantContext;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class CustomerAppointmentController
{
    public function __construct(
        private AppointmentStore $appointments,
        private CancelAppointment $cancel,
        private RescheduleAppointment $reschedule,
        private TenantContext $tenantContext,
    ) {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $customer = $this->requireCustomer($request);

        return AppointmentResource::collection(
            $this->appointments->listForCustomer((int) $customer->id),
        );
    }

    public function show(Request $request, int $appointment): AppointmentResource
    {
        $customer = $this->requireCustomer($request);
        $record = $this->appointments->findForCustomer((int) $customer->id, $appointment);

        if ($record === null) {
            throw new DomainException('APPOINTMENT_NOT_FOUND', 'La cita no existe.', 404);
        }

        return AppointmentResource::make($record);
    }

    public function cancel(CancelAppointmentRequest $request, int $appointment): AppointmentResource
    {
        $customer = $this->requireCustomer($request);

        $cancelled = $this->cancel->cancel(new CancelAppointmentInput(
            tenantId: $this->tenantContext->requireId(),
            appointmentId: $appointment,
            cancelledBy: CancelledBy::Customer,
            customerId: (int) $customer->id,
            reason: $request->filled('reason') ? $request->string('reason')->toString() : null,
        ));

        return AppointmentResource::make($cancelled);
    }

    public function reschedule(RescheduleAppointmentRequest $request, int $appointment): AppointmentResource
    {
        $customer = $this->requireCustomer($request);

        $rescheduled = $this->reschedule->reschedule(new RescheduleAppointmentInput(
            tenantId: $this->tenantContext->requireId(),
            appointmentId: $appointment,
            start: new DateTimeImmutable($request->string('start')->toString()),
            customerId: (int) $customer->id,
        ));

        return AppointmentResource::make($rescheduled);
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
