<?php

namespace App\Livewire\Lab;

use App\Lab\PlanViewer;
use App\Lab\QueryCatalog;
use App\Lab\Scenarios;
use App\Models\LabRun;
use App\Services\AdventureWorksConnector;
use Livewire\Attributes\On;
use Lab\SqlsrvConnector\ErrorMessages;
use Livewire\Component;
use Throwable;

/** Query Lab: pick a canned query, run it once or 10 times, see timing, reads, rows and the SQL. */
class Playground extends Component
{
    public string $query = 'ping';
    public ?array $result = null;
    public ?array $plan = null;

    public function run(AdventureWorksConnector $connector, int $times = 1): void
    {
        abort_unless(auth()->user()?->can('lab.view'), 403);

        $q = QueryCatalog::all()[$this->query] ?? null;
        if ($q === null) {
            return;
        }
        $this->plan = null;
        $times = ($times > 1 && ! ($q['once'] ?? false)) ? 10 : 1;
        $c = $connector->on($q['conn']);

        $t0 = microtime(true);
        $runs = [];
        $rows = [];
        $error = null;
        $tries = 1;
        for ($i = 0; $i < $times && $error === null; $i++) {
            try {
                $runs[] = $this->once($c, $q, $rows, $tries);
            } catch (Throwable $e) {
                $error = ['friendly' => ErrorMessages::friendly($e), 'raw' => $e->getMessage()];
            }
        }

        $total = array_column($runs, 'total_ms');
        sort($total);
        $n = count($total);
        $last = $runs ? end($runs) : [];

        $this->result = [
            'key' => $this->query, 'label' => $q['label'], 'note' => $q['note'], 'conn' => $q['conn'],
            'sql' => $q['sql'], 'bindings' => $q['bindings'] ?? [], 'write' => $q['write'] ?? false,
            'expect_error' => $q['error'] ?? false, 'error' => $error,
            'times' => $times, 'ok_runs' => $n, 'tries' => $tries,
            'first_ms' => $n ? round($runs[0]['total_ms'], 1) : null,
            'min' => $n ? round($total[0], 1) : null,
            'median' => $n ? round($total[intdiv($n, 2)], 1) : null,
            'p95' => $n ? round($total[min($n - 1, (int) floor($n * 0.95))], 1) : null,
            'max' => $n ? round($total[$n - 1], 1) : null,
            'avg' => $n ? round(array_sum($total) / $n, 1) : null,
            'sql_ms' => $last['sql_ms'] ?? null,
            'statements' => $last['statements'] ?? null,
            'reads' => $last['reads'] ?? null,
            'cpu' => $last['cpu'] ?? null,
            'memory' => $last['memory'] ?? null,
            'row_count' => count($rows),
            'columns' => $rows ? array_keys((array) $rows[0]) : [],
            'rows' => array_map(fn ($r) => (array) $r, array_slice($rows, 0, 25)),
            'runs' => array_map(fn ($r) => ['total' => round($r['total_ms'], 1), 'sql' => min(round($r['sql_ms'], 1), round($r['total_ms'], 1))], $runs),
            'elapsed' => round((microtime(true) - $t0) * 1000),
            'at' => now()->format('H:i:s'),
        ];
        $this->remember($q, $this->result);
        $this->dispatch('query-ran');
    }

    /** Execution plan of the selected query: 'estimated' (not run) or 'actual' (runs it; writes roll back). */
    public function showPlan(AdventureWorksConnector $connector, string $mode = 'estimated'): void
    {
        abort_unless(auth()->user()?->can('lab.view'), 403);

        $q = QueryCatalog::all()[$this->query] ?? null;
        if ($q === null) {
            return;
        }
        $head = ['key' => $this->query, 'label' => $q['label'], 'conn' => $q['conn'], 'at' => now()->format('H:i:s')];
        if (isset($q['scenario'])) {
            $this->plan = $head + ['unsupported' => 'This demo uses several sessions and statements, so there is no single plan to show.'];

            return;
        }
        $db = $connector->on($q['conn'])->connection();
        try {
            $this->plan = $head + ($mode === 'actual'
                ? PlanViewer::actual($db, $q['sql'], $q['bindings'] ?? [], (bool) ($q['write'] ?? false))
                : PlanViewer::estimated($db, $q['sql'], $q['bindings'] ?? []));
        } catch (Throwable $e) {
            $this->plan = $head + ['error' => ['friendly' => ErrorMessages::friendly($e), 'raw' => $e->getMessage()]];
        }
        $this->rememberPlan($q, $this->plan);
        $this->dispatch('query-ran');
    }

    /** Re-run request coming from the history panel. */
    #[On('rerun-query')]
    public function rerun(string $key): void
    {
        if (isset(QueryCatalog::all()[$key])) {
            $this->query = $key;
            $this->run(app(AdventureWorksConnector::class), 1);
        }
    }

    private function remember(array $q, array $r): void
    {
        LabRun::record([
            'query_key' => $r['key'], 'label' => $r['label'], 'connection' => $r['conn'], 'kind' => 'run', 'times' => $r['times'],
            'ok' => $r['error'] === null || $r['expect_error'], 'median_ms' => $r['median'], 'min_ms' => $r['min'], 'p95_ms' => $r['p95'],
            'sql_ms' => $r['sql_ms'], 'row_count' => $r['row_count'], 'reads' => $r['reads'],
            'error' => $r['error'] ? mb_substr($r['error']['friendly'], 0, 500) : null,
        ]);
    }

    private function rememberPlan(array $q, array $p): void
    {
        if (isset($p['unsupported'])) {
            return;
        }
        LabRun::record([
            'query_key' => $p['key'], 'label' => $p['label'], 'connection' => $p['conn'], 'kind' => $p['mode'] ?? 'estimated',
            'ok' => ! isset($p['error']), 'plan_cost' => $p['cost'] ?? null, 'row_count' => $p['result_rows'] ?? null,
            'error' => isset($p['error']) ? mb_substr($p['error']['friendly'], 0, 500) : null,
        ]);
    }

    private function once($c, array $q, array &$rows, int &$tries): array
    {
        $db = $c->connection();
        $statements = 0;
        $sqlMs = 0.0;
        $db->listen(function ($e) use (&$statements, &$sqlMs) {
            $statements++;
            $sqlMs += $e->time;
        });

        $before = $this->sessionStats($db);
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
        $after = $this->sessionStats($db);

        return [
            'total_ms' => $total, 'sql_ms' => round($sqlMs, 1), 'statements' => $statements,
            'reads' => $before && $after ? max(0, $after['reads'] - $before['reads'] - $before['own']) : null,
            'cpu' => $before && $after ? max(0, $after['cpu'] - $before['cpu']) : null,
            'memory' => memory_get_usage() - $mem,
        ];
    }

    /** Cumulative logical reads and CPU of this session; the difference around a query is that query's cost. */
    private function sessionStats($db): ?array
    {
        try {
            $r = $db->selectOne('SELECT logical_reads AS reads, cpu_time AS cpu FROM sys.dm_exec_sessions WHERE session_id = @@SPID');

            return ['reads' => (int) $r->reads, 'cpu' => (int) $r->cpu, 'own' => 0];
        } catch (Throwable) {
            return null;
        }
    }

    public function render()
    {
        abort_unless(auth()->user()?->can('lab.view'), 403);

        return view('livewire.lab.playground', [
            'groups' => QueryCatalog::grouped(),
            'benchmarks' => self::benchmarks(),
        ])->title('Query Lab');
    }

    /** Results recorded during Phase 7 (Apache 64 threads, cached config; requests per second at 1 / 16 / 64 users). */
    public static function benchmarks(): array
    {
        return [
            ['Health check', 138, 1199, 1311], ['Order detail', 119, 1083, 1268], ['People, prefix search', 123, 1089, 1269],
            ['People, contains search (scan)', 68, 584, 562], ['Orders page 1 with COUNT', 48, 404, 423],
            ['Orders page, simple paginate', 54, 457, 461], ['Orders deep page 1500', 42, 348, 364],
            ['Order search', 33, 264, 284], ['Top products report', 19, 140, 154],
            ['Sales by month report', 9.3, 67, 73], ['Same report, cached', 145, 1152, 1470],
            ['Insert write', 116, 1055, 1065], ['Health via retry wrapper', 139, 1166, 1398],
        ];
    }
}
