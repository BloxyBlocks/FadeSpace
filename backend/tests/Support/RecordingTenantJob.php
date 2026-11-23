<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Infrastructure\Tenancy\TenantAwareJob;
use App\Infrastructure\Tenancy\TenantContext;

final class RecordingTenantJob extends TenantAwareJob
{
    /** @var list<string> */
    public static array $seen = [];

    protected function handleForTenant(): void
    {
        self::$seen[] = app(TenantContext::class)->requireId()->value();
    }
}
