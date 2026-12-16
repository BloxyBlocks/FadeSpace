<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Application\Booking\Ports\OtpChannel;
use App\Application\Booking\Ports\OtpStore;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\RateCounter;

/**
 * Emisión del OTP con verificación de identidad y límites de envío (RF-10).
 */
final readonly class RequestOtp
{
    public function __construct(
        private CustomerResolver $customers,
        private OtpStore $codes,
        private OtpChannel $channel,
        private RateCounter $rateCounter,
        private BookingPolicy $policy,
        private Clock $clock,
    ) {
    }

    public function request(RequestOtpInput $input, string $ipAddress): RequestOtpResult
    {
        $phoneKey = 'otp:phone:'.$input->phone->value();
        $ipKey = 'otp:ip:'.trim($ipAddress === '' ? 'unknown' : $ipAddress);

        if ($this->rateCounter->increment($phoneKey, $this->policy->otpWindowSeconds) > $this->policy->otpPhoneLimit) {
            throw new DomainException(
                'OTP_RATE_LIMITED',
                'Se alcanzó el límite de códigos para este teléfono. Intenta más tarde.',
                429,
            );
        }

        if ($this->rateCounter->increment($ipKey, $this->policy->otpWindowSeconds) > $this->policy->otpIpLimit) {
            throw new DomainException(
                'OTP_RATE_LIMITED',
                'Se alcanzó el límite de códigos para esta conexión. Intenta más tarde.',
                429,
            );
        }

        $customer = $this->customers->resolve(new ResolveCustomerInput(
            name: $input->name,
            phone: $input->phone,
            consent: $input->consent,
            whatsappOptIn: $input->whatsappOptIn,
        ));

        $code = (string) random_int(100000, 999999);
        $now = $this->clock->now();
        $expiresAt = $now->modify(sprintf('+%d seconds', $this->policy->otpTtlSeconds));

        $this->codes->put($input->phone, OtpHasher::hash($input->phone, $code), $this->policy->otpTtlSeconds);

        try {
            $this->channel->send($input->phone, $code);
        } catch (\Throwable $exception) {
            $this->codes->delete($input->phone);

            throw new DomainException(
                'OTP_DELIVERY_FAILED',
                'No pudimos enviar el código. Intenta de nuevo.',
                503,
            );
        }

        return new RequestOtpResult($customer, $expiresAt, $code);
    }
}
