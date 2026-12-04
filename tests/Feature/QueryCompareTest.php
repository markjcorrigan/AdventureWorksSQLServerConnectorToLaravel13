<?php

namespace Tests\Feature;

use App\Livewire\Lab\Compare;
use App\Models\LabRun;
use Livewire\Livewire;
use Tests\AdventureWorksTestCase;

class QueryCompareTest extends AdventureWorksTestCase
{
    public function test_keyset_beats_offset_and_the_verdict_says_so(): void
    {
        $t = Livewire::test(Compare::class)->call('preset', 'offset_keyset')->assertSet('a', 'page_deep')->assertSet('b', 'page_keyset')
            ->set('times', 5)->call('compare');
        $r = $t->get('result');

        $this->assertArrayNotHasKey('error', $r);
        $this->assertCount(5, $r['a']['runs']);
        $this->assertCount(5, $r['b']['runs']);
        $this->assertGreaterThan($r['b']['reads'] * 10, $r['a']['reads'], 'OFFSET 30000 reads far more pages than keyset');
        $reads = collect($r['verdict'])->firstWhere('metric', 'logical reads');
        $this->assertSame('b', $reads['winner']);
        $this->assertStringContainsString('Scan', implode(',', $r['a']['plan']['ops']));
        $this->assertStringContainsString('Seek', implode(',', $r['b']['plan']['ops']));
        $t->assertSee('Median time')->assertSee('Every run, in the order measured');
    }

    public function test_comparison_is_recorded_in_the_history_for_both_sides(): void
    {
        Livewire::test(Compare::class)->call('preset', 'prefix_contains')->set('times', 5)->call('compare');

        $runs = LabRun::orderBy('id')->get();
        $this->assertSame(['like_prefix', 'like_contains'], $runs->pluck('query_key')->all());
        $this->assertStringEndsWith('(compare)', $runs[0]->label);
        $this->assertSame(5, $runs[0]->times);
    }

    public function test_identical_queries_are_called_equal(): void
    {
        $r = Livewire::test(Compare::class)->set('a', 'product_pk')->set('b', 'product_pk')->set('times', 5)->call('compare')->get('result');
        $reads = collect($r['verdict'])->firstWhere('metric', 'logical reads');
        $this->assertNull($reads['winner']);
    }

    public function test_only_single_statement_queries_that_should_succeed_are_offered(): void
    {
        $keys = array_keys(Compare::candidates());
        $this->assertContains('page_deep', $keys);
        $this->assertNotContains('dl', $keys, 'multi-session demos cannot be compared');
        $this->assertNotContains('err_div', $keys, 'queries that fail on purpose cannot be compared');
    }

    public function test_bad_selection_and_viewer_are_refused(): void
    {
        Livewire::test(Compare::class)->set('a', 'dl')->call('compare')->assertSee('Pick two queries');

        $this->actingAs($this->userWithRole('viewer'));
        Livewire::test(Compare::class)->assertForbidden();
    }
}
