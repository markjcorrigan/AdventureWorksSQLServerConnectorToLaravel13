<?php

namespace App\Lab;

use Throwable;

/** Runs one catalog query once and measures it: total and SQL time, statements, logical reads, CPU, PHP memory. */
class QueryRunner
{
    public static function once($c, array $q, array &$rows, int &$tries): array
    {
        $db = $c->connection();
        $statements = 0;
        $sqlMs = 0.0;
        $db->listen(function ($e) use (&$statements, &$sqlMs) {
            $statements++;
            $sqlMs += $e->time;
        });

        $before = self::sessionStats($db);
        $mem = memory_get_usage();
        $start = microtime(true);

        $work = function () use ($db, $q, &$rows) {
            if (isset($q['scenario'])) {
                $rows = Scenarios::run($q['scenario'], $db);
            } elseif ($q['write'] ?? false) {
                $db->beginTransaction();
                try {
                    $n = $db->affectingStatement($q['sql'], $q['bindings'] ?? []);
                    $rows = [['rows_inserted_then_rolled_back' => $n]];
                } finally {
                    $db->rollBack();
                }
            } else {
                $rows = $db->select($q['sql'], $q['bindings'] ?? []);
            }
        };
        // Retries only connection-type errors (never SQL errors, never inside a transaction).
        if (isset($q['scenario'])) {
            // Scenarios manage their own sessions and retries; wrapping them would retry the whole demo.
            try {
                $work();
            } finally {
                $tries = Scenarios::$tries;
            }
        } else {
            $c->run($work, null, null, $tries);
        }

        $total = (microtime(true) - $start) * 1000;
        $after = self::sessionStats($db);

        return [
            'total_ms' => $total, 'sql_ms' => round($sqlMs, 1), 'statements' => $statements,
            'reads' => $before && $after ? max(0, $after['reads'] - $before['reads'] - $before['own']) : null,
            'cpu' => $before && $after ? max(0, $after['cpu'] - $before['cpu']) : null,
            'memory' => memory_get_usage() - $mem,
        ];
    }

    /** Cumulative logical reads and CPU of this session; the difference around a query is that query's cost. */
    private static function sessionStats($db): ?array
    {
        try {
            $r = $db->selectOne('SELECT logical_reads AS reads, cpu_time AS cpu FROM sys.dm_exec_sessions WHERE session_id = @@SPID');

            return ['reads' => (int) $r->reads, 'cpu' => (int) $r->cpu, 'own' => 0];
        } catch (Throwable) {
            return null;
        }
    }
}
