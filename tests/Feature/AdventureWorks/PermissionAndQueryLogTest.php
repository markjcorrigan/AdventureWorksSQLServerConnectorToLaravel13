<?php

namespace Tests\Feature\AdventureWorks;

use App\Livewire\Products;
use App\Repositories\ProductRepository;
use App\Services\AdventureWorksConnector;
use Lab\SqlsrvConnector\QueryLog;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\AdventureWorksTestCase;
use Tests\Concerns\CapturesQueries;

class PermissionAndQueryLogTest extends AdventureWorksTestCase
{
    use CapturesQueries;

    private function ro()
    {
        return app(AdventureWorksConnector::class)->on('adventureworks_ro')->connection();
    }

    // ---- read-only login --------------------------------------------------------------------

    #[Test]
    public function read_only_login_reads(): void
    {
        $this->assertSame('laravel_ro', $this->ro()->selectOne('SELECT SUSER_NAME() u')->u);
        $this->assertSame(306, (int) $this->ro()->table('SalesLT.Product')->count());
    }

    public static function writes(): array
    {
        return [
            'insert' => [fn ($c) => $c->table('SalesLT.ProductCategory')->insert(['Name' => 'ro'])],
            'update' => [fn ($c) => $c->table('SalesLT.ProductCategory')->where('ProductCategoryID', 1)->update(['Name' => 'ro'])],
            'delete' => [fn ($c) => $c->table('SalesLT.ProductCategory')->where('ProductCategoryID', 999999)->delete()],
            'exec' => [fn ($c) => $c->select('EXEC lab.GetProductsByPrice ?, ?', [1, 2])],
            'create table' => [fn ($c) => $c->statement('CREATE TABLE lab.ro_probe (x int)')],
            'truncate' => [fn ($c) => $c->statement('TRUNCATE TABLE SalesLT.SalesOrderDetail')],
        ];
    }

    #[Test]
    #[DataProvider('writes')]
    public function read_only_login_cannot_change_anything(callable $attempt): void
    {
        try {
            $attempt($this->ro());
            $this->fail('the read-only login was allowed to write');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertMatchesRegularExpression('/permission (was )?denied|do not have permissions/i', $e->getMessage());
        }
        $this->assertSame('Bikes', \App\Models\AdventureWorks\ProductCategory::find(1)->Name === 'Bikes' ? 'Bikes' : 'CHANGED');
    }

    #[Test]
    public function the_crud_page_turns_a_denied_write_into_a_friendly_message(): void
    {
        // Point the repository's connection at the read-only login for this test only.
        config(['database.connections.adventureworks.username' => config('database.connections.adventureworks_ro.username'),
            'database.connections.adventureworks.password' => config('database.connections.adventureworks_ro.password')]);
        \Illuminate\Support\Facades\DB::purge('adventureworks');
        $t = Livewire::test(Products\Index::class)->call('create')
            ->set('Name', 'RO try')->set('ProductNumber', 'RO-1')->set('StandardCost', '1')->set('ListPrice', '2')->set('SellStartDate', '2026-01-01')
            ->call('save');
        $t->assertSee('does not have permission');
    }

    // ---- query logging and budgets -------------------------------------------------------------

    #[Test]
    public function the_query_logger_records_statements_with_connection_and_timing(): void
    {
        $this->assertTrue(config('sqlsrv-connector.query_log.enabled'));
        QueryLog::flush();
        $logFile = storage_path('logs/query.log');
        $sizeBefore = is_file($logFile) ? filesize($logFile) : 0;

        app(AdventureWorksConnector::class)->connection()->select('SELECT 1 AS qa_marker_query');

        $hit = array_values(array_filter(QueryLog::captured(), fn ($q) => str_contains($q['sql'], 'qa_marker_query')));
        $this->assertCount(1, $hit);
        $this->assertSame('adventureworks', $hit[0]['connection']);
        $this->assertGreaterThanOrEqual(0, $hit[0]['ms']);
        clearstatcache();
        $this->assertGreaterThan($sizeBefore, filesize($logFile));
        $this->assertStringContainsString('qa_marker_query', file_get_contents($logFile));
    }

    #[Test]
    public function the_products_page_runs_a_small_fixed_number_of_queries(): void
    {
        $queries = $this->queriesDuring(fn () => Livewire::test(Products\Index::class));
        $aw = array_filter($queries, fn ($q) => $q['connection'] === 'adventureworks');
        // count + page of products + one eager load for categories + category drop-down = 4
        $this->assertLessThanOrEqual(5, count($aw), "queries: \n".implode("\n", array_column($aw, 'sql')));
        $this->assertSame(0, count(array_filter($aw, fn ($q) => str_contains($q['sql'], 'ThumbNailPhoto'))), 'blob column never selected by name');
    }

    #[Test]
    public function query_count_does_not_grow_with_page_size(): void
    {
        $repo = app(ProductRepository::class);
        $small = count($this->queriesDuring(fn () => $repo->paginate('', '', 'asc', 5)->items()));
        $large = count($this->queriesDuring(fn () => $repo->paginate('', '', 'asc', 100)->items()));
        $this->assertSame($small, $large, 'N+1 check: eager loading keeps the count constant');
    }

    #[Test]
    public function every_statement_is_parameterised_for_user_supplied_search_text(): void
    {
        $evil = "x' OR 1=1; DROP TABLE SalesLT.Product; --";
        $queries = $this->queriesDuring(fn () => app(ProductRepository::class)->paginate($evil, '', 'asc', 5)->total());
        foreach ($queries as $q) {
            $this->assertStringNotContainsString('DROP TABLE', $q['sql']);
        }
        $this->assertSame(306, \App\Models\AdventureWorks\Product::count());
    }

    #[Test]
    public function no_statement_in_a_page_load_is_slow(): void
    {
        $queries = $this->queriesDuring(function () {
            foreach (['/products', '/categories', '/customers', '/orders'] as $url) {
                $this->get($url)->assertOk();
            }
        });
        foreach ($queries as $q) {
            $this->assertLessThan(1500, $q['ms'], 'slow: '.$q['sql']);
        }
    }
}
