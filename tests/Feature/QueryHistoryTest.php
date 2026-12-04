<?php

namespace Tests\Feature;

use App\Livewire\Lab\History;
use App\Livewire\Lab\Playground;
use App\Models\LabRun;
use Livewire\Livewire;
use Tests\AdventureWorksTestCase;

class QueryHistoryTest extends AdventureWorksTestCase
{
    public function test_every_run_plan_and_failure_is_recorded(): void
    {
        Livewire::test(Playground::class)->set('query', 'products20')->call('run', 10)->assertDispatched('query-ran');
        Livewire::test(Playground::class)->set('query', 'err_div')->call('run', 1);
        Livewire::test(Playground::class)->set('query', 'product_pk')->call('showPlan', 'estimated');
        Livewire::test(Playground::class)->set('query', 'dl')->call('showPlan', 'estimated'); // unsupported: not recorded

        $runs = LabRun::orderBy('id')->get();
        $this->assertSame(['products20', 'err_div', 'product_pk'], $runs->pluck('query_key')->all());
        $this->assertSame(['run', 'run', 'estimated'], $runs->pluck('kind')->all());
        $this->assertSame(10, $runs[0]->times);
        $this->assertNotNull($runs[0]->p95_ms);
        $this->assertTrue($runs[1]->ok, 'a failure the query expects is not a failed run');
        $this->assertNotNull($runs[1]->error);
        $this->assertNotNull($runs[2]->plan_cost);
        $this->assertNotNull($runs[0]->user_id);
    }

    public function test_history_panel_filters_shows_change_and_reruns(): void
    {
        LabRun::create(['query_key' => 'ping', 'label' => 'Ping', 'connection' => 'adventureworks', 'median_ms' => 10, 'kind' => 'run']);
        LabRun::create(['query_key' => 'ping', 'label' => 'Ping', 'connection' => 'adventureworks', 'median_ms' => 30, 'kind' => 'run']);
        LabRun::create(['query_key' => 'err_object', 'label' => 'Bad table', 'connection' => 'adventureworks', 'ok' => false, 'error' => 'Invalid object name', 'kind' => 'run']);

        $t = Livewire::test(History::class)->assertSee('+200%')->assertSee('Bad table');
        $t->set('show', 'failed')->assertSee('Invalid object name')->assertDontSee('+200%');
        $t->set('show', 'all')->set('only', 'ping')->assertDontSee('Invalid object name');

        $t->call('rerun', 'ping')->assertDispatched('rerun-query', key: 'ping');
        Livewire::test(Playground::class)->call('rerun', 'ping');
        $this->assertSame(3, LabRun::where('query_key', 'ping')->count(), 're-run is recorded too');

        $t->call('clear');
        $this->assertSame(0, LabRun::count());
    }

    public function test_only_the_newest_500_are_kept(): void
    {
        for ($i = 0; $i < LabRun::KEEP + 5; $i++) {
            LabRun::record(['query_key' => 'ping', 'label' => 'Ping', 'connection' => 'x', 'kind' => 'run']);
        }
        $this->assertSame(LabRun::KEEP, LabRun::count());
    }

    public function test_viewer_cannot_use_the_history(): void
    {
        $this->actingAs($this->userWithRole('viewer'));
        Livewire::test(History::class)->assertForbidden();
    }
}
