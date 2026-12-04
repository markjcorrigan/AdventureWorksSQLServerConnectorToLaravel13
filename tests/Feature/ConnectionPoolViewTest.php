<?php

namespace Tests\Feature;

use App\Livewire\Lab\Pool;
use Livewire\Livewire;
use Tests\AdventureWorksTestCase;

class ConnectionPoolViewTest extends AdventureWorksTestCase
{
    public function test_lists_sessions_of_the_lab_logins_including_its_own(): void
    {
        $t = Livewire::test(Pool::class)->assertSee('Sessions on the server')->assertSee('laravel_user')->assertSee('this page');
        $this->assertStringNotContainsString('Only this page', $t->html(), 'VIEW SERVER STATE must be granted to laravel_user');
    }

    public function test_pool_experiment_reuses_sessions_and_pooling_off_does_not(): void
    {
        $e = Livewire::test(Pool::class)->call('runExperiment')->assertSee('sessions reused')->get('experiment');

        $this->assertArrayNotHasKey('error', $e);
        $this->assertSame(5, $e['a']['alive_after'], 'released pooled sessions stay open on the server');
        $this->assertSame(5, $e['b']['reused'], 'reopening takes the same sessions back from the pool');
        $this->assertLessThan($e['a']['avg_ms'], $e['b']['avg_ms'], 'a reused session skips the login');
        $this->assertSame(0, $e['c']['reused']);
        $this->assertSame(0, $e['c']['alive_after'], 'with pooling off the session closes on release');
    }

    public function test_viewer_cannot_use_the_pool_view(): void
    {
        $this->actingAs($this->userWithRole('viewer'));
        Livewire::test(Pool::class)->assertForbidden();
    }
}
