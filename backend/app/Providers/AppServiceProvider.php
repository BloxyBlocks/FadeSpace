<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Shared\AuditRecorder;
use App\Application\Shared\TransactionManager;
use App\Domain\Shared\Clock;
use App\Infrastructure\Observability\DatabaseAuditRecorder;
use App\Infrastructure\Persistence\Eloquent\EloquentTransactionManager;
use App\Infrastructure\Shared\SystemClock;
use Illuminate\Support\ServiceProvider;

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
        //
    }
}
