<?php

namespace Tests\Feature\AdventureWorks;

use App\Models\AdventureWorks\EdgeCase;
use App\Models\AdventureWorks\Product;
use App\Services\AdventureWorksConnector;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\AdventureWorksTestCase;

class TransactionAndProcedureTest extends AdventureWorksTestCase
{
    private function aw(): AdventureWorksConnector
    {
        return app(AdventureWorksConnector::class);
    }

    // The test itself runs inside an outer transaction (level 1), so "commit" below only
    // releases a savepoint; rollbacks are real savepoint rollbacks.

    #[Test]
    public function an_exception_rolls_back_everything_in_the_unit_of_work(): void
    {
        $before = $this->aw()->connection()->transactionLevel();
        try {
            $this->aw()->connection()->transaction(function () {
                EdgeCase::create(['note' => 'tx-a']);
                EdgeCase::create(['note' => 'tx-b']);
                throw new \RuntimeException('boom');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame(0, EdgeCase::whereIn('note', ['tx-a', 'tx-b'])->count());
        $this->assertSame($before, $this->aw()->connection()->transactionLevel());
    }

    #[Test]
    public function success_keeps_the_rows(): void
    {
        $this->aw()->connection()->transaction(function () {
            EdgeCase::create(['note' => 'ok-1']);
            EdgeCase::create(['note' => 'ok-2']);
        });
        $this->assertSame(2, EdgeCase::whereIn('note', ['ok-1', 'ok-2'])->count());
    }

    #[Test]
    public function a_failing_inner_transaction_does_not_undo_the_outer_one(): void
    {
        $this->aw()->connection()->transaction(function () {
            EdgeCase::create(['note' => 'outer']);
            try {
                $this->aw()->connection()->transaction(function () {
                    EdgeCase::create(['note' => 'inner']);
                    throw new \RuntimeException('x');
                });
            } catch (\RuntimeException) {
            }
            EdgeCase::create(['note' => 'outer-2']);
        });
        $this->assertSame(['outer', 'outer-2'], EdgeCase::whereIn('note', ['outer', 'inner', 'outer-2'])->orderBy('id')->pluck('note')->all());
    }

    #[Test]
    public function a_sql_error_inside_a_transaction_rolls_back_earlier_statements(): void
    {
        try {
            $this->aw()->connection()->transaction(function () {
                EdgeCase::create(['note' => 'before-error']);
                EdgeCase::create(['note' => str_repeat('x', 500)]);   // too long: SQL error
            });
        } catch (\Illuminate\Database\QueryException) {
        }
        $this->assertSame(0, EdgeCase::where('note', 'before-error')->count());
    }

    #[Test]
    public function a_transaction_can_move_data_between_tables_atomically(): void
    {
        $cat = \App\Models\AdventureWorks\ProductCategory::where('Name', 'EDGE Empty')->value('ProductCategoryID');
        $this->aw()->connection()->transaction(function () use ($cat) {
            Product::where('ProductNumber', 'EDGE-011')->update(['ProductCategoryID' => $cat]);
            Product::where('ProductNumber', 'EDGE-001')->update(['ProductCategoryID' => $cat]);
        });
        $this->assertSame(2, Product::where('ProductCategoryID', $cat)->count());
    }

    // ---- stored procedures ----------------------------------------------------------------

    #[Test]
    public function procedure_returns_rows_for_the_given_parameters(): void
    {
        $rows = $this->aw()->procedure('lab.GetProductsByPrice', [100, 120]);
        $this->assertNotEmpty($rows);
        foreach ($rows as $r) {
            $this->assertGreaterThanOrEqual(100, (float) $r->ListPrice);
            $this->assertLessThanOrEqual(120, (float) $r->ListPrice);
        }
        $this->assertSame([], $this->aw()->procedure('lab.GetProductsByPrice', [-5, -1]));
    }

    #[Test]
    public function procedure_sees_uncommitted_rows_from_the_same_session(): void
    {
        Product::where('ProductNumber', 'EDGE-007')->update(['ListPrice' => 7777]);
        $rows = $this->aw()->procedure('lab.GetProductsByPrice', [7777, 7777]);
        $this->assertCount(1, $rows);
        $this->assertSame('EDGE-007', Product::find($rows[0]->ProductID)->ProductNumber);
    }

    #[Test]
    public function output_parameter_and_return_code_are_read(): void
    {
        $cat = Product::where('ProductNumber', 'EDGE-001')->value('ProductCategoryID');
        $r = $this->aw()->procedureWithOutput('lab.CountProductsInCategory', [$cat]);
        $this->assertSame(7, $r['return']);
        $this->assertSame(10, $r['output']);
        $this->assertSame(0, $this->aw()->procedureWithOutput('lab.CountProductsInCategory', [-1])['output']);
    }

    #[Test]
    public function multiple_result_sets_are_all_returned(): void
    {
        $sets = $this->aw()->procedureSets('lab.MultiResult');
        $this->assertCount(2, $sets);
        $this->assertCount(3, $sets[0]);
        $this->assertCount(2, $sets[1]);
        $this->assertArrayHasKey('LastName', $sets[1][0]);
    }

    #[Test]
    public function a_missing_procedure_raises_a_query_exception(): void
    {
        $this->expectException(\Illuminate\Database\QueryException::class);
        $this->aw()->procedure('lab.DoesNotExist');
    }

    #[Test]
    public function wrong_parameter_count_raises_a_query_exception(): void
    {
        $this->expectException(\Illuminate\Database\QueryException::class);
        $this->aw()->procedure('lab.GetProductsByPrice', [1]);
    }

    #[Test]
    public function parameters_are_bound_not_concatenated(): void
    {
        try {
            $this->aw()->procedure('lab.GetProductsByPrice', ['1; DROP TABLE lab.EdgeCases --', 5]);
            $this->fail('the text should have been refused as a money value');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertStringContainsString('converting data type', $e->getMessage());
        }
        $this->assertNotNull($this->aw()->connection()->selectOne("SELECT OBJECT_ID('lab.EdgeCases') AS o")->o, 'table still exists');
    }
}
