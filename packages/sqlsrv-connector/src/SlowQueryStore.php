<?php

namespace Lab\SqlsrvConnector;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/**
 * Persistent slow-statement log: one JSON object per line in a single file, newest last.
 * Survives requests and restarts (unlike QueryLog's in-memory copy), so a UI can show it.
 * Bindings are stored in clear text: keep it to lab and test data.
 */
final class SlowQueryStore
{
    public static function register(): void
    {
        DB::listen(function (QueryExecuted $q) {
            if ($q->time >= (float) config('sqlsrv-connector.slow_log.threshold_ms', 100)) {
                self::record($q->connectionName, $q->sql, $q->bindings, $q->time, self::origin());
            }
        });
    }

    public static function file(): string
    {
        return (string) config('sqlsrv-connector.slow_log.file');
    }

    public static function record(string $connection, string $sql, array $bindings, float $ms, string $where = ''): void
    {
        $file = self::file();
        if ($file === '') {
            return;
        }
        $line = json_encode([
            'at' => date('Y-m-d H:i:s'),
            'connection' => $connection,
            'ms' => round($ms, 1),
            'sql' => mb_substr($sql, 0, 2000),
            'bindings' => mb_substr((string) json_encode($bindings, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 0, 500),
            'where' => $where,
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($line === false) {
            return;
        }
        @mkdir(dirname($file), 0777, true);
        file_put_contents($file, $line."\n", FILE_APPEND | LOCK_EX);
        self::trim($file);
    }

    /** Newest first. @return list<array{at: string, connection: string, ms: float, sql: string, bindings: string, where: string}> */
    public static function recent(int $limit = 50, float $minMs = 0): array
    {
        $file = self::file();
        if ($file === '' || ! is_file($file)) {
            return [];
        }
        $out = [];
        foreach (array_reverse(file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) as $line) {
            $row = json_decode($line, true);
            if (is_array($row) && ($row['ms'] ?? 0) >= $minMs) {
                $out[] = $row;
                if (count($out) >= $limit) {
                    break;
                }
            }
        }

        return $out;
    }

    public static function clear(): void
    {
        $file = self::file();
        if ($file !== '' && is_file($file)) {
            file_put_contents($file, '', LOCK_EX);
        }
    }

    /** Keep the file bounded: when it passes max_kb, drop the older half of the lines. */
    private static function trim(string $file): void
    {
        $max = (int) config('sqlsrv-connector.slow_log.max_kb', 1024) * 1024;
        if (@filesize($file) <= $max) {
            return;
        }
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        file_put_contents($file, implode("\n", array_slice($lines, intdiv(count($lines), 2)))."\n", LOCK_EX);
    }

    private static function origin(): string
    {
        return app()->runningInConsole() ? 'console' : '/'.ltrim(request()->path(), '/');
    }
}
