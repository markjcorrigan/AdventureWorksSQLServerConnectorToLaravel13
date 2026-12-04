<?php

namespace Tests\Feature;

use App\Lab\CsvExport;
use App\Livewire\Lab\Playground;
use Livewire\Livewire;
use Tests\AdventureWorksTestCase;

class CsvExportTest extends AdventureWorksTestCase
{
    private function csv(iterable $rows): string
    {
        $h = fopen('php://memory', 'w+');
        CsvExport::write($rows, $h);
        rewind($h);

        return stream_get_contents($h);
    }

    public function test_cells_are_quoted_and_start_with_a_utf8_bom(): void
    {
        $out = $this->csv([['name' => 'Zoë "Z" Smith, Jr', 'n' => 1.5, 'gone' => null, 'when' => new \DateTime('2026-01-02 03:04:05.678')]]);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $out);
        $this->assertSame("name,n,gone,when\r\n\"Zoë \"\"Z\"\" Smith, Jr\",1.5,,\"2026-01-02 03:04:05.678\"\r\n", substr($out, 3));
    }

    public function test_formula_cells_are_defused_but_numbers_are_not(): void
    {
        $this->assertSame("'=1+1", CsvExport::cell('=1+1'));
        $this->assertSame("'@SUM(A1)", CsvExport::cell('@SUM(A1)'));
        $this->assertSame("'-cmd|' /C calc'!A0", CsvExport::cell("-cmd|' /C calc'!A0"));
        $this->assertSame('-12.50', CsvExport::cell('-12.50'), 'a real negative number stays a number');
        $this->assertSame('', CsvExport::cell(null));
    }

    public function test_rows_are_capped(): void
    {
        $gen = (function () {
            for ($i = 0; $i < CsvExport::MAX_ROWS + 10; $i++) {
                yield ['i' => $i];
            }
        })();
        $h = fopen('php://memory', 'w+');
        $this->assertSame(CsvExport::MAX_ROWS, CsvExport::write($gen, $h));
    }

    public function test_the_page_downloads_the_full_result_not_just_the_25_shown(): void
    {
        $t = Livewire::test(Playground::class)->set('query', 'big_result')->call('run', 1)->assertSee('Download CSV (20,000 rows)');
        $this->assertCount(25, $t->get('result')['rows']);

        $t->call('exportCsv')->assertFileDownloaded(null);
    }

    public function test_small_result_downloads_the_exact_content(): void
    {
        Livewire::test(Playground::class)->set('query', 'unicode')->call('run', 1)
            ->call('exportCsv')
            ->assertFileDownloaded(content: "\xEF\xBB\xBF"."sent,length\r\n\"Zoë café ñandú 東京 😀\",20\r\n"); // SQL Server LEN counts UTF-16 units, so the emoji counts twice
    }

    public function test_no_button_for_empty_or_failed_results_and_nothing_to_export(): void
    {
        Livewire::test(Playground::class)->set('query', 'empty')->call('run', 1)->assertDontSee('Download CSV');
        $t = Livewire::test(Playground::class)->set('query', 'err_div')->call('run', 1)->assertDontSee('Download CSV');
        $t->call('exportCsv')->assertNoFileDownloaded();
    }

    public function test_viewer_cannot_export(): void
    {
        $t = Livewire::test(Playground::class)->set('query', 'products20')->call('run', 1);
        $this->actingAs($this->userWithRole('viewer'));
        $t->call('exportCsv')->assertForbidden(); // the action checks the permission itself, not just the page
        Livewire::test(Playground::class)->assertForbidden();
        $this->assertSame(403, $this->get('/lab')->status());
    }
}
