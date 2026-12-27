<?php

declare(strict_types=1);

namespace App\Infrastructure\Identity;

use App\Application\Identity\DeviceToken;
use App\Application\Identity\IssuedAccessToken;
use App\Application\Identity\Ports\AccessTokenIssuer;
use App\Application\Identity\StaffRecord;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

final readonly class SanctumAccessTokenIssuer implements AccessTokenIssuer
{
    public function __construct(private Request $request)
    {
    }

    public function issue(StaffRecord $staff, string $deviceName, DateTimeImmutable $expiresAt): IssuedAccessToken
    {
        $user = User::query()->findOrFail($staff->id);
        $token = $user->createToken($deviceName, ['staff'], $expiresAt);

        return new IssuedAccessToken(
            id: (int) $token->accessToken->getKey(),
            plainTextToken: $token->plainTextToken,
            expiresAt: $expiresAt,
        );
    }

    public function currentTokenId(): ?int
    {
        $user = $this->request->user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;

        return $token instanceof PersonalAccessToken ? (int) $token->getKey() : null;
    }

    public function revokeCurrent(): void
    {
        $user = $this->request->user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }

    public function revoke(int $staffId, int $tokenId): bool
    {
        $deleted = PersonalAccessToken::query()
            ->where('tokenable_type', User::class)
            ->where('tokenable_id', $staffId)
            ->whereKey($tokenId)
            ->delete();

        return $deleted > 0;
    }

    public function listDevices(int $staffId): array
    {
        $tokens = PersonalAccessToken::query()
            ->where('tokenable_type', User::class)
            ->where('tokenable_id', $staffId)
            ->orderByDesc('created_at')
            ->get();

        $devices = $tokens->map(fn (PersonalAccessToken $token): DeviceToken => new DeviceToken(
            id: (int) $token->getKey(),
            name: (string) $token->name,
            lastUsedAt: $this->toImmutable($token->last_used_at),
            expiresAt: $this->toImmutable($token->expires_at),
            createdAt: $this->toImmutable($token->created_at),
        ));

        return array_values($devices->all());
    }

    private function toImmutable(?DateTimeInterface $value): ?DateTimeImmutable
    {
        return $value === null ? null : DateTimeImmutable::createFromInterface($value);
    }
}
