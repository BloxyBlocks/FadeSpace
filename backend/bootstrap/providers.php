<?php

declare(strict_types=1);

use App\Infrastructure\Booking\BookingServiceProvider;
use App\Infrastructure\Catalog\CatalogServiceProvider;
use App\Infrastructure\Identity\IdentityServiceProvider;
use App\Infrastructure\Observability\ObservabilityServiceProvider;
use App\Infrastructure\Persistence\Eloquent\EloquentServiceProvider;
use App\Infrastructure\Realtime\RealtimeServiceProvider;
use App\Infrastructure\Tenancy\TenancyServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    ObservabilityServiceProvider::class,
    EloquentServiceProvider::class,
    TenancyServiceProvider::class,
    IdentityServiceProvider::class,
    CatalogServiceProvider::class,
    BookingServiceProvider::class,
    RealtimeServiceProvider::class,
];
