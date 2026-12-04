<?php

namespace App\Livewire\Lab;

use App\Lab\IndexSuggestion;
use App\Lab\PlanViewer;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Throwable;

/**
 * Missing-index advisor. Part 1 lists what SQL Server's optimizer has asked for since the last restart
 * (sys.dm_db_missing_index_*). Part 2 is a before/after demo on lab.IndexDemo (200,000 rows): measure a
 * query, create the suggested index, measure again, drop it. Suggestions are advice, never applied elsewhere.
 */
class IndexAdvisor extends Component
{
    public const CONN = 'adventureworks_full';
    private const INDEX = 'IX_IndexDemo_customer';
    private const SQL = 'SELECT status, COUNT(*) AS orders, SUM(amount) AS total FROM lab.IndexDemo WHERE customer_id = ? GROUP BY status';
    private const DBS = ['AdventureWorks', 'AdventureWorksLT', 'AdventureWorksLT_Test'];

    public string $database = 'AdventureWorks';
    public array $history = [];
    public ?string $note = null;
    public ?string $error = null;

    private function db(): Connection
    {
        return DB::connection(self::CONN);
    }

    /** Runs a handful of queries that have no supporting index, so the optimizer records suggestions. */
    public function sampleWorkload(): void
    {
        abort_unless(auth()->user()?->can('lab.view'), 403);
        $queries = [
            "SELECT SalesOrderID, TotalDue FROM Sales.SalesOrderHeader WHERE OrderDate >= '2014-06-01' AND OrderDate < '2014-06-08'",
            'SELECT SalesOrderID, CustomerID FROM Sales.SalesOrderHeader WHERE TotalDue > 100000',
            'SELECT SalesOrderDetailID, OrderQty FROM Sales.SalesOrderDetail WHERE UnitPrice = 2024.994',
            "SELECT Name, ProductNumber FROM Production.Product WHERE Color = 'Red' AND ListPrice > 1000",
        ];
        try {
            foreach ($queries as $q) {
                for ($i = 0; $i < 3; $i++) {
                    $this->db()->select($q);
                }
            }
            $this->note = 'Ran 4 unindexed queries 3 times each. New suggestions appear below within a moment.';
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
        }
    }

    private function indexExists(): bool
    {
        return (bool) $this->db()->selectOne('SELECT COUNT(*) AS n FROM sys.indexes WHERE object_id = OBJECT_ID(?) AND name = ?', ['lab.IndexDemo', self::INDEX])->n;
    }

    public function measure(): void
    {
        abort_unless(auth()->user()?->can('lab.view'), 403);
        $this->guard(function () {
            $db = $this->db();
            $with = $this->indexExists();
            $times = [];
            for ($i = 0; $i < 5; $i++) {
                $t = microtime(true);
                $db->select(self::SQL, [4242]);
                $times[] = (microtime(true) - $t) * 1000;
            }
            sort($times);
            $before = $this->reads($db);
            $db->select(self::SQL, [4242]);
            $reads = $this->reads($db) - $before;
            $plan = PlanViewer::actual($db, self::SQL, [4242], false);
            $op = collect($plan['ops'])->first(fn ($o) => str_contains($o['physical'], 'Scan') || str_contains($o['physical'], 'Seek'));

            $this->history[] = [
                'state' => $with ? 'with index' : 'no index', 'median_ms' => round($times[2], 2), 'reads' => $reads,
                'operator' => $op ? $op['physical'] : '?', 'rows_read' => $op['actual_rows'] ?? null, 'cost' => round((float) $plan['cost'], 4),
                'missing' => $plan['missing_indexes'][0] ?? null, 'at' => now()->format('H:i:s'),
            ];
            $this->history = array_slice($this->history, -6);
        });
    }

    public function createIndex(): void
    {
        abort_unless(auth()->user()?->can('lab.view'), 403);
        $this->guard(function () {
            $t = microtime(true);
            $this->db()->statement('CREATE NONCLUSTERED INDEX '.self::INDEX.' ON lab.IndexDemo (customer_id) INCLUDE (status, amount)');
            $this->note = 'Index built in '.round((microtime(true) - $t) * 1000).' ms. Now press Measure again.';
        });
    }

    public function dropIndex(): void
    {
        abort_unless(auth()->user()?->can('lab.view'), 403);
        $this->guard(function () {
            $this->db()->statement('DROP INDEX IF EXISTS '.self::INDEX.' ON lab.IndexDemo');
            $this->note = 'Index dropped.';
        });
    }

    private function guard(callable $work): void
    {
        $this->error = null;
        $this->note = null;
        try {
            $work();
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
        }
    }

    private function reads(Connection $db): int
    {
        return (int) $db->selectOne('SELECT logical_reads AS r FROM sys.dm_exec_sessions WHERE session_id = @@SPID')->r;
    }

    /** @return list<array> */
    private function suggestions(): array
    {
        $dbs = in_array($this->database, self::DBS, true) ? [$this->database] : self::DBS;
        $marks = implode(',', array_fill(0, count($dbs), '?'));
        try {
            $rows = $this->db()->select(
                "SELECT TOP 15 DB_NAME(d.database_id) AS db, d.statement AS tbl, d.equality_columns, d.inequality_columns, d.included_columns,
                        s.user_seeks, s.user_scans, s.avg_total_user_cost, s.avg_user_impact, s.last_user_seek,
                        CAST(s.avg_total_user_cost * s.avg_user_impact * (s.user_seeks + s.user_scans) AS bigint) AS score
                 FROM sys.dm_db_missing_index_details d
                 JOIN sys.dm_db_missing_index_groups g ON g.index_handle = d.index_handle
                 JOIN sys.dm_db_missing_index_group_stats s ON s.group_handle = g.index_group_handle
                 WHERE DB_NAME(d.database_id) IN ($marks)
                 ORDER BY score DESC",
                $dbs
            );
        } catch (Throwable $e) {
            $this->error ??= $e->getMessage();

            return [];
        }

        return array_map(function ($r) {
            $r = (array) $r;
            $r['create'] = IndexSuggestion::createStatement($r['tbl'], IndexSuggestion::columns($r['equality_columns']), IndexSuggestion::columns($r['inequality_columns']), IndexSuggestion::columns($r['included_columns']));
            $r['table'] = implode('.', array_slice(array_map(fn ($p) => trim($p, '[]'), explode('.', $r['tbl'])), -2));

            return $r;
        }, $rows);
    }

    public function render()
    {
        abort_unless(auth()->user()?->can('lab.view'), 403);

        $exists = null;
        try {
            $exists = $this->indexExists();
        } catch (Throwable $e) {
            $this->error ??= $e->getMessage();
        }

        return view('livewire.lab.index-advisor', [
            'suggestions' => $this->suggestions(), 'dbs' => self::DBS, 'indexExists' => $exists, 'demoSql' => self::SQL,
        ]);
    }
}
