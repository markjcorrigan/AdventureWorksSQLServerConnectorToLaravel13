<?php

namespace Tests\Concerns;

use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

trait CapturesQueries
{
    /** Run $work and return the statements it executed: list of [connection, sql, ms]. */
    protected function queriesDuring(Closure $work): array
    {
        $log = [];
        DB::listen(function (QueryExecuted $q) use (&$log) {
            $log[] = ['connection' => $q->connectionName, 'sql' => $q->sql, 'ms' => $q->time];
        });
        $work();

        return $log;
    }
}
