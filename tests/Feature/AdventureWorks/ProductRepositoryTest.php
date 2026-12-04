<?php

namespace Tests\Feature\AdventureWorks;

use App\Models\AdventureWorks\Product;
use App\Repositories\ProductRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\AdventureWorksTestCase;

class ProductRepositoryTest extends AdventureWorksTestCase
{
    private function repo(): ProductRepository
    {
        return app(ProductRepository::class);
    }

    public static function literalSearches(): array
    {
        return [
            'percent' => ['100%', 'EDGE-001'],
            'underscore' => ['under_score', 'EDGE-002'],
            'bracket' => ['[bracket]', 'EDGE-003'],
            'apostrophe' => ["O'Brien", 'EDGE-004'],
            'unicode' => ["\u{65E5}\u{672C}\u{8A9E}", 'EDGE-005'],
            'backslash' => ['Back\\slash', 'EDGE-010'],
        ];
    }

    #[Test]
    #[DataProvider('literalSearches')]
    public function special_characters_in_search_are_literal(string $term, string $expectedNumber): void
    {
        $found = $this->repo()->paginate($term, '', 'asc', 50);
        $this->assertSame(1, $found->total(), "search '{$term}'");
        $this->assertSame($expectedNumber, $found->items()[0]->ProductNumber);
    }

    public static function wildcardOnlySearches(): array
    {
        return [['%'], ['_'], ['['], ['[a-z]'], ['%%'], ['\\']];
    }

    #[Test]
    #[DataProvider('wildcardOnlySearches')]
    public function a_bare_wildcard_does_not_match_everything(string $term): void
    {
        $total = $this->repo()->paginate($term, '', 'asc', 50)->total();
        $this->assertLessThan(Product::count(), $total, "search '{$term}' matched {$total}");
    }

    #[Test]
    public function search_is_case_insensitive_and_covers_number_and_colour(): void
    {
        $a = $this->repo()->paginate('mountain', '', 'asc', 15)->total();
        $this->assertGreaterThan(0, $a);
        $this->assertSame($a, $this->repo()->paginate('MOUNTAIN', '', 'asc', 15)->total());
        $this->assertSame(1, $this->repo()->paginate('edge-008', '', 'asc', 15)->total());
        $this->assertGreaterThan(3, $this->repo()->paginate('Red', '', 'asc', 50)->total());
    }

    #[Test]
    public function paging_covers_every_row_exactly_once_even_when_sorting_by_a_tied_column(): void
    {
        $total = Product::count();
        foreach (['Color', 'Size', 'ListPrice', 'Name'] as $col) {
            $seen = [];
            $page = 1;
            do {
                // paginate() reads the current page from the resolver; point it at $page.
                \Illuminate\Pagination\Paginator::currentPageResolver(fn () => $page);
                $p = $this->repo()->paginate('', $col, 'asc', 40);
                array_push($seen, ...array_map(fn ($m) => $m->ProductID, $p->items()));
                $last = $p->lastPage();
                $page++;
            } while ($page <= $last);
            $this->assertCount($total, $seen, "sort by {$col}: rows seen");
            $this->assertCount($total, array_unique($seen), "sort by {$col}: duplicates");
        }
    }

    #[Test]
    public function unknown_sort_columns_fall_back_to_the_key_instead_of_reaching_sql(): void
    {
        $p = $this->repo()->paginate('', 'Name; DROP TABLE x', 'sideways', 5);
        $ids = array_map(fn ($m) => $m->ProductID, $p->items());
        $sorted = $ids;
        sort($sorted);
        $this->assertSame($sorted, $ids);
    }

    #[Test]
    public function descending_order_is_honoured_and_nulls_sort_first_ascending(): void
    {
        $desc = $this->repo()->paginate('EDGE', 'ListPrice', 'desc', 50)->items();
        $this->assertSame('EDGE-008', $desc[0]->ProductNumber);
        $asc = $this->repo()->paginate('EDGE', 'Color', 'asc', 50)->items();
        $this->assertNull($asc[0]->Color, 'SQL Server sorts NULL first ascending');
    }

    #[Test]
    public function category_filter_narrows_results(): void
    {
        $cat = \App\Models\AdventureWorks\ProductCategory::where('Name', 'EDGE Parent')->value('ProductCategoryID');
        $p = $this->repo()->paginate('', '', 'asc', 50, ['category' => $cat]);
        $this->assertSame(10, $p->total());
        $this->assertSame(0, $this->repo()->paginate('', '', 'asc', 50, ['category' => (int) \App\Models\AdventureWorks\ProductCategory::where('Name', 'EDGE Empty')->value('ProductCategoryID')])->total());
    }

    #[Test]
    public function boundary_values_round_trip(): void
    {
        $max = Product::where('ProductNumber', 'EDGE-006')->first();
        $this->assertSame(50, mb_strlen($max->Name));
        $pricey = Product::where('ProductNumber', 'EDGE-008')->first();
        $this->assertSame('999999999.99', $pricey->ListPrice);
        $free = Product::where('ProductNumber', 'EDGE-007')->first();
        $this->assertSame('0.00', $free->ListPrice);
        $this->assertNull(Product::where('ProductNumber', 'EDGE-011')->first()->category);
        $this->assertNotNull(Product::where('ProductNumber', 'EDGE-009')->first()->DiscontinuedDate);
    }

    #[Test]
    public function the_thumbnail_blob_is_not_serialised(): void
    {
        $this->assertArrayNotHasKey('ThumbNailPhoto', Product::first()->toArray());
    }
}
