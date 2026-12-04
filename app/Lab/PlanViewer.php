<?php

namespace App\Lab;

use Illuminate\Database\Connection;
use PDO;
use RuntimeException;
use SimpleXMLElement;

/**
 * Execution plans for the Query Lab. "Estimated" compiles the statement without running it
 * (SET SHOWPLAN_XML); "actual" runs it and adds real row counts (SET STATISTICS XML).
 * Both need the SHOWPLAN permission (see scripts/lab-scratch.sql).
 */
class PlanViewer
{
    private const NS = 'http://schemas.microsoft.com/sqlserver/2004/07/showplan';

    /**
     * Estimated plan through the native sqlsrv extension: with SHOWPLAN on, pdo_sqlsrv returns no result set
     * at all, and parameterised statements return nothing in either driver, so the bindings are written into the
     * text as literals. Only for fixed catalog queries; never pass user-typed SQL here.
     */
    public static function estimated(Connection $db, string $sql, array $bindings): array
    {
        $cfg = $db->getConfig();
        $c = sqlsrv_connect(($cfg['host'] ?? '127.0.0.1').','.($cfg['port'] ?? 1433), [
            'Database' => $cfg['database'], 'UID' => $cfg['username'], 'PWD' => $cfg['password'],
            'TrustServerCertificate' => (bool) ($cfg['trust_server_certificate'] ?? true), 'Encrypt' => false, 'LoginTimeout' => 5,
        ]);
        if ($c === false) {
            throw new RuntimeException(self::nativeError());
        }
        try {
            if (sqlsrv_query($c, 'SET SHOWPLAN_XML ON') === false) {
                throw new RuntimeException(self::nativeError());
            }
            $st = sqlsrv_query($c, self::inlineBindings($sql, $bindings));
            if ($st === false) {
                throw new RuntimeException(self::nativeError());
            }
            $xml = '';
            do {
                while ($row = sqlsrv_fetch_array($st, SQLSRV_FETCH_NUMERIC)) {
                    if (is_string($row[0] ?? null) && str_starts_with(ltrim($row[0]), '<ShowPlanXML')) {
                        $xml = $row[0];
                        break 2;
                    }
                }
            } while (sqlsrv_next_result($st));
            sqlsrv_query($c, 'SET SHOWPLAN_XML OFF');
        } finally {
            sqlsrv_close($c);
        }

        return self::parse($xml) + ['mode' => 'estimated', 'ran' => false, 'literals' => (bool) $bindings];
    }

    private static function inlineBindings(string $sql, array $bindings): string
    {
        $values = array_values($bindings);
        $i = 0;

        return preg_replace_callback('/\?/', function () use (&$i, $values) {
            $v = $values[$i++] ?? null;

            return match (true) {
                $v === null => 'NULL',
                is_bool($v) => $v ? '1' : '0',
                is_int($v), is_float($v) => (string) $v,
                default => "N'".str_replace("'", "''", (string) $v)."'",
            };
        }, $sql);
    }

    private static function nativeError(): string
    {
        $e = sqlsrv_errors();

        return $e ? (string) ($e[0]['message'] ?? 'sqlsrv error') : 'sqlsrv error';
    }

    /** Runs the statement (a write is always rolled back) and returns the plan with actual row counts. */
    public static function actual(Connection $db, string $sql, array $bindings, bool $write): array
    {
        $pdo = $db->getPdo();
        $xml = null;
        $rowCount = 0;
        if ($write) {
            $db->beginTransaction();
        }
        $pdo->exec('SET STATISTICS XML ON');
        try {
            $st = $pdo->prepare($sql);
            $st->execute($bindings);
            do {
                $set = $st->columnCount() > 0 ? $st->fetchAll(PDO::FETCH_NUM) : [];
                if ($set && is_string($set[0][0] ?? null) && str_starts_with(ltrim($set[0][0]), '<ShowPlanXML')) {
                    $xml = $set[0][0];
                } else {
                    $rowCount += count($set);
                }
            } while ($st->nextRowset());
        } finally {
            $pdo->exec('SET STATISTICS XML OFF');
            if ($write && $db->transactionLevel() > 0) {
                $db->rollBack();
            }
        }
        if ($xml === null) {
            throw new RuntimeException('SQL Server returned no plan for this statement.');
        }

        return self::parse($xml) + ['mode' => 'actual', 'ran' => true, 'result_rows' => $rowCount];
    }

    /** @return array{xml: string, cost: float|null, ops: list<array>, warnings: list<string>, hints: list<string>, has_actual: bool} */
    public static function parse(string $xml): array
    {
        if (! str_contains($xml, '<ShowPlanXML')) {
            throw new RuntimeException('SQL Server returned no plan for this statement.');
        }
        $doc = new SimpleXMLElement($xml);
        $doc->registerXPathNamespace('p', self::NS);

        $ops = [];
        $first = $doc->xpath('//p:StmtSimple/p:QueryPlan/p:RelOp');
        $cost = null;
        if ($first) {
            self::walk($first[0], 0, $ops);
            $c = $doc->xpath('//p:StmtSimple/@StatementSubTreeCost');
            $cost = $c ? (float) $c[0] : (float) $first[0]['EstimatedTotalSubtreeCost'];
        }
        $hasActual = (bool) array_filter($ops, fn ($o) => $o['actual_rows'] !== null);
        foreach ($ops as &$o) {
            $o['pct'] = $cost > 0 ? round(min(100, $o['own'] / $cost * 100), 1) : 0;
        }
        unset($o);

        $warnings = [];
        $missing = [];
        foreach ($doc->xpath('//p:MissingIndexGroup') ?: [] as $group) {
            $group->registerXPathNamespace('p', self::NS);
            $m = $group->xpath('p:MissingIndex')[0] ?? null;
            if ($m === null) {
                continue;
            }
            $m->registerXPathNamespace('p', self::NS);
            $cols = ['EQUALITY' => [], 'INEQUALITY' => [], 'INCLUDE' => []];
            foreach ($m->xpath('p:ColumnGroup') as $g) {
                $g->registerXPathNamespace('p', self::NS);
                $cols[(string) $g['Usage']] = array_map(fn ($c) => trim((string) $c['Name'], '[]'), $g->xpath('p:Column'));
            }
            $table = trim((string) $m['Schema'], '[]').'.'.trim((string) $m['Table'], '[]');
            $missing[] = [
                'table' => $table, 'impact' => round((float) $group['Impact'], 1),
                'create' => IndexSuggestion::createStatement($table, $cols['EQUALITY'], $cols['INEQUALITY'], $cols['INCLUDE']),
            ];
            $warnings[] = 'Missing index suggested on '.$table.' (estimated '.round((float) $group['Impact']).'% faster)';
        }
        foreach ($doc->xpath('//p:Warnings/p:PlanAffectingConvert') ?: [] as $w) {
            $warnings[] = 'Implicit conversion affects the plan: '.$w['Expression'];
        }
        foreach ($doc->xpath('//p:Warnings/p:SpillToTempDb') ?: [] as $w) {
            $warnings[] = 'Spill to tempdb (memory grant too small)';
        }
        foreach ($doc->xpath('//p:Warnings/p:ColumnsWithNoStatistics') ?: [] as $w) {
            $warnings[] = 'Columns with no statistics';
        }
        foreach ($doc->xpath('//p:Warnings[@NoJoinPredicate="true"]') ?: [] as $w) {
            $warnings[] = 'A join has no join predicate (cartesian product)';
        }

        return ['xml' => $xml, 'cost' => $cost, 'ops' => $ops, 'warnings' => array_values(array_unique($warnings)), 'hints' => self::hints($ops), 'has_actual' => $hasActual, 'missing_indexes' => $missing];
    }

    private static function walk(SimpleXMLElement $rel, int $depth, array &$ops): float
    {
        $rel->registerXPathNamespace('p', self::NS);
        $idx = count($ops);
        $subtree = (float) $rel['EstimatedTotalSubtreeCost'];

        $obj = $rel->xpath('./*/p:Object[1]');
        $object = '';
        if ($obj) {
            $object = trim(($obj[0]['Schema'] ?? '').'.'.($obj[0]['Table'] ?? ''), '[]. ');
            $object = str_replace(['[', ']'], '', $object);
            if (isset($obj[0]['Index'])) {
                $object .= ' ('.str_replace(['[', ']'], '', (string) $obj[0]['Index']).')';
            }
        }
        $actual = null;
        $counters = $rel->xpath('./p:RunTimeInformation/p:RunTimeCountersPerThread/@ActualRows');
        if ($counters) {
            $actual = (int) array_sum(array_map('intval', $counters));
        }

        $ops[$idx] = [
            'depth' => $depth,
            'physical' => (string) $rel['PhysicalOp'],
            'logical' => (string) $rel['LogicalOp'],
            'object' => $object,
            'est_rows' => (float) $rel['EstimateRows'],
            'actual_rows' => $actual,
            'subtree' => $subtree,
            'own' => 0.0,
        ];
        $childCost = 0.0;
        foreach ($rel->xpath('./*/p:RelOp') ?: [] as $child) {
            $childCost += self::walk($child, $depth + 1, $ops);
        }
        $ops[$idx]['own'] = max(0.0, $subtree - $childCost);

        return $subtree;
    }

    /** Plain-language readings of the plan. */
    private static function hints(array $ops): array
    {
        $hints = [];
        foreach ($ops as $o) {
            $rows = $o['actual_rows'] ?? $o['est_rows'];
            $where = $o['object'] !== '' ? ' on '.$o['object'] : '';
            if (str_contains($o['physical'], 'Scan') && $o['physical'] !== 'Constant Scan') {
                $hints[] = $o['physical'].$where.': reads the whole index or table'.($rows ? ', about '.number_format($rows).' rows reach the next step' : '').'. Fine for small tables or reports; a sign of a missing index for lookups.';
            } elseif (str_contains($o['physical'], 'Seek')) {
                $hints[] = $o['physical'].$where.': jumps straight to the matching rows (cheap).';
            } elseif ($o['physical'] === 'Key Lookup' || $o['physical'] === 'RID Lookup') {
                $hints[] = $o['physical'].$where.': one extra read per row to fetch columns the index lacks; expensive if many rows.';
            } elseif ($o['physical'] === 'Sort') {
                $hints[] = 'Sort: rows were not already in the requested order, so SQL Server sorts them in memory.';
            } elseif ($o['physical'] === 'Hash Match') {
                $hints[] = 'Hash Match ('.$o['logical'].'): builds a hash table in memory; typical for large joins and aggregates.';
            } elseif ($o['physical'] === 'Parallelism') {
                $hints[] = 'Parallelism: the work is split across CPU cores.';
            }
            if ($o['actual_rows'] !== null && $o['est_rows'] > 0 && ($o['actual_rows'] / $o['est_rows'] > 10 || $o['actual_rows'] / $o['est_rows'] < 0.1)) {
                $hints[] = $o['physical'].$where.': estimated '.number_format($o['est_rows']).' rows but got '.number_format($o['actual_rows']).'. A big gap means stale or missing statistics and can cause a poor plan.';
            }
        }

        return array_values(array_unique($hints));
    }
}
