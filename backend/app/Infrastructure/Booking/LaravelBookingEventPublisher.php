<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking;

use App\Application\Booking\AppointmentRecord;
use App\Application\Booking\Events\AppointmentCancelled;
use App\Application\Booking\Events\AppointmentConfirmed;
use App\Application\Booking\Events\AppointmentNoShowSuggested;
use App\Application\Booking\Events\AppointmentRescheduled;
use App\Application\Booking\Events\AppointmentStatusChanged;
use App\Application\Booking\Ports\BookingEventPublisher;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * Despacha los eventos de agenda a Laravel (RF-27).
 *
 * Los casos de uso invocan el publicador dentro de
 * `TransactionManager::afterCommit`, de modo que ningún consumidor observa una
 * cita que luego se revierte.
 */
final readonly class LaravelBookingEventPublisher implements BookingEventPublisher
{
    public function __construct(private Dispatcher $events)
    {
    }

    public function appointmentConfirmed(AppointmentRecord $appointment): void
    {
        $this->events->dispatch(new AppointmentConfirmed($appointment));
    }

    public function appointmentCancelled(AppointmentRecord $appointment): void
    {
        $this->events->dispatch(new AppointmentCancelled($appointment));
    }

    public function appointmentRescheduled(AppointmentRecord $appointment): void
    {
        $this->events->dispatch(new AppointmentRescheduled($appointment));
    }

    public function appointmentStatusChanged(AppointmentRecord $appointment): void
    {
        $this->events->dispatch(new AppointmentStatusChanged($appointment));
    }

    public function appointmentNoShowSuggested(AppointmentRecord $appointment): void
    {
        $this->events->dispatch(new AppointmentNoShowSuggested($appointment));
    }
}
