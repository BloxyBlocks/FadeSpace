<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Application\Booking\AppointmentRecord;
use App\Application\Booking\CancelAppointment;
use App\Application\Booking\CancelAppointmentInput;
use App\Application\Booking\ConfirmAppointment;
use App\Application\Booking\ConfirmAppointmentInput;
use App\Application\Booking\CustomerResolver;
use App\Application\Booking\MarkNoShow;
use App\Application\Booking\MarkNoShowInput;
use App\Application\Booking\Ports\AppointmentStore;
use App\Application\Booking\ResolveCustomerInput;
use App\Application\Booking\SuggestNoShowAppointments;
use App\Domain\Scheduling\AppointmentSource;
use App\Domain\Scheduling\CancelledBy;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\PhoneNumber;
use App\Http\Requests\Api\V1\Admin\ListAppointmentsRequest;
use App\Http\Requests\Api\V1\Admin\StoreAppointmentRequest;
use App\Http\Requests\Api\V1\Public\CancelAppointmentRequest;
use App\Http\Resources\AppointmentResource;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use App\Infrastructure\Tenancy\TenantContext;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

final readonly class AppointmentController
{
    public function __construct(
        private AppointmentStore $appointments,
        private ConfirmAppointment $confirm,
        private CancelAppointment $cancel,
        private MarkNoShow $noShow,
        private CustomerResolver $customers,
        private SuggestNoShowAppointments $suggestions,
        private TenantContext $tenantContext,
    ) {
    }

    public function index(ListAppointmentsRequest $request): AnonymousResourceCollection
    {
        $user = $this->requireUser($request);
        $barberId = $user->isBarber()
            ? (int) $user->id
            : ($request->filled('barber_id') ? $request->integer('barber_id') : null);

        return AppointmentResource::collection(
            $this->appointments->listForDate($barberId, $request->string('date')->toString()),
        );
    }

    public function store(StoreAppointmentRequest $request): JsonResponse
    {
        Gate::authorize('manageSchedules', User::class);

        $user = $this->requireUser($request);

        $customer = $this->customers->resolve(new ResolveCustomerInput(
            name: $request->string('customer_name')->toString(),
            phone: PhoneNumber::fromString($request->string('customer_phone')->toString()),
            consent: true,
            whatsappOptIn: $request->boolean('whatsapp_opt_in'),
        ));

        /** @var list<int> $serviceIds */
        $serviceIds = array_map(
            static fn (mixed $id): int => (int) $id,
            (array) $request->input('service_ids', []),
        );

        $appointment = $this->confirm->confirm(new ConfirmAppointmentInput(
            tenantId: $this->tenantContext->requireId(),
            customerId: $customer->id,
            barberId: $request->integer('barber_id'),
            serviceIds: $serviceIds,
            start: new DateTimeImmutable($request->string('start')->toString()),
            idempotencyKey: (string) $request->attributes->get('idempotency_key', ''),
            source: AppointmentSource::Admin,
            actorId: (int) $user->id,
        ));

        return AppointmentResource::make($appointment)->response()->setStatusCode(201);
    }

    public function cancel(CancelAppointmentRequest $request, int $appointment): AppointmentResource
    {
        $user = $this->requireUser($request);
        $record = $this->requireAppointment($appointment, $user);

        $cancelled = $this->cancel->cancel(new CancelAppointmentInput(
            tenantId: $this->tenantContext->requireId(),
            appointmentId: $record->id,
            cancelledBy: $user->isAdmin() ? CancelledBy::Admin : CancelledBy::Barber,
            reason: $request->filled('reason') ? $request->string('reason')->toString() : null,
            actorId: (int) $user->id,
        ));

        return AppointmentResource::make($cancelled);
    }

    public function markNoShow(Request $request, int $appointment): AppointmentResource
    {
        $user = $this->requireUser($request);
        $record = $this->requireAppointment($appointment, $user);

        return AppointmentResource::make($this->noShow->mark(new MarkNoShowInput(
            tenantId: $this->tenantContext->requireId(),
            appointmentId: $record->id,
            actorId: (int) $user->id,
        )));
    }

    public function suggestions(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('manageSchedules', User::class);

        return AppointmentResource::collection(
            $this->suggestions->list($this->tenantContext->requireId()),
        );
    }

    private function requireAppointment(int $id, User $user): AppointmentRecord
    {
        $record = $this->appointments->findById($id);

        if ($record === null) {
            throw new DomainException('APPOINTMENT_NOT_FOUND', 'La cita no existe.', 404);
        }

        if (! $user->isAdmin() && (int) $user->id !== $record->barberId) {
            throw new DomainException(
                'FORBIDDEN',
                'No tienes permisos para gestionar esta cita.',
                403,
            );
        }

        return $record;
    }

    private function requireUser(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new DomainException('UNAUTHENTICATED', 'La petición requiere autenticación.', 401);
        }

        return $user;
    }
}
