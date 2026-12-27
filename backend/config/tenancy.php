<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Resolución de tenant
    |--------------------------------------------------------------------------
    |
    | TTL de la resolución dominio -> tenant en caché (plan §6). Se invalida al
    | crear un tenant y al cambiar su dominio.
    |
    */
    'domain_cache_ttl' => (int) env('TENANCY_DOMAIN_CACHE_TTL', 600),
    'catalog_cache_ttl' => (int) env('TENANCY_CATALOG_CACHE_TTL', 3600),
];
