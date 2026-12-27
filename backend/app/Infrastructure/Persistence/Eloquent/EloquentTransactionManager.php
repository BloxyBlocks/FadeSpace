<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use App\Application\Shared\TransactionManager;
use Closure;
use Illuminate\Support\Facades\DB;

final readonly class EloquentTransactionManager implements TransactionManager
{
    public function transactional(Closure $operation): mixed
    {
        return DB::transaction($operation);
    }

    public function afterCommit(Closure $callback): void
    {
        DB::afterCommit($callback);
    }
}
