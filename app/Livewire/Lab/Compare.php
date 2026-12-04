<?php

namespace App\Livewire\Lab;

use App\Lab\PlanViewer;
use App\Lab\QueryCatalog;
use App\Lab\QueryRunner;
use App\Models\LabRun;
use App\Services\AdventureWorksConnector;
use Lab\SqlsrvConnector\ErrorMessages;
use Livewire\Component;
use Throwable;

/**
 * Side-by-side comparison of two catalog queries: one warm-up each, then N measured runs taken alternately
 * (A, B, A, B, ...) so machine noise hits both the same way. Compares time, logical reads, CPU, rows and plan.
 */
class Compare extends Component
{
    /** Pairs that teach something: [label, A, B]. */
    public const PRESETS = [
        'offset_keyset' => ['Deep OFFSET page vs keyset page', 'page_deep', 'page_keyset'],
        'prefix_contains' => ['LIKE prefix vs LIKE contains', 'like_prefix', 'like_contains'],
        'page_count' => ['Fetch a page vs COUNT(*) for the pager', 'page_count', 'count_orders'],
        'pk_scan' => ['Primary-key lookup vs ordered list', 'product_pk', 'products20'],
        'small_big' => ['20 rows vs 20,000 rows', 'products20', 'big_result'],
        'report_pair' => ['Two reports: top products vs sales by month', 'top_products', 'sales_month'],
        'insert_one_batch' => ['Insert 1 row vs 1,000 rows (rolled back)', 'write_one', 'write_batch'],
    ];

    public string $a = 'page_deep';
    public string $b = 'page_keyset';
    public int $times = 10;
    public ?array $result = null;

    public function preset(string $key): void
    {
        if (isset(self::PRESETS[$key])) {
            [, $this->a, $this->b] = self::PRESETS[$key];
            $this->result = null;
        }
    }

    /** Queries that can be compared: single statements that are meant to succeed. */
    public static function candidates(): array
    {
        return array_filter(QueryCatalog::all(), fn ($q) => ! isset($q['scenario']) && ! ($q['error'] ?? false));
    }

    public function compare(AdventureWorksConnector $connector): void
    {
        abort_unless(auth()->user()?->can('lab.view'), 403);

        $all = self::candidates();
        $times = in_array($this->times, [5, 10, 20], true) ? $this->times : 10;
        if (! isset($all[$this->a], $all[$this->b])) {
            $this->result = ['error' => 'Pick two queries from the list.'];

            return;
        }
        $sides = ['a' => $this->a, 'b' => $this->b];
        $runs = ['a' => [], 'b' => []];
        $rows = ['a' => [], 'b' => []];
        $error = null;

        try {
            foreach ($sides as $s => $key) {                       // warm-up: plan cache, buffer pool, pooled connection
                $tries = 1;
                QueryRunner::once($connector->on($all[$key]['conn']), $all[$key], $rows[$s], $tries);
            }
            for ($i = 0; $i < $times; $i++) {
                foreach ($sides as $s => $key) {
                    $tries = 1;
                    $runs[$s][] = QueryRunner::once($connector->on($all[$key]['conn']), $all[$key], $rows[$s], $tries);
                }
            }
        } catch (Throwable $e) {
            $error = ErrorMessages::friendly($e);
        }
        if ($error) {
            $this->result = ['error' => $error];

            return;
        }

        $out = ['times' => $times, 'at' => now()->format('H:i:s')];
        foreach ($sides as $s => $key) {
            $out[$s] = $this->summarise($all[$key], $key, $runs[$s], count($rows[$s]), $connector);
            LabRun::record([
                'query_key' => $key, 'label' => $all[$key]['label'].' (compare)', 'connection' => $all[$key]['conn'], 'kind' => 'run', 'times' => $times,
                'median_ms' => $out[$s]['median'], 'min_ms' => $out[$s]['min'], 'p95_ms' => $out[$s]['p95'], 'sql_ms' => $out[$s]['sql_ms'],
                'row_count' => $out[$s]['rows'], 'reads' => $out[$s]['reads'],
            ]);
        }
        $out['verdict'] = $this->verdict($out);
        $this->result = $out;
    }

    private function summarise(array $q, string $key, array $runs, int $rowCount, AdventureWorksConnector $connector): array
    {
        $t = array_column($runs, 'total_ms');
        sort($t);
        $n = count($t);
        $reads = array_filter(array_column($runs, 'reads'), fn ($v) => $v !== null);
        sort($reads);
        $cpu = array_column($runs, 'cpu');
        sort($cpu);

        $plan = null;
        try {
            $p = PlanViewer::estimated($connector->on($q['conn'])->connection(), $q['sql'], $q['bindings'] ?? []);
            $plan = [
                'cost' => $p['cost'],
                'ops' => array_map(fn ($o) => $o['physical'], array_slice($p['ops'], 0, 6)),
                'scan' => (bool) array_filter($p['ops'], fn ($o) => str_contains($o['physical'], 'Scan') && $o['physical'] !== 'Constant Scan'),
            ];
        } catch (Throwable) {
        }

        return [
            'key' => $key, 'label' => $q['label'], 'sql' => $q['sql'], 'conn' => $q['conn'], 'write' => $q['write'] ?? false,
            'median' => round($t[intdiv($n, 2)], 2), 'min' => round($t[0], 2), 'p95' => round($t[min($n - 1, (int) floor($n * 0.95))], 2), 'max' => round($t[$n - 1], 2),
            'reads' => $reads ? $reads[intdiv(count($reads), 2)] : null,
            'cpu' => $cpu ? $cpu[intdiv(count($cpu), 2)] : null,
            'sql_ms' => round(array_sum(array_column($runs, 'sql_ms')) / $n, 2),
            'rows' => $rowCount,
            'runs' => array_map(fn ($r) => round($r['total_ms'], 2), $runs),
            'plan' => $plan,
        ];
    }

    /** One-line reading of the result. Differences under 10% are called equal. */
    private function verdict(array $o): array
    {
        $parts = [];
        foreach (['median' => 'time', 'reads' => 'logical reads', 'cpu' => 'server CPU'] as $k => $name) {
            $x = $o['a'][$k];
            $y = $o['b'][$k];
            if ($x === null || $y === null || max($x, $y) <= 0) {
                continue;
            }
            $hi = max($x, $y);
            $lo = max(min($x, $y), 0.01);
            if ($hi / $lo < 1.1 || ($k === 'cpu' && $hi < 16)) {
                $parts[] = ['metric' => $name, 'winner' => null, 'ratio' => 1.0];
            } else {
                $parts[] = ['metric' => $name, 'winner' => $x < $y ? 'a' : 'b', 'ratio' => round($hi / $lo, 1)];
            }
        }

        return $parts;
    }

    public function render()
    {
        abort_unless(auth()->user()?->can('lab.view'), 403);

        $groups = [];
        foreach (self::candidates() as $key => $q) {
            $groups[$q['group']][$key] = $q['label'];
        }

        return view('livewire.lab.compare', ['groups' => $groups, 'presets' => self::PRESETS]);
    }
}
