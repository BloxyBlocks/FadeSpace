<?php

declare(strict_types=1);

namespace App\Http\Controllers\Booking;

use App\Application\Booking\GetPublicBookingContext;
use App\Infrastructure\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;

/**
 * Página "Mi cita": el cliente consulta, cancela y reprograma con su token
 * de dispositivo o verificando su teléfono (T-163, RF-13).
 */
final readonly class MyAppointmentController
{
    public function __construct(
        private TenantContext $tenantContext,
        private GetPublicBookingContext $context,
    ) {
    }

    public function __invoke(): View
    {
        return view('booking.appointments', [
            'context' => $this->context->handle($this->tenantContext->requireId())->toArray(),
        ]);
    }
}
