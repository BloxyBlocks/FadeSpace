<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog;

use App\Application\Catalog\Ports\ScheduleStore;
use App\Application\Catalog\Ports\ServiceStore;
use App\Application\Catalog\Ports\TimeBlockEventPublisher;
use App\Application\Catalog\Ports\TimeBlockStore;
use Illuminate\Support\ServiceProvider;

final class CatalogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ServiceStore::class, EloquentServiceStore::class);
        $this->app->bind(ScheduleStore::class, EloquentScheduleStore::class);
        $this->app->bind(TimeBlockStore::class, EloquentTimeBlockStore::class);
        $this->app->bind(TimeBlockEventPublisher::class, LaravelTimeBlockEventPublisher::class);
    }
}
