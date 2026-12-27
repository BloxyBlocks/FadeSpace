<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dashboard;

use App\Application\Shared\AuditRecorder;
use App\Infrastructure\Persistence\Eloquent\Models\User;
use App\Infrastructure\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Cierre de sesión del dashboard con auditoría (RF-38, T-150).
 */
final readonly class LogoutController
{
    public function __invoke(Request $request, AuditRecorder $audit, TenantContext $context): RedirectResponse
    {
        $user = $request->user();
        $tenantId = $context->id();

        if ($user instanceof User && $tenantId !== null) {
            $audit->record(
                $tenantId,
                'auth.logout',
                actorId: (int) $user->id,
                entityType: 'user',
                entityId: $user->id,
                after: ['channel' => 'dashboard'],
            );
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
