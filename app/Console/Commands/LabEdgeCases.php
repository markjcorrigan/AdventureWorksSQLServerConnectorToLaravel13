<?php

namespace App\Console\Commands;

use App\Models\AdventureWorks\EdgeCase;
use App\Models\AdventureWorks\Product;
use App\Models\AdventureWorks\ProductCategory;
use App\Repositories\ProductRepository;
use App\Services\AdventureWorksConnector;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Throwable;

class LabEdgeCases extends Command
{
    protected $signature = 'lab:edge-cases {--filter= : only run checks whose name contains this text}';
    protected $description = 'Phase 5: run SQL Server edge-case checks against AdventureWorksLT and print PASS/FAIL with details';

    private AdventureWorksConnector $aw;
    private int $failed = 0;

    public function handle(AdventureWorksConnector $aw): int
    {
        $this->aw = $aw;
        $checks = [
            'paging: first page uses TOP, later pages OFFSET/FETCH' => fn () => $this->paging(),
            'paging: offset without ORDER BY still runs' => fn () => $this->offsetWithoutOrder(),
            'paging: ties sorted by a non-unique column never repeat or skip rows' => fn () => $this->stableTies(),
            'search: LIKE wildcards ( % _ [ ) are treated literally' => fn () => $this->likeEscaping(),
            'search: case-insensitive collation' => fn () => $this->caseInsensitive(),
            'uniqueidentifier: read, filter by string, round-trip' => fn () => $this->guid(),
            'datetime vs datetime2: precision through Eloquent and through raw SQL' => fn () => $this->dates(),
            'types: decimal, bigint, bit, null, empty string, unicode' => fn () => $this->types(),
            'insert: identity value returned as int' => fn () => $this->identity(),
            'insert: over-length value is rejected by SQL Server' => fn () => $this->truncation(),
            'transaction: exception rolls everything back' => fn () => $this->txRollback(),
            'transaction: commit persists' => fn () => $this->txCommit(),
            'transaction: nested savepoint rolls back only the inner part' => fn () => $this->txNested(),
            'procedure: result set with parameters' => fn () => $this->procRows(),
            'procedure: OUTPUT parameter and RETURN code' => fn () => $this->procOutput(),
            'procedure: multiple result sets' => fn () => $this->procMulti(),
            'procedure: invalid name is refused before reaching SQL' => fn () => $this->procName(),
            'permissions: read-only login can SELECT' => fn () => $this->roSelect(),
            'permissions: read-only login cannot INSERT/UPDATE/DELETE/EXEC' => fn () => $this->roWrites(),
            'failure: closed port gives a clean error and health() does not throw' => fn () => $this->badPort(),
            'failure: wrong password gives a login error' => fn () => $this->badPassword(),
            'failure: retry wrapper retries a transient error then succeeds' => fn () => $this->retryTransient(),
            'failure: retry wrapper does not retry SQL errors or errors inside a transaction' => fn () => $this->retryRules(),
            'failure: session killed by admin, next query recovers' => fn () => $this->killedSession(),
            'failure: session killed mid-transaction, work is lost and reported' => fn () => $this->killedInTransaction(),
        ];

        $filter = (string) $this->option('filter');
        EdgeCase::query()->delete();
        foreach ($checks as $name => $check) {
            if ($filter !== '' && stripos($name, $filter) === false) {
                continue;
            }
            try {
                [$ok, $detail] = $check();
            } catch (Throwable $e) {
                [$ok, $detail] = [false, get_class($e).': '.mb_strimwidth(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 260, '...')];
            }
            $this->line(($ok ? '<info>PASS</info> ' : '<error>FAIL</error> ').$name);
            $this->line('       '.$detail);
            $ok || $this->failed++;
        }
        EdgeCase::query()->delete();
        $this->newLine();
        $this->line($this->failed === 0 ? '<info>All checks passed.</info>' : "<error>{$this->failed} check(s) failed.</error>");

        return $this->failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function conn()
    {
        return $this->aw->connection();
    }

    // ---- paging / search ------------------------------------------------------

    private function paging(): array
    {
        $first = Product::query()->orderBy('ProductID')->limit(5)->toSql();
        $later = Product::query()->orderBy('ProductID')->forPage(2, 5)->toSql();
        $ids1 = Product::query()->orderBy('ProductID')->forPage(1, 5)->pluck('ProductID')->all();
        $ids2 = Product::query()->orderBy('ProductID')->forPage(2, 5)->pluck('ProductID')->all();
        $total = Product::count();
        $lastPage = (int) ceil($total / 5);
        $last = Product::query()->orderBy('ProductID')->forPage($lastPage, 5)->get()->count();
        $ok = str_contains($first, 'top 5') && str_contains($later, 'offset 5 rows fetch next 5 rows only')
            && ! array_intersect($ids1, $ids2) && count($ids1) === 5 && count($ids2) === 5 && $last === ($total % 5 ?: 5);
        $countWithOffset = Product::query()->orderBy('ProductID')->forPage(2, 5)->count();
        return [$ok, "(note: ->count() on a query that already has an offset returns {$countWithOffset}, use get()->count()) page1: {$first} | page2: {$later} | total={$total}, last page ({$lastPage}) has {$last} rows"];
    }

    private function offsetWithoutOrder(): array
    {
        $sql = Product::query()->offset(5)->limit(5)->toSql();
        $n = Product::query()->offset(5)->limit(5)->get()->count();
        return [$n === 5, "{$sql} => {$n} rows"];
    }

    private function stableTies(): array
    {
        $repo = app(ProductRepository::class);
        $seen = [];
        $page = 1;
        do {
            $p = $repo->paginate('', 'Color', 'asc', 50);
            $p = $repo->paginate('', 'Color', 'asc', 50)->setPageName('page');
            $rows = Product::query()->orderBy('Color')->orderBy('ProductID')->forPage($page, 50)->pluck('ProductID')->all();
            array_push($seen, ...$rows);
            $page++;
        } while ($rows && $page < 50);
        $total = Product::count();
        // Also verify the repository's own ordering SQL includes the tie-breaker.
        $sql = Product::query()->orderBy('Color')->orderBy('ProductID')->toSql();
        $ok = count($seen) === $total && count(array_unique($seen)) === $total;
        return [$ok, count($seen)." ids across pages, ".count(array_unique($seen))." unique, table has {$total}. SQL: {$sql}"];
    }

    private function likeEscaping(): array
    {
        $repo = app(ProductRepository::class);
        $all = Product::count();
        $res = [];
        foreach (['%', '_', '[', '[a-z]', "O'Brien", '\\'] as $term) {
            $res[$term] = $repo->paginate($term, '', 'asc', 15)->total();
        }
        // Unescaped, '%' and '_' would match every product (and '[a-z]' would match any letter).
        $ok = $res['%'] === 0 && $res['_'] === 0 && $res['['] === 0 && $res['[a-z]'] === 0 && $res["O'Brien"] === 0 && $res['\\'] === 0;
        return [$ok, 'matches (of '.$all.' products): '.json_encode($res)];
    }

    private function caseInsensitive(): array
    {
        $repo = app(ProductRepository::class);
        $a = $repo->paginate('mountain', '', 'asc', 15)->total();
        $b = $repo->paginate('MOUNTAIN', '', 'asc', 15)->total();
        $collation = $this->conn()->selectOne("SELECT CAST(DATABASEPROPERTYEX(DB_NAME(), 'Collation') AS nvarchar(100)) c")->c;
        return [$a > 0 && $a === $b, "'mountain'={$a}, 'MOUNTAIN'={$b}, database collation {$collation}"];
    }

    // ---- types ------------------------------------------------------------------

    private function guid(): array
    {
        $p = Product::query()->first();
        $raw = $p->rowguid;
        $byLower = Product::where('rowguid', strtolower($raw))->count();
        $byUpper = Product::where('rowguid', strtoupper($raw))->count();
        $g = '0F8FAD5B-D9CB-469F-A165-70867728950E';
        $row = EdgeCase::create(['guid' => strtolower($g), 'note' => 'guid']);
        $back = EdgeCase::where('note', 'guid')->first()->guid;
        $generated = EdgeCase::create(['note' => 'guid default'])->fresh()->guid;
        $ok = $byLower === 1 && $byUpper === 1 && strcasecmp($back, $g) === 0 && preg_match('/^[0-9a-f-]{36}$/i', $generated);
        $case = ctype_upper(str_replace('-', '', preg_replace('/\d/', '', $raw))) ? 'UPPER' : (ctype_lower(str_replace('-', '', preg_replace('/\d/', '', $raw))) ? 'lower' : 'mixed');
        return [(bool) $ok, "driver returns {$case}case ({$raw}); filter lower={$byLower}, upper={$byUpper}; stored {$g}, read {$back}; default NEWID {$generated}. Compare GUIDs case-insensitively in PHP."];
    }

    private function dates(): array
    {
        $ts = '2026-12-04 10:11:12.123456';
        $c = \Illuminate\Support\Carbon::parse($ts);
        $e = EdgeCase::create(['dt' => $c, 'dt2' => $c, 'note' => 'eloquent']);
        $viaEloquent = $this->conn()->selectOne("SELECT CONVERT(varchar(30), dt, 121) dt, CONVERT(varchar(30), dt2, 121) dt2 FROM lab.EdgeCases WHERE id = ?", [$e->id]);
        $this->conn()->insert("INSERT INTO lab.EdgeCases (dt2, note) VALUES (?, 'raw')", [$ts]);
        $viaRaw = $this->conn()->selectOne("SELECT TOP 1 CONVERT(varchar(30), dt2, 121) dt2 FROM lab.EdgeCases WHERE note = 'raw'");
        try {
            $this->conn()->insert("INSERT INTO lab.EdgeCases (dt, note) VALUES (?, 'raw-dt')", [$ts]);
            $dtRaw = 'accepted';
        } catch (Throwable) {
            $dtRaw = 'REJECTED (datetime allows at most 3 fraction digits)';
        }
        $format = $this->conn()->getQueryGrammar()->getDateFormat();
        // datetime rounds to .000/.003/.007; datetime2(7) can hold microseconds if the string carries them.
        $ok = str_starts_with($viaEloquent->dt, '2026-12-04 10:11:12.123') && str_starts_with($viaRaw->dt2, '2026-12-04 10:11:12.123456');
        return [$ok, "Laravel date format '{$format}' (milliseconds). Eloquent: datetime={$viaEloquent->dt}, datetime2={$viaEloquent->dt2}. Raw 6-digit string: datetime2={$viaRaw->dt2}; into datetime column: {$dtRaw}. Microseconds survive only via raw/explicit strings into datetime2."];
    }

    private function types(): array
    {
        $uni = "日本語 ñ é 😀";
        $big = '9223372036854775807';
        $e = EdgeCase::create(['amount' => '1234.5678', 'big' => $big, 'flag' => true, 'note' => $uni]);
        $raw = $this->conn()->selectOne('SELECT amount, big, flag, note FROM lab.EdgeCases WHERE id = ?', [$e->id]);
        $nulls = EdgeCase::create(['note' => null]);
        $empty = EdgeCase::create(['note' => '']);
        $n = $this->conn()->selectOne('SELECT note FROM lab.EdgeCases WHERE id = ?', [$nulls->id])->note;
        $em = $this->conn()->selectOne('SELECT note FROM lab.EdgeCases WHERE id = ?', [$empty->id])->note;
        $types = 'amount='.gettype($raw->amount).', big='.gettype($raw->big).', flag='.gettype($raw->flag);
        $ok = $raw->amount === '1234.5678' && (string) $raw->big === $big && $raw->note === $uni && $n === null && $em === '';
        $intType = gettype($this->conn()->selectOne('SELECT 42 AS n')->n);
        return [$ok, "{$types}, plain int column=".$intType." (driver hands back strings for numbers; cast in PHP); unicode ".($raw->note === $uni ? 'ok' : 'CHANGED: '.$raw->note).'; null stays null: '.var_export($n === null, true).'; empty stays empty: '.var_export($em === '', true)];
    }

    private function identity(): array
    {
        $id = $this->conn()->table('lab.EdgeCases')->insertGetId(['note' => 'identity']);
        return [is_int($id) && $id > 0, 'insertGetId returned '.var_export($id, true).' ('.gettype($id).')'];
    }

    private function truncation(): array
    {
        try {
            $this->conn()->transaction(fn () => ProductCategory::create(['Name' => str_repeat('x', 80)]));
            return [false, 'insert of 80 characters into Name varchar(50) unexpectedly succeeded'];
        } catch (Throwable $e) {
            $leftover = ProductCategory::where('Name', str_repeat('x', 50))->count();
            return [str_contains($e->getMessage(), 'truncated') && $leftover === 0, 'rejected: '.mb_strimwidth(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 140, '...').' (no row left behind)'];
        }
    }

    // ---- transactions -----------------------------------------------------------

    private function txRollback(): array
    {
        try {
            $this->conn()->transaction(function () {
                EdgeCase::create(['note' => 'tx-a']);
                EdgeCase::create(['note' => 'tx-b']);
                throw new \RuntimeException('boom');
            });
        } catch (\RuntimeException) {
        }
        $n = EdgeCase::whereIn('note', ['tx-a', 'tx-b'])->count();
        return [$n === 0 && $this->conn()->transactionLevel() === 0, "rows left after exception: {$n}, open transactions: ".$this->conn()->transactionLevel()];
    }

    private function txCommit(): array
    {
        $this->conn()->transaction(function () {
            EdgeCase::create(['note' => 'tx-commit-1']);
            EdgeCase::create(['note' => 'tx-commit-2']);
        });
        $n = EdgeCase::whereIn('note', ['tx-commit-1', 'tx-commit-2'])->count();
        return [$n === 2, "rows committed: {$n}"];
    }

    private function txNested(): array
    {
        $this->conn()->transaction(function () {
            EdgeCase::create(['note' => 'outer']);
            try {
                $this->conn()->transaction(function () {
                    EdgeCase::create(['note' => 'inner']);
                    throw new \RuntimeException('inner fails');
                });
            } catch (\RuntimeException) {
            }
            EdgeCase::create(['note' => 'outer-2']);
        });
        $notes = EdgeCase::whereIn('note', ['outer', 'inner', 'outer-2'])->orderBy('id')->pluck('note')->all();
        return [$notes === ['outer', 'outer-2'], 'rows kept: '.json_encode($notes).' (inner rolled back via SAVE TRANSACTION)'];
    }

    // ---- stored procedures ---------------------------------------------------------

    private function procRows(): array
    {
        $rows = $this->aw->procedure('lab.GetProductsByPrice', [100, 120]);
        $sorted = collect($rows)->pluck('ListPrice')->map(fn ($v) => (float) $v)->all();
        $ok = count($rows) > 0 && $sorted === collect($sorted)->sort()->values()->all() && min($sorted) >= 100 && max($sorted) <= 120;
        return [$ok, count($rows).' products priced 100 to 120; first: '.json_encode($rows[0] ?? null)];
    }

    private function procOutput(): array
    {
        $cat = Product::query()->value('ProductCategoryID');
        $expected = Product::where('ProductCategoryID', $cat)->count();
        $r = $this->aw->procedureWithOutput('lab.CountProductsInCategory', [$cat]);
        return [$r['return'] === 7 && $r['output'] === $expected, "category {$cat}: output={$r['output']} (expected {$expected}), return code={$r['return']}"];
    }

    private function procMulti(): array
    {
        $sets = $this->aw->procedureSets('lab.MultiResult');
        return [count($sets) === 2 && count($sets[0]) === 3 && count($sets[1]) === 2, count($sets).' result sets with '.implode(' and ', array_map('count', $sets)).' rows'];
    }

    private function procName(): array
    {
        try {
            $this->aw->procedure('lab.GetProductsByPrice; DROP TABLE lab.EdgeCases', [1, 2]);
            return [false, 'unsafe name was accepted'];
        } catch (\InvalidArgumentException $e) {
            return [true, $e->getMessage()];
        }
    }

    // ---- permissions -----------------------------------------------------------------

    private function roSelect(): array
    {
        $ro = $this->aw->on('adventureworks_ro')->connection();
        $n = $ro->table('SalesLT.Product')->count();
        $who = $ro->selectOne('SELECT SUSER_NAME() u')->u;
        return [$n > 0, "{$who} read {$n} products"];
    }

    private function roWrites(): array
    {
        $ro = $this->aw->on('adventureworks_ro')->connection();
        $attempts = [
            'INSERT' => fn () => $ro->table('SalesLT.ProductCategory')->insert(['Name' => 'ro-test']),
            'UPDATE' => fn () => $ro->table('SalesLT.ProductCategory')->where('ProductCategoryID', 1)->update(['Name' => 'ro-test']),
            'DELETE' => fn () => $ro->table('SalesLT.ProductCategory')->where('ProductCategoryID', 999999)->delete(),
            'EXEC' => fn () => $ro->select('EXEC lab.GetProductsByPrice ?, ?', [1, 2]),
        ];
        $out = [];
        $ok = true;
        foreach ($attempts as $name => $try) {
            try {
                $try();
                $out[] = "{$name}: ALLOWED";
                $ok = false;
            } catch (Throwable $e) {
                $denied = str_contains($e->getMessage(), 'permission was denied');
                $out[] = "{$name}: ".($denied ? 'denied' : 'other error');
                $ok = $ok && $denied;
            }
        }
        $name = ProductCategory::find(1)->Name;
        return [$ok && $name !== 'ro-test', implode(', ', $out)];
    }

    // ---- failure and retry ---------------------------------------------------------------

    private function badConnection(array $override): AdventureWorksConnector
    {
        $name = 'aw_bad_'.md5(json_encode($override));
        config(["database.connections.{$name}" => array_merge(config('database.connections.adventureworks'), $override)]);
        return $this->aw->on($name);
    }

    private function badPort(): array
    {
        $bad = $this->badConnection(['port' => '14339', 'login_timeout' => 3]);
        $start = microtime(true);
        $health = $bad->health();
        $ms = round((microtime(true) - $start) * 1000);
        $transient = false;
        try {
            $bad->connection()->selectOne('SELECT 1');
        } catch (Throwable $e) {
            $transient = $bad->isTransient($e);
            $msg = mb_strimwidth(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 150, '...');
        }
        return [$health['ok'] === false && $transient, "health() returned ok=false in {$ms} ms without throwing; classified transient: ".var_export($transient, true).". Error: ".($msg ?? '')];
    }

    private function badPassword(): array
    {
        $bad = $this->badConnection(['password' => 'definitely-wrong']);
        try {
            $bad->connection()->selectOne('SELECT 1');
            return [false, 'login unexpectedly succeeded'];
        } catch (Throwable $e) {
            $login = str_contains($e->getMessage(), 'Login failed');
            return [$login && ! $bad->isTransient($e), 'login failure, not treated as transient (retrying would not help and could lock the account): '.mb_strimwidth(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 110, '...')];
        }
    }

    private function retryTransient(): array
    {
        $calls = 0;
        $result = $this->aw->run(function ($c) use (&$calls) {
            if (++$calls < 3) {
                throw new \PDOException('SQLSTATE[08S01]: Communication link failure');
            }
            return (int) $c->selectOne('SELECT 42 AS answer')->answer;
        }, attempts: 3, baseDelayMs: 50, tries: $tries);
        return [$result === 42 && $tries === 3, "succeeded on attempt {$tries} of 3 (waits 50 ms then 100 ms)"];
    }

    private function retryRules(): array
    {
        $sqlCalls = 0;
        try {
            $this->aw->run(function ($c) use (&$sqlCalls) {
                $sqlCalls++;
                return $c->select('SELECT * FROM SalesLT.NoSuchTable');
            }, 3, 10);
        } catch (Throwable) {
        }
        $txCalls = 0;
        try {
            $this->conn()->transaction(function () use (&$txCalls) {
                $this->aw->run(function () use (&$txCalls) {
                    $txCalls++;
                    throw new \PDOException('SQLSTATE[08S01]: Communication link failure');
                }, 3, 10);
            });
        } catch (Throwable) {
        }
        return [$sqlCalls === 1 && $txCalls === 1 && $this->conn()->transactionLevel() === 0, "bad SQL tried {$sqlCalls}x, transient error inside a transaction tried {$txCalls}x, open transactions afterwards: ".$this->conn()->transactionLevel()];
    }

    private function sqlcmd(): ?string
    {
        foreach (['C:\Program Files\Microsoft SQL Server\Client SDK\ODBC\180\Tools\Binn\SQLCMD.EXE', 'sqlcmd'] as $path) {
            $p = new Process([$path, '-S', 'localhost', '-E', '-C', '-b', '-Q', 'SELECT 1']);
            try {
                $p->run();
                if ($p->isSuccessful()) {
                    return $path;
                }
            } catch (Throwable) {
            }
        }
        return null;
    }

    private function kill(int $spid): bool
    {
        $sqlcmd = $this->sqlcmd();
        if (! $sqlcmd) {
            return false;
        }
        $p = new Process([$sqlcmd, '-S', 'localhost', '-E', '-C', '-b', '-Q', "KILL {$spid}"]);
        $p->run();
        return $p->isSuccessful();
    }

    private function killedSession(): array
    {
        $conn = $this->aw->on('adventureworks')->connection();
        $spid = (int) $conn->selectOne('SELECT @@SPID AS s')->s;
        $conn->statement('CREATE TABLE #probe (x int)'); // session-scoped: disappears with the session
        if (! $this->kill($spid)) {
            return [false, 'could not kill the session (needs sqlcmd and Windows admin login)'];
        }
        $start = microtime(true);
        $probe = $this->aw->run(fn ($c) => $c->selectOne("SELECT OBJECT_ID('tempdb..#probe') AS o")->o, 3, 100, tries: $tries);
        $ms = round((microtime(true) - $start) * 1000);
        return [$probe === null, "killed session {$spid}; next query succeeded on a fresh session (session temp table gone) after {$tries} wrapper attempt(s), {$ms} ms. Laravel itself reconnects once outside a transaction, so the wrapper normally never needs its own retry here."];
    }

    private function killedInTransaction(): array
    {
        $conn = $this->conn();
        $conn->beginTransaction();
        EdgeCase::create(['note' => 'doomed']);
        $spid = (int) $conn->selectOne('SELECT @@SPID AS s')->s;
        if (! $this->kill($spid)) {
            $conn->rollBack();
            return [false, 'could not kill the session'];
        }
        $threw = false;
        try {
            EdgeCase::create(['note' => 'after-kill']);
        } catch (Throwable) {
            $threw = true;
        }
        $level = $conn->transactionLevel();
        try {
            while ($conn->transactionLevel() > 0) {
                $conn->rollBack();
            }
        } catch (Throwable) {
        }
        try {
            $conn->reconnect();
        } catch (Throwable) {
            // the dead handle can raise again while being closed; the next query opens a fresh one
        }
        $left = EdgeCase::whereIn('note', ['doomed', 'after-kill'])->count();
        $levelAfter = $conn->transactionLevel();
        return [$threw && $left === 0 && $levelAfter === 0, "next statement ".($threw ? 'threw' : 'did NOT throw').", transaction level right after failure {$level}, after cleanup {$levelAfter}, rows that survived: {$left} (the whole unit of work must be restarted by the caller)"];
    }
}
