<?php

declare(strict_types=1);

namespace App\Application\Booking\Ports;

use App\Application\Booking\AppointmentRecord;

/**
 * Publica los eventos de agenda (RF-27, T-203).
 *
 * La capa de aplicación solo conoce este contrato; la implementación se
 * encarga de despachar el evento después del commit.
 */
interface BookingEventPublisher
{
    public function appointmentConfirmed(AppointmentRecord $appointment): void;

    public function appointmentCancelled(AppointmentRecord $appointment): void;

    public function appointmentRescheduled(AppointmentRecord $appointment): void;

    public function appointmentStatusChanged(AppointmentRecord $appointment): void;

    public function appointmentNoShowSuggested(AppointmentRecord $appointment): void;
}
