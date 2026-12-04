<?php

namespace Tests\Feature;

use App\Lab\IndexSuggestion;
use App\Livewire\Lab\IndexAdvisor;
use Livewire\Livewire;
use Tests\AdventureWorksTestCase;

class IndexAdvisorTest extends AdventureWorksTestCase
{
    public function test_create_statement_puts_equality_before_range_and_drops_the_database_name(): void
    {
        $sql = IndexSuggestion::createStatement(
            '[AdventureWorks].[Sales].[SalesOrderHeader]',
            IndexSuggestion::columns('[CustomerID], [Status]'),
            IndexSuggestion::columns('[OrderDate]'),
            IndexSuggestion::columns('[TotalDue], [SubTotal]'),
        );
        $this->assertSame("CREATE NONCLUSTERED INDEX IX_SalesOrderHeader_CustomerID_Status_OrderDate\n  ON [Sales].[SalesOrderHeader] ([CustomerID], [Status], [OrderDate])\n  INCLUDE ([TotalDue], [SubTotal]);", $sql);
        $this->assertSame([], IndexSuggestion::columns(null));
    }

    public function test_server_suggestions_appear_after_a_workload_without_indexes(): void
    {
        $t = Livewire::test(IndexAdvisor::class)->set('database', 'AdventureWorks')->call('sampleWorkload')->assertSee('Suggestions from the server');
        $this->assertNull($t->get('error'));
        $t->assertSee('CREATE INDEX statement')->assertSee('SalesOrderHeader');
    }

    public function test_before_and_after_demo_shows_scan_then_seek_and_cleans_up(): void
    {
        $t = Livewire::test(IndexAdvisor::class);
        try {
            $t->call('dropIndex')->call('measure')->call('createIndex')->call('measure');
            $this->assertNull($t->get('error'));

            [$before, $after] = $t->get('history');
            $this->assertSame('no index', $before['state']);
            $this->assertStringContainsString('Scan', $before['operator']);
            $this->assertNotNull($before['missing'], 'the scan plan itself asks for an index');
            $this->assertSame('with index', $after['state']);
            $this->assertStringContainsString('Seek', $after['operator']);
            $this->assertLessThan($before['reads'] / 10, $after['reads'], 'the index cuts logical reads by more than 10x');
        } finally {
            $t->call('dropIndex');
        }
        $t->assertSee('index not created');
    }

    public function test_viewer_cannot_use_the_advisor(): void
    {
        $this->actingAs($this->userWithRole('viewer'));
        Livewire::test(IndexAdvisor::class)->assertForbidden();
    }
}
