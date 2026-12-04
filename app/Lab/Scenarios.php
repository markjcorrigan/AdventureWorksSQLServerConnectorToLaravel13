<?php

namespace App\Lab;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Multi-session demos for the Query Lab: query and lock timeouts, dirty reads and real deadlocks.
 * They use the scratch table lab.DeadlockDemo (2 rows) in the full AdventureWorks database.
 * A second SQL Server session is either another connection in this process or a short-lived
 * `php artisan lab:partner` process (a deadlock needs two sessions running at the same moment).
 */
class Scenarios
{
    public const CONN = 'adventureworks_full';

    /** Connection attempts used by the last scenario that retried (connect timeout demo). */
    public static int $tries = 1;

    public static function run(string $name, Connection $a): array
    {
        self::$tries = 1;
        self::reset($a);

        return self::$name($a);
    }

    private static function reset(Connection $db): void
    {
        if ($db->selectOne("SELECT OBJECT_ID('lab.DeadlockDemo') AS id")->id === null) {
            throw new RuntimeException('Scratch table lab.DeadlockDemo is missing. Create it once with: sqlcmd -S localhost -E -C -b -I -i scripts\lab-scratch.sql');
        }
        $db->statement('DELETE FROM lab.DeadlockDemo');
        $db->statement('INSERT INTO lab.DeadlockDemo (id, v) VALUES (1, 0), (2, 0)');
    }

    /** A second, independent SQL Server session in this process. */
    private static function second(): Connection
    {
        config(['database.connections.lab_b' => config('database.connections.'.self::CONN)]);
        DB::purge('lab_b');

        return DB::connection('lab_b');
    }

    /**
     * Session-level SET options must go through PDO::exec (direct execution). Connection::statement()
     * prepares the text, which runs it in a nested batch where the setting is gone as soon as it returns.
     */
    public static function sessionSet(Connection $db, string $sql): void
    {
        $db->getPdo()->exec($sql);
    }

    private static function spid(Connection $db): int
    {
        return (int) $db->selectOne('SELECT @@SPID AS s')->s;
    }

    /** Query timeout: the client gives up after 1 s on a 3 s statement. */
    private static function query_timeout(Connection $db): array
    {
        $pdo = $db->getPdo();
        $pdo->setAttribute(PDO::SQLSRV_ATTR_QUERY_TIMEOUT, 1);
        try {
            $db->select("WAITFOR DELAY '00:00:03'; SELECT 1 AS x");
        } finally {
            $pdo->setAttribute(PDO::SQLSRV_ATTR_QUERY_TIMEOUT, 0);
        }

        return [['unexpected' => 'the query finished inside the timeout']];
    }

    /** Session A holds a row lock; session B asks for the same row with LOCK_TIMEOUT 500 ms. */
    private static function lock_timeout(Connection $a): array
    {
        $b = self::second();
        $a->beginTransaction();
        try {
            $a->update('UPDATE lab.DeadlockDemo SET v = v + 1 WHERE id = 1');
            self::sessionSet($b, 'SET LOCK_TIMEOUT 500');
            $b->update('UPDATE lab.DeadlockDemo SET v = v + 10 WHERE id = 1');
        } finally {
            $a->rollBack();
            $b->disconnect();
        }

        return [['unexpected' => 'session B was not blocked']];
    }

    /** Same blocking situation, three ways to read the row while it is locked and uncommitted. */
    private static function dirty_read(Connection $a): array
    {
        $b = self::second();
        $rows = [];
        $a->beginTransaction();
        try {
            $a->update('UPDATE lab.DeadlockDemo SET v = 99 WHERE id = 1');
            self::sessionSet($b, 'SET LOCK_TIMEOUT 500');

            $rcsi = (bool) $b->selectOne('SELECT is_read_committed_snapshot_on AS r FROM sys.databases WHERE name = DB_NAME()')->r;
            $rows[] = ['read mode' => 'database setting', 'result' => 'READ_COMMITTED_SNAPSHOT is '.($rcsi ? 'ON: plain reads use row versions and are never blocked by writers' : 'OFF: plain reads wait for writers'), 'ms' => ''];

            foreach (['default read' => 'SELECT v FROM lab.DeadlockDemo WHERE id = 1',
                'READCOMMITTEDLOCK (classic locking read)' => 'SELECT v FROM lab.DeadlockDemo WITH (READCOMMITTEDLOCK) WHERE id = 1',
                'NOLOCK (dirty read)' => 'SELECT v FROM lab.DeadlockDemo WITH (NOLOCK) WHERE id = 1',
                'READCOMMITTEDLOCK + READPAST (skip locked rows)' => 'SELECT v FROM lab.DeadlockDemo WITH (READCOMMITTEDLOCK, READPAST) WHERE id = 1'] as $mode => $sql) {
                $t = microtime(true);
                try {
                    $r = $b->select($sql);
                    $result = $r ? 'returned v = '.$r[0]->v.((int) $r[0]->v === 99 ? ' (UNCOMMITTED value, may never become real)' : ' (last committed value)') : 'returned no row (locked row skipped)';
                } catch (Throwable $e) {
                    $result = 'blocked, gave up after 500 ms (lock timeout)';
                }
                $rows[] = ['read mode' => $mode, 'result' => $result, 'ms' => round((microtime(true) - $t) * 1000)];
            }
        } finally {
            $a->rollBack();
            $b->disconnect();
        }

        return $rows;
    }

    /** One deadlock cycle. Session A is made the victim (LOW priority) so the outcome is repeatable. */
    private static function cycle(Connection $a, array &$log, bool $withPartner = true): void
    {
        $flag = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lab-partner-'.bin2hex(random_bytes(4));
        $php = str_starts_with(strtolower(basename(PHP_BINARY)), 'php') ? PHP_BINARY : 'php';
        self::sessionSet($a, 'SET DEADLOCK_PRIORITY LOW');
        $a->beginTransaction();
        $proc = null;
        try {
            $a->update('UPDATE lab.DeadlockDemo SET v = v + 1 WHERE id = 1');
            $log[] = 'A (session '.self::spid($a).') locked row 1';

            if ($withPartner) {
            $proc = proc_open([$php, base_path('artisan'), 'lab:partner', $flag], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
            if (! is_resource($proc)) {
                throw new RuntimeException('could not start the partner process');
            }
            $until = microtime(true) + 20;
            while (! is_file($flag) && microtime(true) < $until) {
                usleep(50_000);
            }
            usleep(800_000); // partner now holds row 2 and is waiting for row 1
            }
            $a->update('UPDATE lab.DeadlockDemo SET v = v + 1 WHERE id = 2');
            $a->commit();
        } catch (Throwable $e) {
            if ($a->transactionLevel() > 0) {
                try {
                    $a->rollBack();
                } catch (Throwable) {
                    // the server already rolled the victim back
                }
            }
            throw $e;
        } finally {
            if (is_resource($proc)) {
                stream_get_contents($pipes[1]);
                proc_close($proc);
            }
            @unlink($flag);
            try {
                self::sessionSet($a, 'SET DEADLOCK_PRIORITY NORMAL');
            } catch (Throwable) {
            }
        }
    }

    /** Deadlock, reported as the error it is (SQL Server error 1205). */
    private static function deadlock(Connection $a): array
    {
        $log = [];
        self::cycle($a, $log);

        return [['unexpected' => 'no deadlock happened']];
    }

    /** Deadlock, then the whole transaction is run again (what an application should do). */
    private static function deadlock_retry(Connection $a): array
    {
        $rows = [];
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $log = [];
            $t = microtime(true);
            try {
                self::cycle($a, $log, $attempt === 1); // only attempt 1 competes with the helper session
                $rows[] = ['attempt' => $attempt, 'outcome' => 'committed', 'ms' => round((microtime(true) - $t) * 1000)];
                break;
            } catch (Throwable $e) {
                if (! str_contains($e->getMessage(), 'deadlock') && ! str_contains($e->getMessage(), '1205')) {
                    throw $e;
                }
                $rows[] = ['attempt' => $attempt, 'outcome' => 'chosen as deadlock victim (error 1205), transaction rolled back, retrying', 'ms' => round((microtime(true) - $t) * 1000)];
            }
        }
        $final = $a->selectOne('SELECT SUM(v) AS total FROM lab.DeadlockDemo');
        $rows[] = ['attempt' => '', 'outcome' => 'final table state: total v = '.$final->total, 'ms' => ''];

        return $rows;
    }

    /** Connect timeout: a host that never answers, 2 s login timeout, 2 attempts through the retry wrapper. */
    private static function connect_timeout(Connection $a): array
    {
        config(['database.connections.lab_dead' => array_merge(config('database.connections.'.self::CONN), [
            'host' => '10.255.255.1', 'port' => 1433, 'login_timeout' => 2,
        ])]);
        DB::purge('lab_dead');
        $connector = app(\App\Services\AdventureWorksConnector::class)->on('lab_dead');
        $tries = 0;
        try {
            $connector->run(fn ($c) => $c->select('SELECT 1 AS x'), 2, 200, $tries);
        } finally {
            self::$tries = $tries;
        }

        return [['unexpected' => 'connected']];
    }
}
