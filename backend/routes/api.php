<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\BarberController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Staff\AuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('health', HealthController::class)->name('api.v1.health');

    Route::middleware(['tenant', 'tenant.active'])->group(function (): void {
        Route::post('auth/login', [AuthController::class, 'login'])
            ->middleware('throttle:staff-login')
            ->name('api.v1.auth.login');

        Route::middleware(['auth:sanctum', 'staff.token'])->group(function (): void {
            Route::get('auth/me', [AuthController::class, 'me'])->name('api.v1.auth.me');
            Route::post('auth/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
            Route::get('auth/devices', [AuthController::class, 'devices'])->name('api.v1.auth.devices');
            Route::delete('auth/devices/{device}', [AuthController::class, 'destroyDevice'])
                ->whereNumber('device')
                ->name('api.v1.auth.devices.destroy');

            Route::prefix('admin')->name('api.v1.admin.')->group(function (): void {
                Route::get('barbers', [BarberController::class, 'index'])->name('barbers.index');
                Route::post('barbers', [BarberController::class, 'store'])->name('barbers.store');
                Route::get('barbers/{barber}', [BarberController::class, 'show'])
                    ->whereNumber('barber')
                    ->name('barbers.show');
                Route::patch('barbers/{barber}', [BarberController::class, 'update'])
                    ->whereNumber('barber')
                    ->name('barbers.update');
                Route::post('barbers/{barber}/deactivate', [BarberController::class, 'deactivate'])
                    ->whereNumber('barber')
                    ->name('barbers.deactivate');
                Route::post('barbers/{barber}/activate', [BarberController::class, 'activate'])
                    ->whereNumber('barber')
                    ->name('barbers.activate');
            });
        });
    });
});
