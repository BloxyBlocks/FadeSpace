<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\AppointmentController as AdminAppointmentController;
use App\Http\Controllers\Api\V1\Admin\BarberController;
use App\Http\Controllers\Api\V1\Admin\ScheduleController;
use App\Http\Controllers\Api\V1\Admin\ServiceController;
use App\Http\Controllers\Api\V1\Admin\SettingsController;
use App\Http\Controllers\Api\V1\Admin\TimeBlockController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Public\AppointmentController;
use App\Http\Controllers\Api\V1\Public\AvailabilityController;
use App\Http\Controllers\Api\V1\Public\CustomerAppointmentController;
use App\Http\Controllers\Api\V1\Public\HoldController;
use App\Http\Controllers\Api\V1\Public\OtpController;
use App\Http\Controllers\Api\V1\Realtime\AvailabilitySnapshotController;
use App\Http\Controllers\Api\V1\Realtime\BarberAgendaSnapshotController;
use App\Http\Controllers\Api\V1\Realtime\QueueSnapshotController;
use App\Http\Controllers\Api\V1\Staff\AuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('health', HealthController::class)->name('api.v1.health');

    Route::middleware(['tenant', 'tenant.active'])->group(function (): void {
        Route::post('auth/login', [AuthController::class, 'login'])
            ->middleware('throttle:staff-login')
            ->name('api.v1.auth.login');

        Route::prefix('public')->name('api.v1.public.')->group(function (): void {
            Route::get('availability', AvailabilityController::class)->name('availability');
            Route::post('holds', [HoldController::class, 'store'])
                ->middleware('throttle:60,1')
                ->name('holds.store');
            Route::delete('holds/{hold}', [HoldController::class, 'destroy'])->name('holds.destroy');

            Route::post('otp/request', [OtpController::class, 'request'])
                ->middleware('throttle:30,1')
                ->name('otp.request');
            Route::post('otp/verify', [OtpController::class, 'verify'])
                ->middleware('throttle:60,1')
                ->name('otp.verify');

            Route::middleware(['auth:sanctum', 'customer.token'])->group(function (): void {
                Route::post('appointments', [AppointmentController::class, 'store'])
                    ->middleware('idempotency')
                    ->name('appointments.store');

                Route::get('customer/appointments', [CustomerAppointmentController::class, 'index'])
                    ->name('customer.appointments.index');
                Route::get('customer/appointments/{appointment}', [CustomerAppointmentController::class, 'show'])
                    ->whereNumber('appointment')
                    ->name('customer.appointments.show');
                Route::post('customer/appointments/{appointment}/cancel', [CustomerAppointmentController::class, 'cancel'])
                    ->whereNumber('appointment')
                    ->name('customer.appointments.cancel');
                Route::post('customer/appointments/{appointment}/reschedule', [CustomerAppointmentController::class, 'reschedule'])
                    ->whereNumber('appointment')
                    ->name('customer.appointments.reschedule');
            });
        });

        Route::prefix('realtime/snapshots')->name('api.v1.realtime.snapshots.')->group(function (): void {
            Route::get('barber/{barber}/agenda', BarberAgendaSnapshotController::class)
                ->middleware(['auth:sanctum', 'staff.token'])
                ->whereNumber('barber')
                ->name('barber-agenda');

            Route::middleware('realtime.principal')->group(function (): void {
                Route::get('queue', QueueSnapshotController::class)->name('queue');
                Route::get('availability', AvailabilitySnapshotController::class)->name('availability');
            });
        });

        Route::middleware(['auth:sanctum', 'staff.token'])->group(function (): void {
            Route::get('auth/me', [AuthController::class, 'me'])->name('api.v1.auth.me');
            Route::post('auth/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
            Route::get('auth/devices', [AuthController::class, 'devices'])->name('api.v1.auth.devices');
            Route::delete('auth/devices/{device}', [AuthController::class, 'destroyDevice'])
                ->whereNumber('device')
                ->name('api.v1.auth.devices.destroy');

            Route::prefix('admin')->name('api.v1.admin.')->group(function (): void {
                Route::get('settings', [SettingsController::class, 'show'])->name('settings.show');
                Route::patch('settings', [SettingsController::class, 'update'])->name('settings.update');

                Route::get('services', [ServiceController::class, 'index'])->name('services.index');
                Route::post('services', [ServiceController::class, 'store'])->name('services.store');
                Route::get('services/{service}', [ServiceController::class, 'show'])
                    ->whereNumber('service')
                    ->name('services.show');
                Route::patch('services/{service}', [ServiceController::class, 'update'])
                    ->whereNumber('service')
                    ->name('services.update');
                Route::post('services/{service}/deactivate', [ServiceController::class, 'deactivate'])
                    ->whereNumber('service')
                    ->name('services.deactivate');
                Route::post('services/{service}/activate', [ServiceController::class, 'activate'])
                    ->whereNumber('service')
                    ->name('services.activate');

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

                Route::get('barbers/{barber}/schedules', [ScheduleController::class, 'index'])
                    ->whereNumber('barber')
                    ->name('barbers.schedules.index');
                Route::put('barbers/{barber}/schedules', [ScheduleController::class, 'replace'])
                    ->whereNumber('barber')
                    ->name('barbers.schedules.replace');
                Route::delete('barbers/{barber}/schedules', [ScheduleController::class, 'clear'])
                    ->whereNumber('barber')
                    ->name('barbers.schedules.clear');

                Route::get('barbers/{barber}/time-blocks', [TimeBlockController::class, 'index'])
                    ->whereNumber('barber')
                    ->name('barbers.time-blocks.index');
                Route::post('barbers/{barber}/time-blocks', [TimeBlockController::class, 'store'])
                    ->whereNumber('barber')
                    ->name('barbers.time-blocks.store');
                Route::delete('barbers/{barber}/time-blocks/{block}', [TimeBlockController::class, 'destroy'])
                    ->whereNumber('barber')
                    ->whereNumber('block')
                    ->name('barbers.time-blocks.destroy');

                Route::get('appointments', [AdminAppointmentController::class, 'index'])
                    ->name('appointments.index');
                Route::post('appointments', [AdminAppointmentController::class, 'store'])
                    ->middleware('idempotency')
                    ->name('appointments.store');
                Route::get('appointments/no-show-suggestions', [AdminAppointmentController::class, 'suggestions'])
                    ->name('appointments.no-show-suggestions');
                Route::post('appointments/{appointment}/cancel', [AdminAppointmentController::class, 'cancel'])
                    ->whereNumber('appointment')
                    ->name('appointments.cancel');
                Route::post('appointments/{appointment}/no-show', [AdminAppointmentController::class, 'markNoShow'])
                    ->whereNumber('appointment')
                    ->name('appointments.no-show');
            });
        });
    });
});
