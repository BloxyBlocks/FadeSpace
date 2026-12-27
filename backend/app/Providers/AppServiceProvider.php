<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Shared\AuditRecorder;
use App\Application\Shared\TransactionManager;
use App\Domain\Shared\Clock;
use App\Http\Middleware\EnsureDashboardAdmin;
use App\Http\Middleware\EnsureTenantActive;
use App\Infrastructure\Observability\DatabaseAuditRecorder;
use App\Infrastructure\Persistence\Eloquent\EloquentTransactionManager;
use App\Infrastructure\Shared\SystemClock;
use App\Infrastructure\Tenancy\ResolveTenant;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(Clock::class, SystemClock::class);
        $this->app->bind(TransactionManager::class, EloquentTransactionManager::class);
        $this->app->bind(AuditRecorder::class, DatabaseAuditRecorder::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // El endpoint de actualización de Livewire vive fuera de routes/web.php.
        // Sin resolver el tenant aquí, el scope global falla cerrado en cada
        // interacción del dashboard (C-03).
        Livewire::setUpdateRoute(function (array $handle, string $path): RoutingRoute {
            return Route::post($path, $handle)
                ->middleware(['web', 'tenant', 'tenant.active'])
                ->name('dashboard.livewire.update');
        });

        Livewire::addPersistentMiddleware([
            ResolveTenant::class,
            EnsureTenantActive::class,
            Authenticate::class,
            EnsureDashboardAdmin::class,
        ]);
    }
}
