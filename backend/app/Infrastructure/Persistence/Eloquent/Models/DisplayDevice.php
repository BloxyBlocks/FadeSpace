<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Pantalla de TV/kiosco registrada para un tenant (RN-29, T-204).
 *
 * Solo se almacena el hash SHA-256 del display token; el valor en claro se
 * entrega una única vez al emitirlo. El token es de solo lectura y revocable.
 *
 * @property int $id
 * @property string $tenant_id
 * @property string $name
 * @property string $token_hash
 * @property \DateTimeInterface|null $last_used_at
 * @property \DateTimeInterface|null $revoked_at
 */
#[Fillable(['name', 'token_hash', 'last_used_at', 'revoked_at'])]
class DisplayDevice extends Model
{
    use BelongsToTenant;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
