<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking;

use App\Application\Booking\Ports\OtpChannel;
use App\Domain\Shared\PhoneNumber;
use Psr\Log\LoggerInterface;

/**
 * Canal local: escribe el OTP en el log sin exponer el teléfono completo.
 */
final readonly class LogOtpChannel implements OtpChannel
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function send(PhoneNumber $phone, string $code): void
    {
        $this->logger->info('OTP generado', [
            'phone' => $phone->masked(),
            'code' => $code,
            'channel' => 'log',
        ]);
    }
}
