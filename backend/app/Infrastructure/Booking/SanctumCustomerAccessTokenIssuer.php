<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking;

use App\Application\Booking\CustomerRecord;
use App\Application\Booking\IssuedCustomerToken;
use App\Application\Booking\Ports\CustomerAccessTokenIssuer;
use App\Infrastructure\Persistence\Eloquent\Models\Customer;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

final readonly class SanctumCustomerAccessTokenIssuer implements CustomerAccessTokenIssuer
{
    public function __construct(private Request $request)
    {
    }

    public function issue(
        CustomerRecord $customer,
        string $deviceName,
        DateTimeImmutable $expiresAt,
    ): IssuedCustomerToken {
        $model = Customer::query()->findOrFail($customer->id);
        $token = $model->createToken($deviceName, ['customer:booking'], $expiresAt);

        return new IssuedCustomerToken(
            id: (int) $token->accessToken->getKey(),
            plainTextToken: $token->plainTextToken,
        );
    }

    public function revokeCurrent(): void
    {
        $customer = $this->request->user();
        $token = $customer instanceof Customer ? $customer->currentAccessToken() : null;

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }
}
