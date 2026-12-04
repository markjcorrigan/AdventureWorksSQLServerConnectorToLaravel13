<?php

namespace Tests\Feature\AdventureWorks;

use App\Livewire\Products;
use App\Models\AdventureWorks\EdgeCase;
use App\Services\AdventureWorksConnector;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PDOException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\Process;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Not transactional: these tests break connections on purpose. They only write to the scratch
 * table lab.EdgeCases and empty it afterwards.
 */
class FailureAndRetryTest extends TestCase
{
    use RefreshDatabase;   // SQLite app database only (users and roles); SQL Server is deliberately not transacted here

    private const SQLCMD = 'C:\Program Files\Microsoft SQL Server\Client SDK\ODBC\180\Tools\Binn\SQLCMD.EXE';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->actingAs(\App\Models\User::factory()->create()->assignRole('admin'));
    }

    protected function tearDown(): void
    {
        try {
            DB::purge('adventureworks');
            EdgeCase::query()->delete();
        } catch (\Throwable) {
        }
        parent::tearDown();
    }

    private function aw(): AdventureWorksConnector
    {
        return app(AdventureWorksConnector::class);
    }

    private function badConnection(array $override): AdventureWorksConnector
    {
        $name = 'qa_bad_'.md5(json_encode($override));
        config(["database.connections.{$name}" => array_merge(config('database.connections.adventureworks'), ['login_timeout' => 2], $override)]);

        return $this->aw()->on($name);
    }

    private function kill(int $spid): void
    {
        if (! is_file(self::SQLCMD)) {
            $this->markTestSkipped('sqlcmd not found');
        }
        $p = new Process([self::SQLCMD, '-S', 'localhost', '-E', '-C', '-b', '-Q', "KILL {$spid}"]);
        $p->run();
        if (! $p->isSuccessful()) {
            $this->markTestSkipped('could not KILL the session (needs a Windows admin login): '.$p->getOutput());
        }
    }

    // ---- connection never established -------------------------------------------------------------

    #[Test]
    public function closed_port_is_reported_as_transient_and_health_does_not_throw(): void
    {
        $bad = $this->badConnection(['port' => '14339']);
        $h = $bad->health();
        $this->assertFalse($h['ok']);
        $this->assertNotEmpty($h['error']);
        try {
            $bad->connection()->selectOne('SELECT 1');
            $this->fail('expected failure');
        } catch (\Throwable $e) {
            $this->assertTrue($bad->isTransient($e), $e->getMessage());
        }
    }

    #[Test]
    public function wrong_password_is_not_transient_and_not_retried(): void
    {
        $bad = $this->badConnection(['password' => 'wrong-password']);
        $calls = 0;
        try {
            $bad->run(function ($c) use (&$calls) {
                $calls++;

                return $c->selectOne('SELECT 1');
            }, 3, 10);
            $this->fail('expected login failure');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('Login failed', $e->getMessage());
            $this->assertFalse($bad->isTransient($e));
        }
        $this->assertSame(1, $calls, 'a bad password must not be retried (account lockout risk)');
    }

    #[Test]
    public function unknown_database_is_a_login_error(): void
    {
        $bad = $this->badConnection(['database' => 'NoSuchDatabase']);
        $this->expectException(\Throwable::class);
        $this->expectExceptionMessageMatches('/Cannot open database|Login failed/');
        $bad->connection()->selectOne('SELECT 1');
    }

    #[Test]
    public function unknown_host_fails_cleanly(): void
    {
        $bad = $this->badConnection(['host' => 'no-such-host.invalid']);
        $h = $bad->health();
        $this->assertFalse($h['ok']);
    }

    #[Test]
    public function the_crud_page_shows_a_message_instead_of_an_error_page_when_sql_server_is_unreachable(): void
    {
        config(['database.connections.adventureworks.port' => '14339', 'database.connections.adventureworks.login_timeout' => 2]);
        DB::purge('adventureworks');
        Livewire::test(Products\Index::class)->assertOk()->assertSee('Cannot read from SQL Server right now');
        $this->get('/orders')->assertOk();   // read-only page also degrades (via exception handler? see below)
    }

    // ---- retry wrapper rules ---------------------------------------------------------------------------

    #[Test]
    public function transient_errors_are_retried_with_backoff_until_success(): void
    {
        $calls = 0;
        $start = microtime(true);
        $r = $this->aw()->run(function ($c) use (&$calls) {
            if (++$calls < 3) {
                throw new PDOException('SQLSTATE[08S01]: Communication link failure');
            }

            return (int) $c->selectOne('SELECT 42 AS a')->a;
        }, attempts: 3, baseDelayMs: 100, tries: $tries);
        $this->assertSame(42, $r);
        $this->assertSame(3, $tries);
        $this->assertGreaterThanOrEqual(0.29, microtime(true) - $start, 'waited 100 ms then 200 ms');
    }

    #[Test]
    public function it_gives_up_after_the_last_attempt_and_rethrows_the_original_error(): void
    {
        $calls = 0;
        try {
            $this->aw()->run(function () use (&$calls) {
                $calls++;
                throw new PDOException('SQLSTATE[08S01]: Communication link failure');
            }, 3, 10);
            $this->fail('expected the error to surface');
        } catch (PDOException $e) {
            $this->assertStringContainsString('Communication link failure', $e->getMessage());
        }
        $this->assertSame(3, $calls);
    }

    #[Test]
    public function sql_errors_and_errors_inside_a_transaction_are_never_retried(): void
    {
        $sql = 0;
        try {
            $this->aw()->run(function ($c) use (&$sql) {
                $sql++;

                return $c->select('SELECT * FROM SalesLT.NoSuchTable');
            }, 3, 10);
        } catch (\Throwable) {
        }
        $this->assertSame(1, $sql);

        $tx = 0;
        try {
            $this->aw()->connection()->transaction(function () use (&$tx) {
                $this->aw()->run(function () use (&$tx) {
                    $tx++;
                    throw new PDOException('SQLSTATE[08S01]: Communication link failure');
                }, 3, 10);
            });
        } catch (\Throwable) {
        }
        $this->assertSame(1, $tx);
        $this->assertSame(0, $this->aw()->connection()->transactionLevel());
    }

    // ---- connection lost while in use ----------------------------------------------------------------------

    #[Test]
    #[Group('kill')]
    public function a_session_killed_between_requests_recovers_on_the_next_query(): void
    {
        $c = $this->aw()->connection();
        $spid = (int) $c->selectOne('SELECT @@SPID AS s')->s;
        $c->statement('CREATE TABLE #probe (x int)');
        $this->kill($spid);

        $probe = $this->aw()->run(fn ($c) => $c->selectOne("SELECT OBJECT_ID('tempdb..#probe') AS o")->o, 3, 100);
        $this->assertNull($probe, 'new session: the old session temp table is gone');
        $this->assertSame(306, (int) $this->aw()->connection()->table('SalesLT.Product')->count());
    }

    #[Test]
    #[Group('kill')]
    public function a_session_killed_mid_transaction_loses_the_work_and_raises(): void
    {
        $c = $this->aw()->connection();
        $c->beginTransaction();
        EdgeCase::create(['note' => 'doomed']);
        $this->kill((int) $c->selectOne('SELECT @@SPID AS s')->s);

        try {
            EdgeCase::create(['note' => 'after-kill']);
            $this->fail('expected the next statement to fail');
        } catch (\Throwable $e) {
            $this->assertTrue($this->aw()->isTransient($e), $e->getMessage());
        }
        try {
            while ($c->transactionLevel() > 0) {
                $c->rollBack();
            }
        } catch (\Throwable) {
        }
        try {
            $c->reconnect();
        } catch (\Throwable) {
        }
        $this->assertSame(0, $c->transactionLevel());
        $this->assertSame(0, EdgeCase::whereIn('note', ['doomed', 'after-kill'])->count());
    }

    #[Test]
    #[Group('kill')]
    public function run_does_not_replay_a_transaction_that_lost_its_session(): void
    {
        $executions = 0;
        try {
            $this->aw()->connection()->transaction(function () use (&$executions) {
                $this->aw()->run(function ($c) use (&$executions) {
                    $executions++;
                    $c->table('lab.EdgeCases')->insert(['note' => 'once']);
                    $this->kill((int) $c->selectOne('SELECT @@SPID AS s')->s);
                    $c->table('lab.EdgeCases')->insert(['note' => 'twice']);
                }, 3, 10);
            });
            $this->fail('expected an error');
        } catch (\Throwable) {
        }
        $this->assertSame(1, $executions, 'half-run work must not be replayed automatically');
        try {
            $this->aw()->connection()->reconnect();
        } catch (\Throwable) {
        }
        $this->assertSame(0, EdgeCase::count());
    }
}
