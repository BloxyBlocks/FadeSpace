<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking;

use App\Application\Booking\Ports\OtpChannel;
use App\Domain\Shared\PhoneNumber;
use Illuminate\Http\Client\Factory;
use RuntimeException;

/**
 * SMS transaccional con Twilio (ADR-006).
 */
final readonly class SmsOtpChannel implements OtpChannel
{
    public function __construct(
        private Factory $http,
        private string $accountSid,
        private string $authToken,
        private string $from,
    ) {
    }

    public function send(PhoneNumber $phone, string $code): void
    {
        if ($this->accountSid === '' || $this->authToken === '' || $this->from === '') {
            throw new RuntimeException('Twilio no está configurado para enviar OTP.');
        }

        $this->http
            ->asForm()
            ->withBasicAuth($this->accountSid, $this->authToken)
            ->timeout(5)
            ->post(
                sprintf('https://api.twilio.com/2010-04-01/Accounts/%s/Messages.json', $this->accountSid),
                [
                    'From' => $this->from,
                    'To' => $phone->value(),
                    'Body' => sprintf('FadeSpace: tu código es %s. Vence en 5 min.', $code),
                ],
            )
            ->throw();
    }
}
