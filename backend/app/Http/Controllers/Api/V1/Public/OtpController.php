<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Public;

use App\Application\Booking\RequestOtp;
use App\Application\Booking\RequestOtpInput;
use App\Application\Booking\VerifyOtp;
use App\Application\Booking\VerifyOtpInput;
use App\Domain\Shared\Clock;
use App\Domain\Shared\PhoneNumber;
use App\Http\Requests\Api\V1\Public\RequestOtpRequest;
use App\Http\Requests\Api\V1\Public\VerifyOtpRequest;
use App\Http\Resources\CustomerResource;
use Illuminate\Http\JsonResponse;

final readonly class OtpController
{
    public function __construct(
        private RequestOtp $otp,
        private VerifyOtp $verify,
        private Clock $clock,
    ) {
    }

    public function request(RequestOtpRequest $request): JsonResponse
    {
        $result = $this->otp->request(
            new RequestOtpInput(
                name: $request->string('name')->toString(),
                phone: PhoneNumber::fromString($request->string('phone')->toString()),
                consent: $request->boolean('consent'),
                whatsappOptIn: $request->boolean('whatsapp_opt_in'),
            ),
            (string) $request->ip(),
        );

        $payload = [
            'expires_at' => $result->expiresAt->format(DATE_ATOM),
            'customer' => CustomerResource::make($result->customer)->resolve($request),
        ];

        if (config('booking.otp.debug') === true) {
            $payload['debug_code'] = $result->code;
        }

        return response()->json(['data' => $payload], 202);
    }

    public function verify(VerifyOtpRequest $request): JsonResponse
    {
        $session = $this->verify->verify(
            new VerifyOtpInput(
                phone: PhoneNumber::fromString($request->string('phone')->toString()),
                code: $request->string('code')->toString(),
                deviceName: $request->filled('device_name')
                    ? $request->string('device_name')->toString()
                    : 'web',
            ),
            $this->clock->now(),
        );

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $session->token->plainTextToken,
            'expires_at' => $session->expiresAt->format(DATE_ATOM),
            'customer' => CustomerResource::make($session->customer)->resolve($request),
        ], 201);
    }
}
