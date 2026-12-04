<?php

namespace Tests\Feature;

use App\Livewire\Lab\Playground;
use App\Livewire\Lab\SlowLog;
use Lab\SqlsrvConnector\SlowQueryStore;
use Livewire\Livewire;
use Tests\AdventureWorksTestCase;

class SlowQueryLogTest extends AdventureWorksTestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = sys_get_temp_dir().DIRECTORY_SEPARATOR.'slowlog-test-'.bin2hex(random_bytes(4)).'.jsonl';
        config(['sqlsrv-connector.slow_log.file' => $this->file, 'sqlsrv-connector.slow_log.enabled' => true, 'sqlsrv-connector.slow_log.threshold_ms' => 500]);
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    public function test_records_newest_first_and_filters_by_duration(): void
    {
        SlowQueryStore::record('adventureworks', 'SELECT 1', [], 30.0, '/a');
        SlowQueryStore::record('adventureworks', 'SELECT 2', ['x'], 700.5, '/b');

        $rows = SlowQueryStore::recent();
        $this->assertSame(['SELECT 2', 'SELECT 1'], array_column($rows, 'sql'));
        $this->assertSame('["x"]', $rows[0]['bindings']);
        $this->assertSame(['SELECT 2'], array_column(SlowQueryStore::recent(50, 100), 'sql'));

        SlowQueryStore::clear();
        $this->assertSame([], SlowQueryStore::recent());
    }

    public function test_file_is_trimmed_to_its_newest_half_when_too_big(): void
    {
        config(['sqlsrv-connector.slow_log.max_kb' => 2]);
        for ($i = 1; $i <= 40; $i++) {
            SlowQueryStore::record('c', "SELECT $i /* ".str_repeat('x', 100).' */', [], 1.0);
        }
        $this->assertLessThanOrEqual(2 * 1024, filesize($this->file));
        $this->assertStringContainsString('SELECT 40 ', SlowQueryStore::recent(1)[0]['sql'], 'newest entry kept');
        $this->assertNotEmpty(SlowQueryStore::recent());
    }

    public function test_real_slow_statement_from_the_lab_page_is_logged_and_shown(): void
    {
        SlowQueryStore::register();

        Livewire::test(Playground::class)->set('query', 'slow_1s')->call('run', 1)->assertDispatched('query-ran');

        $rows = SlowQueryStore::recent();
        $this->assertNotEmpty($rows, 'the 1 second WAITFOR is above the 500 ms threshold');
        $this->assertGreaterThanOrEqual(1000, $rows[0]['ms']);
        $this->assertStringContainsString('WAITFOR', $rows[0]['sql']);

        Livewire::test(SlowLog::class)->assertSee('WAITFOR')->set('minMs', 5000)->assertDontSee('WAITFOR')
            ->set('minMs', 0)->call('clear')->assertSee('Nothing logged yet');
    }

    public function test_viewer_cannot_use_the_log_component(): void
    {
        $this->actingAs($this->userWithRole('viewer'));
        Livewire::test(SlowLog::class)->assertForbidden();
    }
}
