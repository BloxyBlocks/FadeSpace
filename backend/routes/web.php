<?php

declare(strict_types=1);

use App\Http\Controllers\Booking\BookingPageController;
use App\Http\Controllers\Booking\MyAppointmentController;
use App\Http\Controllers\Dashboard\LogoutController;
use App\Livewire\Admin\Agenda;
use App\Livewire\Admin\Audit;
use App\Livewire\Admin\Barbers;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\Schedules;
use App\Livewire\Admin\Services;
use App\Livewire\Admin\Settings;
use App\Livewire\Auth\Login;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Dashboard administrativo (Livewire)
|--------------------------------------------------------------------------
|
| Todo cuelga del tenant resuelto por el Host (C-03). El inicio de sesión es
| una sesión web normal (ADR-002) y el resto exige rol de administrador.
|
*/

Route::middleware(['tenant', 'tenant.active'])->group(function (): void {
    Route::get('/', fn () => redirect()->route('dashboard'));

    // Embudo público de reserva (ADR-005): Blade + Alpine + CSS propio.
    Route::get('/reservar', BookingPageController::class)->name('booking.show');
    Route::get('/mi-cita', MyAppointmentController::class)->name('booking.appointments');

    Route::get('/login', Login::class)->name('login');

    Route::middleware('auth')->group(function (): void {
        Route::post('/logout', LogoutController::class)->name('logout');
    });

    Route::middleware(['auth', 'dashboard.admin'])->group(function (): void {
        Route::get('/dashboard', Dashboard::class)->name('dashboard');
        Route::get('/agenda', Agenda::class)->name('agenda');
        Route::get('/barberos', Barbers::class)->name('barbers');
        Route::get('/servicios', Services::class)->name('services');
        Route::get('/horarios', Schedules::class)->name('schedules');
        Route::get('/configuracion', Settings::class)->name('settings');
        Route::get('/auditoria', Audit::class)->name('audit');
    });
});
