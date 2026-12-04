<?php

namespace App\Livewire\Lab;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Throwable;

/**
 * Connection-pool view for the Query Lab. ODBC pooling lives inside the driver, so PHP cannot list the pool;
 * what can be shown is the server side (sessions of the lab logins, idle or running) and an experiment that
 * opens, releases and reopens connections to show whether sessions are reused.
 */
class Pool extends Component
{
    public const CONN = 'adventureworks_full';
    private const ROUNDS = 5;

    public bool $poll = false;
    public ?array $experiment = null;

    private function db(): Connection
    {
        return DB::connection(self::CONN);
    }

    /** @return list<string> logins whose sessions are shown (only the lab's own accounts, never others) */
    private function logins(): array
    {
        return array_values(array_unique(array_filter([
            config('database.connections.adventureworks.username'),
            config('database.connections.adventureworks_ro.username'),
            config('database.connections.adventureworks_full.username'),
        ])));
    }

    /** @return array{allowed: bool, rows: list<array>, error: ?string} */
    private function sessions(): array
    {
        try {
            $db = $this->db();
            $allowed = (bool) $db->selectOne("SELECT HAS_PERMS_BY_NAME(NULL, NULL, 'VIEW SERVER STATE') AS ok")->ok;
            $marks = implode(',', array_fill(0, count($this->logins()), '?'));
            $rows = $db->select(
                "SELECT s.session_id, s.login_name, DB_NAME(s.database_id) AS db, s.status, s.host_name, s.program_name,
                        s.login_time, s.last_request_end_time,
                        DATEDIFF(SECOND, s.last_request_end_time, GETDATE()) AS idle_s,
                        s.cpu_time, s.logical_reads, c.client_net_address, @@SPID AS me
                 FROM sys.dm_exec_sessions s LEFT JOIN sys.dm_exec_connections c ON c.session_id = s.session_id
                 WHERE s.is_user_process = 1 AND s.login_name IN ($marks)
                 ORDER BY CASE s.status WHEN 'running' THEN 0 ELSE 1 END, s.last_request_end_time DESC",
                $this->logins()
            );

            return ['allowed' => $allowed, 'rows' => array_map(fn ($r) => (array) $r, $rows), 'error' => null];
        } catch (Throwable $e) {
            return ['allowed' => false, 'rows' => [], 'error' => $e->getMessage()];
        }
    }

    /** Open 5, release, reopen 5, then 5 with pooling off. Shows session reuse and connect cost. */
    public function runExperiment(): void
    {
        abort_unless(auth()->user()?->can('lab.view'), 403);

        try {
            $a = $this->openRound('a', true);
            $alive = $this->aliveCount($a['spids']);
            $b = $this->openRound('b', true);
            $c = $this->openRound('c', false);
            $aliveC = $this->aliveCount($c['spids']);

            $this->experiment = [
                'at' => now()->format('H:i:s'), 'n' => self::ROUNDS,
                'a' => $a + ['alive_after' => $alive],
                'b' => $b + ['reused' => count(array_intersect($a['spids'], $b['spids']))],
                'c' => $c + ['alive_after' => $aliveC, 'reused' => count(array_intersect($a['spids'], $c['spids']))],
                'visible' => $this->sessions()['allowed'],
            ];
        } catch (Throwable $e) {
            $this->experiment = ['error' => $e->getMessage()];
        }
    }

    /** Opens ROUNDS connections at once (each held until all are open), then releases them. */
    private function openRound(string $tag, bool $pooling): array
    {
        $names = [];
        $spids = [];
        $ms = [];
        for ($i = 1; $i <= self::ROUNDS; $i++) {
            $name = "lab_pool_{$tag}{$i}";
            config(["database.connections.$name" => array_merge(config('database.connections.'.self::CONN), ['pooling' => $pooling])]);
            DB::purge($name);
            $t = microtime(true);
            $spids[] = (int) DB::connection($name)->selectOne('SELECT @@SPID AS s')->s;
            $ms[] = round((microtime(true) - $t) * 1000, 1);
            $names[] = $name;
        }
        foreach ($names as $name) {
            DB::purge($name); // closes the PDO; with pooling the driver keeps the session for reuse
        }
        gc_collect_cycles();

        return ['pooling' => $pooling, 'spids' => $spids, 'ms' => $ms, 'avg_ms' => round(array_sum($ms) / count($ms), 1)];
    }

    private function aliveCount(array $spids): ?int
    {
        try {
            usleep(200_000);
            $marks = implode(',', array_fill(0, count($spids), '?'));

            return (int) $this->db()->selectOne("SELECT COUNT(*) AS n FROM sys.dm_exec_sessions WHERE session_id IN ($marks)", $spids)->n;
        } catch (Throwable) {
            return null;
        }
    }

    public function render()
    {
        abort_unless(auth()->user()?->can('lab.view'), 403);

        $s = $this->sessions();
        $rows = $s['rows'];
        $idle = array_filter($rows, fn ($r) => $r['status'] === 'sleeping');
        $summary = [
            'total' => count($rows),
            'running' => count(array_filter($rows, fn ($r) => $r['status'] === 'running')),
            'idle' => count($idle),
            'oldest_idle' => $idle ? max(array_column($idle, 'idle_s')) : 0,
            'by_login' => array_count_values(array_column($rows, 'login_name')),
        ];

        return view('livewire.lab.pool', [
            'allowed' => $s['allowed'], 'error' => $s['error'], 'rows' => array_slice($rows, 0, 40), 'summary' => $summary,
            'driver' => $this->driverInfo(),
        ]);
    }

    private function driverInfo(): array
    {
        try {
            $pdo = $this->db()->getPdo();

            return [
                'client' => $pdo->getAttribute(\PDO::ATTR_CLIENT_VERSION)['DriverName'] ?? '',
                'odbc' => $pdo->getAttribute(\PDO::ATTR_CLIENT_VERSION)['DriverODBCVer'] ?? '',
                'pooling' => (config('database.connections.'.self::CONN.'.pooling') === false) ? 'off' : 'on (driver default)',
                'retry' => (int) config('sqlsrv-connector.retry.attempts').' attempts, '.(int) config('sqlsrv-connector.retry.base_delay_ms').' ms base back-off',
                'login_timeout' => config('database.connections.'.self::CONN.'.login_timeout').' s',
                'php' => PHP_SAPI,
            ];
        } catch (Throwable) {
            return [];
        }
    }
}
