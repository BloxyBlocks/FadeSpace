<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Application\Identity\AuthenticateDashboardStaff;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\PhoneNumber;
use App\Livewire\Concerns\InteractsWithDashboard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Inicio de sesión del administrador en el dashboard (ADR-002, T-150).
 */
#[Layout('components.layouts.guest')]
#[Title('Iniciar sesión')]
final class Login extends Component
{
    use InteractsWithDashboard;

    private const MAX_ATTEMPTS = 5;

    public string $phone = '';

    public string $password = '';

    public bool $remember = false;

    public function mount(): void
    {
        if (Auth::check()) {
            $this->redirect(route('dashboard'));
        }
    }

    public function login(AuthenticateDashboardStaff $authenticate): void
    {
        $this->resetErrorBag();
        $this->validate([
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $key = $this->throttleKey();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $this->addError('phone', 'Demasiados intentos. Espera un minuto antes de reintentar.');

            return;
        }

        try {
            $staff = $authenticate->handle(
                $this->tenantId(),
                PhoneNumber::fromString($this->phone),
                $this->password,
            );
        } catch (DomainException $exception) {
            RateLimiter::hit($key, 60);
            $this->password = '';
            $this->addError('phone', $exception->getMessage());

            return;
        }

        RateLimiter::clear($key);

        Auth::loginUsingId($staff->id, $this->remember);
        session()->regenerate();

        $this->redirect(route('dashboard'));
    }

    public function render(): mixed
    {
        return view('livewire.auth.login', [
            'businessName' => $this->tenant()->businessName,
        ]);
    }

    private function throttleKey(): string
    {
        return sprintf(
            'dashboard-login|%s|%s|%s',
            $this->tenantId()->value(),
            (string) request()->ip(),
            strtolower(trim($this->phone)),
        );
    }
}
