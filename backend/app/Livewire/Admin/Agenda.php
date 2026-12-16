<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Application\Booking\CancelAppointment;
use App\Application\Booking\CancelAppointmentInput;
use App\Application\Booking\ConfirmAppointment;
use App\Application\Booking\ConfirmAppointmentInput;
use App\Application\Booking\CustomerResolver;
use App\Application\Booking\Ports\AppointmentStore;
use App\Application\Booking\RescheduleAppointment;
use App\Application\Booking\RescheduleAppointmentInput;
use App\Application\Booking\ResolveCustomerInput;
use App\Application\Catalog\ManageService;
use App\Application\Dashboard\DailyAgenda;
use App\Application\Dashboard\GetDailyAgenda;
use App\Application\Identity\ManageBarber;
use App\Domain\Scheduling\AppointmentSource;
use App\Domain\Scheduling\CancelledBy;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\PhoneNumber;
use App\Livewire\Concerns\InteractsWithDashboard;
use DateTimeImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Agenda por silla con alta, movimiento y cancelación de citas (RF-17, T-152).
 *
 * Reutiliza el mismo motor transaccional de la reserva pública
 * (`ConfirmAppointment`), de modo que la agenda del panel no puede provocar
 * overbooking (C-05).
 */
#[Layout('components.layouts.app')]
#[Title('Agenda')]
final class Agenda extends Component
{
    use InteractsWithDashboard;

    public string $date = '';

    public bool $showForm = false;

    public string $customerName = '';

    public string $customerPhone = '';

    public int|string|null $barberId = null;

    /** @var list<int|string> */
    public array $serviceIds = [];

    public string $start = '';

    public ?int $movingId = null;

    public string $moveStart = '';

    public string $errorMessage = '';

    public string $statusMessage = '';

    public function mount(): void
    {
        $this->date = $this->localToday();
    }

    public function previousDay(): void
    {
        $this->date = $this->shift(-1);
    }

    public function nextDay(): void
    {
        $this->date = $this->shift(1);
    }

    public function today(): void
    {
        $this->date = $this->localToday();
    }

    public function openCreate(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function closeCreate(): void
    {
        $this->showForm = false;
    }

    public function create(ConfirmAppointment $confirm, CustomerResolver $customers): void
    {
        $this->resetFeedback();
        $this->validate([
            'customerName' => ['required', 'string', 'max:100'],
            'customerPhone' => ['required', 'string', 'max:20'],
            'barberId' => ['required'],
            'serviceIds' => ['required', 'array', 'min:1'],
            'start' => ['required', 'date'],
        ]);

        try {
            $customer = $customers->resolve(new ResolveCustomerInput(
                name: trim($this->customerName),
                phone: PhoneNumber::fromString($this->customerPhone),
                consent: true,
            ));

            $appointment = $confirm->confirm(new ConfirmAppointmentInput(
                tenantId: $this->tenantId(),
                customerId: $customer->id,
                barberId: (int) $this->barberId,
                serviceIds: array_map(static fn (mixed $id): int => (int) $id, $this->serviceIds),
                start: new DateTimeImmutable($this->start, $this->timezone()),
                idempotencyKey: (string) Str::uuid(),
                source: AppointmentSource::Admin,
                actorId: $this->actorId(),
            ));
        } catch (DomainException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $this->showForm = false;
        $this->resetForm();
        $this->statusMessage = sprintf(
            'Cita %s creada para %s.',
            $appointment->bookingReference,
            $appointment->customerName ?? 'el cliente',
        );
    }

    public function startMove(int $appointmentId, AppointmentStore $appointments): void
    {
        $this->resetFeedback();
        $appointment = $appointments->findById($appointmentId);

        if ($appointment === null) {
            $this->errorMessage = 'La cita no existe en esta barbería.';

            return;
        }

        $this->movingId = $appointment->id;
        $this->moveStart = $this->localTime($appointment->start)->format('Y-m-d\TH:i');
    }

    public function move(
        RescheduleAppointment $reschedule,
        AppointmentStore $appointments,
    ): void {
        $this->resetFeedback();
        $this->validate([
            'movingId' => ['required', 'integer'],
            'moveStart' => ['required', 'date'],
        ]);

        $appointment = $appointments->findById((int) $this->movingId);

        if ($appointment === null) {
            $this->errorMessage = 'La cita no existe en esta barbería.';

            return;
        }

        try {
            $reschedule->reschedule(new RescheduleAppointmentInput(
                tenantId: $this->tenantId(),
                appointmentId: $appointment->id,
                start: new DateTimeImmutable($this->moveStart, $this->timezone()),
                actorId: $this->actorId(),
            ));
        } catch (DomainException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $this->movingId = null;
        $this->moveStart = '';
        $this->statusMessage = 'Cita reprogramada.';
    }

    public function cancel(int $appointmentId, CancelAppointment $cancel, AppointmentStore $appointments): void
    {
        $this->resetFeedback();
        $appointment = $appointments->findById($appointmentId);

        if ($appointment === null) {
            $this->errorMessage = 'La cita no existe en esta barbería.';

            return;
        }

        try {
            $cancel->cancel(new CancelAppointmentInput(
                tenantId: $this->tenantId(),
                appointmentId: $appointment->id,
                cancelledBy: CancelledBy::Admin,
                reason: 'Cancelada desde el panel administrativo',
                actorId: $this->actorId(),
            ));
        } catch (DomainException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $this->statusMessage = 'Cita cancelada.';
    }

    public function cancelMove(): void
    {
        $this->movingId = null;
        $this->moveStart = '';
    }

    public function render(
        GetDailyAgenda $agenda,
        ManageService $services,
        ManageBarber $barbers,
        AppointmentStore $appointments,
    ): View {
        /** @var DailyAgenda $daily */
        $daily = $agenda->handle($this->tenantId(), $this->date);
        $moveTarget = $this->movingId === null ? null : $appointments->findById($this->movingId);

        return view('livewire.admin.agenda', [
            'agenda' => $daily,
            'services' => $services->list($this->tenantId()),
            'barbers' => $barbers->list($this->tenantId()),
            'moveTarget' => $moveTarget,
        ]);
    }

    private function resetForm(): void
    {
        $this->customerName = '';
        $this->customerPhone = '';
        $this->barberId = null;
        $this->serviceIds = [];
        $this->start = $this->date.'T09:00';
        $this->resetValidation();
    }

    private function resetFeedback(): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return $id === null ? null : (int) $id;
    }

    private function shift(int $days): string
    {
        return (new DateTimeImmutable($this->date === '' ? $this->localToday() : $this->date, $this->timezone()))
            ->modify(sprintf('%+d days', $days))
            ->format('Y-m-d');
    }
}
