<?php

namespace Lab\SqlsrvConnector;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** DB::listen based statement log plus an in-memory copy for tests. */
final class QueryLog
{
    /** @var list<array{connection: string, sql: string, bindings: array, ms: float}> */
    private static array $captured = [];

    public static function register(): void
    {
        DB::listen(function (QueryExecuted $q) {
            $entry = ['connection' => $q->connectionName, 'sql' => $q->sql, 'bindings' => $q->bindings, 'ms' => round($q->time, 2)];
            self::$captured[] = $entry;

            $slow = $q->time >= config('sqlsrv-connector.query_log.slow_ms', 250);
            $channel = config('sqlsrv-connector.query_log.channel');
            $logger = $channel && config("logging.channels.{$channel}") ? Log::channel($channel) : Log::getFacadeRoot();
            $logger->log($slow ? 'warning' : 'debug', ($slow ? 'SLOW ' : '').$q->sql, [
                'connection' => $q->connectionName, 'ms' => $entry['ms'], 'bindings' => $q->bindings,
            ]);
        });
    }

    /** @return list<array{connection: string, sql: string, bindings: array, ms: float}> */
    public static function captured(): array
    {
        return self::$captured;
    }

    public static function flush(): void
    {
        self::$captured = [];
    }
}
