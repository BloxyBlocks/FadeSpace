<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking;

use App\Application\Booking\AppointmentDraft;
use App\Application\Booking\AppointmentRecord;
use App\Application\Booking\AppointmentServiceDraft;
use App\Application\Booking\AppointmentServiceRecord;
use App\Application\Booking\Ports\AppointmentStore;
use App\Domain\Identity\Exceptions\StaffNotFound;
use App\Domain\Scheduling\AppointmentStatus;
use App\Domain\Scheduling\CancelledBy;
use App\Domain\Shared\TenantId;
use App\Domain\Shared\TimeRange;
use App\Infrastructure\Persistence\Eloquent\Models\Appointment;
use App\Infrastructure\Persistence\Eloquent\Models\AppointmentService;
use App\Infrastructure\Persistence\Eloquent\Models\Customer;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;

final readonly class EloquentAppointmentStore implements AppointmentStore
{
    private const DATETIME_FORMAT = 'Y-m-d H:i:s';

    /** @var list<string> */
    private const ACTIVE_STATUSES = ['pending', 'confirmed', 'in_chair'];

    public function findByIdempotencyKey(string $key): ?AppointmentRecord
    {
        $appointment = Appointment::query()
            ->with(['services', 'customer', 'barber'])
            ->where('idempotency_key', $key)
            ->first();

        return $appointment instanceof Appointment ? $this->toRecord($appointment) : null;
    }

    public function bookingReferenceExists(string $reference): bool
    {
        return Appointment::query()->where('booking_reference', $reference)->exists();
    }

    public function findById(int $id): ?AppointmentRecord
    {
        $appointment = Appointment::query()->with(['services', 'customer', 'barber'])->find($id);

        return $appointment instanceof Appointment ? $this->toRecord($appointment) : null;
    }

    public function findForCustomer(int $customerId, int $id): ?AppointmentRecord
    {
        $appointment = Appointment::query()
            ->with(['services', 'customer', 'barber'])
            ->where('customer_id', $customerId)
            ->find($id);

        return $appointment instanceof Appointment ? $this->toRecord($appointment) : null;
    }

    public function listForCustomer(int $customerId): array
    {
        $appointments = Appointment::query()
            ->with(['services', 'customer', 'barber'])
            ->where('customer_id', $customerId)
            ->orderByDesc('scheduled_start')
            ->get();

        return array_values($appointments->map(
            fn (Appointment $appointment): AppointmentRecord => $this->toRecord($appointment),
        )->all());
    }

    public function listActiveForBarbersOnDate(array $barberIds, string $localDate): array
    {
        if ($barberIds === []) {
            return [];
        }

        $appointments = Appointment::query()
            ->whereIn('barber_id', $barberIds)
            ->whereDate('scheduled_date', $localDate)
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->orderBy('scheduled_start')
            ->get();

        return array_values($appointments->map(
            fn (Appointment $appointment): AppointmentRecord => $this->toRecord($appointment, withServices: false),
        )->all());
    }

    public function listForDate(?int $barberId, string $localDate): array
    {
        $appointments = Appointment::query()
            ->with(['services', 'barber', 'customer'])
            ->whereDate('scheduled_date', $localDate)
            ->when($barberId !== null, function (Builder $query) use ($barberId): void {
                $query->where('barber_id', $barberId);
            })
            ->orderBy('scheduled_start')
            ->get();

        return array_values($appointments->map(
            fn (Appointment $appointment): AppointmentRecord => $this->toRecord($appointment),
        )->all());
    }

    public function listConfirmedStartedBefore(DateTimeImmutable $threshold): array
    {
        $appointments = Appointment::query()
            ->with(['services', 'customer', 'barber'])
            ->where('status', AppointmentStatus::Confirmed->value)
            ->where('scheduled_start', '<=', $this->toDatabase($threshold))
            ->orderBy('scheduled_start')
            ->get();

        return array_values($appointments->map(
            fn (Appointment $appointment): AppointmentRecord => $this->toRecord($appointment),
        )->all());
    }

    public function lockBarber(int $barberId): void
    {
        $barber = User::query()->whereKey($barberId)->lockForUpdate()->first();

        if (! $barber instanceof User) {
            throw new StaffNotFound();
        }
    }

    public function overlaps(int $barberId, TimeRange $range, ?int $exceptId = null): bool
    {
        return Appointment::query()
            ->where('barber_id', $barberId)
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->where('scheduled_start', '<', $this->toDatabase($range->end))
            ->where('scheduled_end', '>', $this->toDatabase($range->start))
            ->when($exceptId !== null, function (Builder $query) use ($exceptId): void {
                $query->whereKeyNot($exceptId);
            })
            ->exists();
    }

    public function create(AppointmentDraft $draft): AppointmentRecord
    {
        $appointment = new Appointment();
        $appointment->forceFill([
            'booking_reference' => $draft->bookingReference,
            'barber_id' => $draft->barberId,
            'customer_id' => $draft->customerId,
            'status' => $draft->status->value,
            'scheduled_date' => $draft->scheduledDate,
            'scheduled_start' => $this->toDatabase($draft->start),
            'scheduled_end' => $this->toDatabase($draft->end),
            'buffer_minutes' => $draft->bufferMinutes,
            'is_walk_in' => $draft->isWalkIn,
            'total_price' => $draft->totalPrice,
            'source' => $draft->source->value,
            'idempotency_key' => $draft->idempotencyKey,
        ])->save();

        foreach ($draft->services as $service) {
            $this->createService($appointment, $service);
        }

        return $this->toRecord($appointment->refresh()->load(['services', 'customer', 'barber']));
    }

    public function updateStatus(
        int $id,
        AppointmentStatus $status,
        ?DateTimeImmutable $cancelledAt = null,
        ?CancelledBy $cancelledBy = null,
        ?string $cancelReason = null,
    ): AppointmentRecord {
        $appointment = Appointment::query()->find($id);

        if (! $appointment instanceof Appointment) {
            throw new \RuntimeException('La cita no existe en esta barbería.');
        }

        $appointment->forceFill([
            'status' => $status->value,
            'cancelled_at' => $cancelledAt === null ? null : $this->toDatabase($cancelledAt),
            'cancelled_by' => $cancelledBy?->value,
            'cancel_reason' => $cancelReason,
        ])->save();

        return $this->toRecord($appointment->refresh()->load(['services', 'customer', 'barber']));
    }

    public function reschedule(
        int $id,
        string $scheduledDate,
        DateTimeImmutable $start,
        DateTimeImmutable $end,
    ): AppointmentRecord {
        $appointment = Appointment::query()->find($id);

        if (! $appointment instanceof Appointment) {
            throw new \RuntimeException('La cita no existe en esta barbería.');
        }

        $appointment->forceFill([
            'scheduled_date' => $scheduledDate,
            'scheduled_start' => $this->toDatabase($start),
            'scheduled_end' => $this->toDatabase($end),
        ])->save();

        return $this->toRecord($appointment->refresh()->load(['services', 'customer', 'barber']));
    }

    public function listPendingCreatedBefore(DateTimeImmutable $cutoff): array
    {
        $appointments = Appointment::query()
            ->with(['services', 'customer', 'barber'])
            ->where('status', AppointmentStatus::Pending->value)
            ->where('created_at', '<', $this->toDatabase($cutoff))
            ->orderBy('id')
            ->get();

        return array_values($appointments->map(
            fn (Appointment $appointment): AppointmentRecord => $this->toRecord($appointment),
        )->all());
    }

    private function createService(Appointment $appointment, AppointmentServiceDraft $draft): void
    {
        $service = new AppointmentService();
        $service->forceFill([
            'appointment_id' => (int) $appointment->id,
            'service_id' => $draft->serviceId,
            'service_name' => $draft->serviceName,
            'price' => $draft->price,
            'duration_minutes' => $draft->durationMinutes,
            'buffer_minutes' => $draft->bufferMinutes,
            'position' => $draft->position,
        ])->save();
    }

    private function toRecord(Appointment $appointment, bool $withServices = true): AppointmentRecord
    {
        $services = [];

        if ($withServices && $appointment->relationLoaded('services')) {
            /** @var iterable<AppointmentService> $items */
            $items = $appointment->getRelation('services');

            foreach ($items as $item) {
                $services[] = new AppointmentServiceRecord(
                    id: (int) $item->id,
                    serviceId: (int) $item->service_id,
                    serviceName: $item->service_name,
                    price: (string) $item->price,
                    durationMinutes: (int) $item->duration_minutes,
                    bufferMinutes: (int) $item->buffer_minutes,
                    position: (int) $item->position,
                );
            }
        }

        return new AppointmentRecord(
            id: (int) $appointment->id,
            tenantId: TenantId::fromString($appointment->tenant_id),
            bookingReference: $appointment->booking_reference,
            barberId: (int) $appointment->barber_id,
            customerId: (int) $appointment->customer_id,
            status: $appointment->status,
            scheduledDate: $appointment->scheduled_date->format('Y-m-d'),
            start: $this->toImmutable($appointment->scheduled_start),
            end: $this->toImmutable($appointment->scheduled_end),
            bufferMinutes: (int) $appointment->buffer_minutes,
            totalPrice: (string) $appointment->total_price,
            source: $appointment->source,
            isWalkIn: (bool) $appointment->is_walk_in,
            cancelledAt: $appointment->cancelled_at === null ? null : $this->toImmutable($appointment->cancelled_at),
            cancelledBy: $appointment->cancelled_by,
            cancelReason: $appointment->cancel_reason,
            services: $services,
            customerName: $this->relatedName($appointment, 'customer'),
            customerPhone: $this->relatedPhone($appointment),
            barberName: $this->relatedName($appointment, 'barber'),
            queuePosition: $appointment->queue_position === null ? null : (int) $appointment->queue_position,
        );
    }

    private function relatedName(Appointment $appointment, string $relation): ?string
    {
        if (! $appointment->relationLoaded($relation)) {
            return null;
        }

        $related = $appointment->getRelation($relation);

        if ($related instanceof Customer || $related instanceof User) {
            return $related->name;
        }

        return null;
    }

    private function relatedPhone(Appointment $appointment): ?string
    {
        if (! $appointment->relationLoaded('customer')) {
            return null;
        }

        $customer = $appointment->getRelation('customer');

        return $customer instanceof Customer ? $customer->phone : null;
    }

    private function toImmutable(DateTimeInterface $value): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone('UTC'));
    }

    private function toDatabase(DateTimeImmutable $value): string
    {
        return $value->setTimezone(new DateTimeZone('UTC'))->format(self::DATETIME_FORMAT);
    }
}
