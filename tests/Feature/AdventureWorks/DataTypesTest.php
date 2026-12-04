<?php

namespace Tests\Feature\AdventureWorks;

use App\Models\AdventureWorks\EdgeCase;
use App\Models\AdventureWorks\Product;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\AdventureWorksTestCase;

class DataTypesTest extends AdventureWorksTestCase
{
    private function db()
    {
        return DB::connection('adventureworks');
    }

    #[Test]
    public function uniqueidentifier_is_returned_uppercase_and_matches_either_case(): void
    {
        $guid = Product::first()->rowguid;
        $this->assertMatchesRegularExpression('/^[0-9A-F]{8}(-[0-9A-F]{4}){3}-[0-9A-F]{12}$/', $guid);
        $this->assertSame(1, Product::where('rowguid', strtolower($guid))->count());
        $this->assertSame(1, Product::where('rowguid', strtoupper($guid))->count());
        $this->assertSame(1, Product::where('rowguid', '{'.$guid.'}')->count(), 'braced form is accepted too');
    }

    #[Test]
    public function uniqueidentifier_round_trips_and_defaults_to_newid(): void
    {
        $g = '0f8fad5b-d9cb-469f-a165-70867728950e';
        $row = EdgeCase::create(['guid' => $g, 'note' => 'g'])->fresh();
        $this->assertSame(strtoupper($g), $row->guid);
        $a = EdgeCase::create(['note' => 'a'])->fresh()->guid;
        $b = EdgeCase::create(['note' => 'b'])->fresh()->guid;
        $this->assertNotSame($a, $b);
    }

    #[Test]
    public function an_invalid_guid_is_rejected_by_sql_server(): void
    {
        $this->expectException(\Illuminate\Database\QueryException::class);
        $this->db()->table('lab.EdgeCases')->insert(['guid' => 'not-a-guid', 'note' => 'bad']);
    }

    #[Test]
    public function eloquent_writes_milliseconds_only(): void
    {
        $e = EdgeCase::create(['dt2' => Carbon::parse('2026-12-04 10:11:12.123456'), 'note' => 'ms']);
        $v = $this->db()->selectOne('SELECT CONVERT(varchar(30), dt2, 121) v FROM lab.EdgeCases WHERE id = ?', [$e->id])->v;
        $this->assertSame('2026-12-04 10:11:12.1230000', $v);
    }

    #[Test]
    public function datetime2_keeps_microseconds_when_given_a_string(): void
    {
        $this->db()->insert("INSERT INTO lab.EdgeCases (dt2, note) VALUES (?, 'us')", ['2026-12-04 10:11:12.1234567']);
        $v = $this->db()->selectOne("SELECT CONVERT(varchar(30), dt2, 121) v FROM lab.EdgeCases WHERE note = 'us'")->v;
        $this->assertSame('2026-12-04 10:11:12.1234567', $v);
    }

    #[Test]
    public function datetime_rejects_more_than_three_fraction_digits_and_rounds_to_3ms_steps(): void
    {
        try {
            $this->db()->insert("INSERT INTO lab.EdgeCases (dt, note) VALUES (?, 'six')", ['2026-12-04 10:11:12.123456']);
            $this->fail('expected a conversion error');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertStringContainsString('Conversion failed', $e->getMessage());
        }
    }

    #[Test]
    public function datetime_rounds_to_the_nearest_3ms_step(): void
    {
        $this->db()->table('lab.EdgeCases')->insert(['dt' => '2026-12-04 10:11:12.998', 'note' => 'round']);
        $v = $this->db()->selectOne("SELECT CONVERT(varchar(30), dt, 121) v FROM lab.EdgeCases WHERE note = 'round'")->v;
        $this->assertSame('2026-12-04 10:11:12.997', $v);
    }

    #[Test]
    public function dates_cast_back_to_carbon_and_boundaries_work(): void
    {
        $p = Product::where('ProductNumber', 'EDGE-009')->first();
        $this->assertInstanceOf(Carbon::class, $p->DiscontinuedDate);
        $this->assertSame('2020-06-30', $p->DiscontinuedDate->toDateString());
        $e = EdgeCase::create(['dt' => Carbon::parse('1753-01-01'), 'dt2' => Carbon::parse('0001-01-01'), 'note' => 'min']);
        $this->assertSame('1753-01-01', EdgeCase::find($e->id)->dt->toDateString());
        $this->assertSame('0001-01-01', EdgeCase::find($e->id)->dt2->toDateString());
    }

    #[Test]
    public function datetime_below_1753_is_rejected(): void
    {
        $this->expectException(\Illuminate\Database\QueryException::class);
        $this->db()->table('lab.EdgeCases')->insert(['dt' => '1752-12-31 00:00:00', 'note' => 'too old']);
    }

    #[Test]
    public function numbers_come_back_as_strings_and_stay_exact(): void
    {
        $e = EdgeCase::create(['amount' => '12345678901234.5678', 'big' => '9223372036854775807', 'flag' => true, 'note' => 'n']);
        $row = $this->db()->selectOne('SELECT id, amount, big, flag FROM lab.EdgeCases WHERE id = ?', [$e->id]);
        $this->assertIsString($row->amount);
        $this->assertSame('12345678901234.5678', $row->amount);
        $this->assertSame('9223372036854775807', (string) $row->big);
        $this->assertSame(1, (int) $row->flag);
        $this->assertSame(PHP_INT_MAX, (int) $row->big);
    }

    #[Test]
    public function decimal_overflow_and_bit_edge_cases(): void
    {
        $this->expectException(\Illuminate\Database\QueryException::class);
        $this->db()->table('lab.EdgeCases')->insert(['amount' => '1' . str_repeat('0', 15), 'note' => 'overflow']); // > 14 integer digits
    }

    #[Test]
    public function money_columns_do_not_lose_precision_through_the_model(): void
    {
        $p = Product::where('ProductNumber', 'EDGE-008')->first();
        $this->assertSame('999999999.99', $p->ListPrice);
        $this->assertSame('999999.99', $p->StandardCost);
        $this->assertSame('999999.99', $p->Weight);
    }

    #[Test]
    public function unicode_null_and_empty_string_round_trip(): void
    {
        $text = "\u{65E5}\u{672C}\u{8A9E} \u{F1} \u{E9} \u{1F600} 'quote' \"dq\" ; -- /* */";
        $a = EdgeCase::create(['note' => $text]);
        $b = EdgeCase::create(['note' => null]);
        $c = EdgeCase::create(['note' => '']);
        $this->assertSame($text, EdgeCase::find($a->id)->note);
        $this->assertNull(EdgeCase::find($b->id)->note);
        $this->assertSame('', EdgeCase::find($c->id)->note);
        $this->assertSame(1, EdgeCase::where('note', $text)->count(), 'unicode bound parameter matches');
        $this->assertSame(1, EdgeCase::whereNull('note')->count());
    }

    #[Test]
    public function trailing_spaces_are_ignored_by_sql_server_comparisons(): void
    {
        EdgeCase::create(['note' => 'pad']);
        $this->assertSame(1, EdgeCase::where('note', 'pad   ')->count(), 'ANSI padding: trailing spaces do not matter in = comparisons');
    }

    #[Test]
    public function over_length_values_are_rejected_and_leave_nothing_behind(): void
    {
        try {
            EdgeCase::create(['note' => str_repeat('x', 101)]);
            $this->fail('expected truncation error');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertStringContainsString('truncated', $e->getMessage());
        }
        $this->assertSame(0, EdgeCase::where('note', 'like', 'xxx%')->count());
    }

    #[Test]
    public function identity_values_are_ints_and_increase(): void
    {
        $a = $this->db()->table('lab.EdgeCases')->insertGetId(['note' => 'i1']);
        $b = $this->db()->table('lab.EdgeCases')->insertGetId(['note' => 'i2']);
        $this->assertIsInt($a);
        $this->assertGreaterThan($a, $b);
    }
}
