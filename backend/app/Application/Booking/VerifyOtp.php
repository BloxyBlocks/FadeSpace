<?php

declare(strict_types=1);

namespace App\Application\Booking;

use App\Application\Booking\Ports\CustomerAccessTokenIssuer;
use App\Application\Booking\Ports\CustomerStore;
use App\Application\Booking\Ports\OtpStore;
use App\Domain\Shared\DomainException;
use DateTimeImmutable;

/**
 * Verifica el OTP y emite el token de cliente (RF-10, RN-22…RN-24).
 */
final readonly class VerifyOtp
{
    public function __construct(
        private OtpStore $codes,
        private CustomerStore $customers,
        private CustomerAccessTokenIssuer $tokens,
        private BookingPolicy $policy,
    ) {
    }

    public function verify(VerifyOtpInput $input, DateTimeImmutable $now): VerifiedCustomerSession
    {
        $stored = $this->codes->get($input->phone);

        if ($stored === null || $stored->expiresAt <= $now) {
            throw new DomainException(
                'OTP_EXPIRED',
                'El código venció o no existe. Solicita uno nuevo.',
                422,
            );
        }

        if ($stored->attempts >= $this->policy->otpMaxAttempts) {
            throw new DomainException(
                'OTP_LOCKED',
                'Se agotaron los intentos para este código. Solicita uno nuevo.',
                429,
            );
        }

        $hash = OtpHasher::hash($input->phone, $input->code);

        if (! hash_equals($stored->hash, $hash)) {
            $attempts = $this->codes->incrementAttempts($input->phone);

            throw new DomainException(
                'OTP_INVALID',
                $attempts >= $this->policy->otpMaxAttempts
                    ? 'El código es incorrecto y se agotaron los intentos.'
                    : 'El código es incorrecto.',
                422,
            );
        }

        $this->codes->delete($input->phone);

        $customer = $this->customers->findByPhone($input->phone);

        if ($customer === null) {
            throw new DomainException(
                'CUSTOMER_NOT_FOUND',
                'El cliente no existe para este teléfono.',
                404,
            );
        }

        $expiresAt = $now->modify(sprintf('+%d days', $this->policy->customerTokenDays));
        $token = $this->tokens->issue($customer, $input->deviceName, $expiresAt);

        return new VerifiedCustomerSession($customer, $token, $expiresAt);
    }
}
