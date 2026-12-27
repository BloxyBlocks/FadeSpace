<?php

declare(strict_types=1);

namespace App\Http\Controllers\Booking;

use App\Application\Booking\GetPublicBookingContext;
use App\Infrastructure\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;

/**
 * Página pública de reserva del cliente (T-160…T-162, ADR-005).
 */
final readonly class BookingPageController
{
    public function __construct(
        private TenantContext $tenantContext,
        private GetPublicBookingContext $context,
    ) {
    }

    public function __invoke(): View
    {
        return view('booking.show', [
            'context' => $this->context->handle($this->tenantContext->requireId())->toArray(),
        ]);
    }
}
