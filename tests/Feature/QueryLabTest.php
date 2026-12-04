<?php

namespace Tests\Feature;

use App\Lab\QueryCatalog;
use App\Livewire\Lab\Playground;
use App\Models\User;
use Database\Seeders\LabUsersSeeder;
use Livewire\Livewire;
use Tests\AdventureWorksTestCase;

class QueryLabTest extends AdventureWorksTestCase
{
    public function test_every_catalog_query_runs_or_fails_as_declared(): void
    {
        $this->actingAs(User::role('admin')->first() ?? tap(User::factory()->create())->assignRole('admin'));

        foreach (QueryCatalog::all() as $key => $q) {
            $r = Livewire::test(Playground::class)->set('query', $key)->call('run', 1)->get('result');
            if ($q['error'] ?? false) {
                $this->assertNotNull($r['error'], "$key should fail");
            } else {
                $this->assertNull($r['error'], "$key failed: ".json_encode($r['error']));
                $this->assertGreaterThan(0, $r['median'], $key);
            }
        }
    }

    public function test_timing_breakdown_has_one_bar_per_run(): void
    {
        Livewire::test(Playground::class)->set('query', 'products20')->call('run', 10)
            ->assertSee('Timing breakdown per run')->assertSee('Run 10')
            ->assertSet('result.runs', fn ($runs) => count($runs) === 10 && $runs[0]['sql'] <= $runs[0]['total']);
    }

    public function test_estimated_plan_is_shown_without_running_the_query(): void
    {
        $t = Livewire::test(Playground::class)->set('query', 'product_pk')->call('showPlan', 'estimated')
            ->assertSee('Clustered Index Seek')->assertSee('Query plan (estimated)');
        $plan = $t->get('plan');
        $this->assertFalse($plan['ran']);
        $this->assertNull($plan['ops'][0]['actual_rows']);
        $this->assertGreaterThan(0, $plan['cost']);
    }

    public function test_actual_plan_has_real_row_counts_and_flags_a_scan(): void
    {
        $plan = Livewire::test(Playground::class)->set('query', 'page_deep')->call('showPlan', 'actual')->get('plan');
        $scan = collect($plan['ops'])->first(fn ($o) => str_contains($o['physical'], 'Scan'));
        $this->assertNotNull($scan, 'OFFSET 30000 must scan');
        $this->assertSame(30025, $scan['actual_rows']);
        $this->assertNotEmpty($plan['hints']);
    }

    public function test_keyset_plan_seeks_where_offset_scans(): void
    {
        $physical = fn ($key) => collect(Livewire::test(Playground::class)->set('query', $key)->call('showPlan', 'estimated')->get('plan')['ops'])->pluck('physical')->implode(',');
        $this->assertStringContainsString('Index Scan', $physical('page_deep'));
        $this->assertStringContainsString('Index Seek', $physical('page_keyset'));
    }

    public function test_actual_plan_of_a_write_is_rolled_back(): void
    {
        $count = fn () => \Illuminate\Support\Facades\DB::connection('adventureworks_full')->table('lab.LoadWrites')->where('payload', 'query-lab demo row')->count();
        $before = $count();
        Livewire::test(Playground::class)->set('query', 'write_one')->call('showPlan', 'actual')->assertSee('Clustered Index Insert');
        $this->assertSame($before, $count());
    }

    public function test_plan_view_handles_scenarios_and_errors(): void
    {
        Livewire::test(Playground::class)->set('query', 'dl')->call('showPlan', 'estimated')->assertSee('no single plan');
        Livewire::test(Playground::class)->set('query', 'err_object')->call('showPlan', 'estimated')->assertSee('Invalid object name');
    }

    public function test_viewer_cannot_open_the_lab(): void
    {
        $viewer = User::factory()->create()->assignRole('viewer');
        $this->actingAs($viewer)->get('/lab')->assertForbidden();
    }
}
