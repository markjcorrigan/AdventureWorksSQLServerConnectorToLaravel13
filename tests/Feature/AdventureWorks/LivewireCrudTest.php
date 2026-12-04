<?php

namespace Tests\Feature\AdventureWorks;

use App\Livewire\Categories;
use App\Livewire\Customers;
use App\Livewire\Orders;
use App\Livewire\Products;
use App\Models\AdventureWorks\Customer;
use App\Models\AdventureWorks\Product;
use App\Models\AdventureWorks\ProductCategory;
use App\Models\AdventureWorks\SalesOrderDetail;
use App\Models\AdventureWorks\SalesOrderHeader;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\AdventureWorksTestCase;

class LivewireCrudTest extends AdventureWorksTestCase
{
    private function fillProduct($t, array $over = [])
    {
        $d = array_merge(['Name' => 'QA Widget', 'ProductNumber' => 'QA-0001', 'StandardCost' => '10', 'ListPrice' => '19.99', 'SellStartDate' => '2026-01-01'], $over);
        foreach ($d as $k => $v) {
            $t->set($k, $v);
        }

        return $t;
    }

    // ---- pages -----------------------------------------------------------------------

    #[Test]
    public function every_page_renders_with_rows(): void
    {
        foreach (['/products', '/categories', '/customers', '/orders'] as $url) {
            $this->get($url)->assertOk()->assertSee('AdventureWorksLT_Test');
        }
        $this->get('/')->assertRedirect('/products');
    }

    #[Test]
    public function products_page_shows_seeded_oddities_correctly(): void
    {
        Livewire::test(Products\Index::class)->set('search', 'EDGE')
            ->assertSee('EDGE 100% Cotton Sock')
            ->assertSee('EDGE [bracket] Helmet')
            ->assertSee("EDGE O'Brien's Pump")      // escaped by Blade, shown as an apostrophe
            ->assertSee("\u{65E5}\u{672C}\u{8A9E}")
            ->assertSee('999,999,999.99')
            ->assertSee('discontinued')
            ->assertSee('EDGE Uncategorised');
    }

    #[Test]
    public function search_and_sort_state_work_and_paging_resets(): void
    {
        $t = Livewire::test(Products\Index::class)->call('nextPage')->set('search', 'Mountain');
        $this->assertSame(1, $t->viewData('rows')->currentPage());
        $t->call('sortBy', 'ListPrice')->assertSet('direction', 'asc')->call('sortBy', 'ListPrice')->assertSet('direction', 'desc');
        $prices = array_map(fn ($p) => (float) $p->ListPrice, $t->viewData('rows')->items());
        $sorted = $prices;
        rsort($sorted);
        $this->assertSame($sorted, $prices);
    }

    #[Test]
    public function next_and_previous_page_move_through_results(): void
    {
        $t = Livewire::test(Products\Index::class);
        $first = array_map(fn ($p) => $p->ProductID, $t->viewData('rows')->items());
        $t->call('nextPage');
        $second = array_map(fn ($p) => $p->ProductID, $t->viewData('rows')->items());
        $this->assertEmpty(array_intersect($first, $second));
        $t->call('previousPage');
        $this->assertSame($first, array_map(fn ($p) => $p->ProductID, $t->viewData('rows')->items()));
    }

    // ---- products ---------------------------------------------------------------------

    #[Test]
    public function product_validation_rejects_bad_input(): void
    {
        $t = Livewire::test(Products\Index::class)->call('create')->call('save');
        $t->assertHasErrors(['Name', 'ProductNumber', 'StandardCost', 'ListPrice']);

        $cases = [
            ['Name' => str_repeat('x', 51)],
            ['ProductNumber' => str_repeat('x', 26)],
            ['ProductNumber' => 'EDGE-001'],                    // duplicate of a seeded row
            ['ListPrice' => '-1'],
            ['ListPrice' => 'abc'],
            ['StandardCost' => '1e3x'],
            ['Color' => str_repeat('c', 16)],
            ['Size' => 'XXXXXX'],
            ['ProductCategoryID' => '99999'],                   // no such category
            ['SellStartDate' => 'not a date'],
            ['SellEndDate' => '2025-01-01'],                    // before SellStartDate (2026-01-01)
        ];
        foreach ($cases as $over) {
            $t = Livewire::test(Products\Index::class)->call('create');
            $this->fillProduct($t, $over)->call('save');
            $t->assertHasErrors(array_keys($over));
        }
        $this->assertSame(0, Product::where('ProductNumber', 'QA-0001')->count());
    }

    #[Test]
    public function product_create_edit_delete(): void
    {
        $cat = ProductCategory::where('Name', 'EDGE Parent')->value('ProductCategoryID');
        $t = Livewire::test(Products\Index::class)->call('create');
        $this->fillProduct($t, ['ProductCategoryID' => (string) $cat, 'Color' => 'Teal', 'Weight' => '1.25'])->call('save')->assertHasNoErrors();

        $p = Product::where('ProductNumber', 'QA-0001')->firstOrFail();
        $this->assertSame('19.99', $p->ListPrice);
        $this->assertSame('Teal', $p->Color);
        $this->assertSame((int) $cat, (int) $p->ProductCategoryID);
        $this->assertNotNull($p->ModifiedDate);

        Livewire::test(Products\Index::class)->call('edit', $p->ProductID)
            ->assertSet('Name', 'QA Widget')->assertSet('ListPrice', '19.99')
            ->set('ListPrice', '25.5')->set('Color', '')->call('save')->assertHasNoErrors();
        $p->refresh();
        $this->assertSame('25.50', $p->ListPrice);
        $this->assertNull($p->Color, 'blank input is stored as NULL');

        // saving an unchanged product number on edit must not trip the unique rule
        Livewire::test(Products\Index::class)->call('edit', $p->ProductID)->call('save')->assertHasNoErrors();

        Livewire::test(Products\Index::class)->call('delete', $p->ProductID)->assertSet('error', '');
        $this->assertNull(Product::find($p->ProductID));
    }

    #[Test]
    public function product_at_maximum_lengths_is_accepted(): void
    {
        $t = Livewire::test(Products\Index::class)->call('create');
        $this->fillProduct($t, ['Name' => str_repeat('N', 50), 'ProductNumber' => str_repeat('P', 25), 'Color' => str_repeat('c', 15), 'Size' => 'XXXXX'])
            ->call('save')->assertHasNoErrors();
        $this->assertSame(1, Product::where('ProductNumber', str_repeat('P', 25))->count());
    }

    #[Test]
    public function editing_a_missing_product_reports_instead_of_crashing(): void
    {
        Livewire::test(Products\Index::class)->call('edit', 99999999)->assertSet('showForm', false)->assertSee('no longer exists');
    }

    #[Test]
    public function deleting_a_product_that_is_on_an_order_is_refused_with_a_clear_message(): void
    {
        $used = SalesOrderDetail::value('ProductID');
        Livewire::test(Products\Index::class)->call('delete', $used)->assertSee('still reference this one');
        $this->assertNotNull(Product::find($used));
    }

    #[Test]
    public function creating_a_product_in_the_filtered_category_shows_up_in_the_filter(): void
    {
        $cat = ProductCategory::where('Name', 'EDGE Empty')->value('ProductCategoryID');
        $t = Livewire::test(Products\Index::class)->call('create');
        $this->fillProduct($t, ['ProductCategoryID' => (string) $cat])->call('save');
        $t->set('categoryFilter', (string) $cat);
        $this->assertSame(1, $t->viewData('rows')->total());
    }

    // ---- categories ---------------------------------------------------------------------

    #[Test]
    public function category_rules_and_hierarchy(): void
    {
        Livewire::test(Categories\Index::class)->call('create')->call('save')->assertHasErrors(['Name']);
        Livewire::test(Categories\Index::class)->call('create')->set('Name', str_repeat('n', 51))->call('save')->assertHasErrors(['Name']);

        $parent = ProductCategory::where('Name', 'EDGE Parent')->value('ProductCategoryID');
        Livewire::test(Categories\Index::class)->call('create')->set('Name', 'QA Cat')->set('ParentProductCategoryID', (string) $parent)->call('save')->assertHasNoErrors();
        $c = ProductCategory::where('Name', 'QA Cat')->firstOrFail();
        $this->assertSame((int) $parent, (int) $c->ParentProductCategoryID);

        // a category cannot be its own parent
        Livewire::test(Categories\Index::class)->call('edit', $c->ProductCategoryID)->set('ParentProductCategoryID', (string) $c->ProductCategoryID)->call('save')->assertHasErrors(['ParentProductCategoryID']);

        Livewire::test(Categories\Index::class)->call('delete', $c->ProductCategoryID)->assertSet('error', '');
        $this->assertNull(ProductCategory::find($c->ProductCategoryID));
    }

    #[Test]
    public function category_with_products_or_children_cannot_be_deleted(): void
    {
        $parent = ProductCategory::where('Name', 'EDGE Parent')->value('ProductCategoryID');
        Livewire::test(Categories\Index::class)->call('delete', $parent)->assertSee('still reference this one');
        $this->assertNotNull(ProductCategory::find($parent));
    }

    #[Test]
    public function an_empty_category_can_be_deleted(): void
    {
        $empty = ProductCategory::where('Name', 'EDGE Empty')->value('ProductCategoryID');
        Livewire::test(Categories\Index::class)->call('delete', $empty)->assertSet('error', '')->assertSee('Deleted record');
        $this->assertNull(ProductCategory::find($empty));
    }

    // ---- customers -----------------------------------------------------------------------

    #[Test]
    public function customer_validation_create_edit_delete(): void
    {
        Livewire::test(Customers\Index::class)->call('create')->call('save')->assertHasErrors(['FirstName', 'LastName']);
        Livewire::test(Customers\Index::class)->call('create')->set('FirstName', 'A')->set('LastName', 'B')->set('EmailAddress', 'not-an-email')->call('save')->assertHasErrors(['EmailAddress']);
        Livewire::test(Customers\Index::class)->call('create')->set('FirstName', str_repeat('f', 51))->set('LastName', 'B')->call('save')->assertHasErrors(['FirstName']);

        Livewire::test(Customers\Index::class)->call('create')
            ->set('FirstName', "Zo\u{EB}")->set('LastName', "O'Neil-QA")->set('CompanyName', 'QA Co')->set('EmailAddress', 'qa@example.test')->call('save')->assertHasNoErrors();
        $c = Customer::where('LastName', "O'Neil-QA")->firstOrFail();
        $this->assertSame("Zo\u{EB}", $c->FirstName);
        $this->assertSame("Zo\u{EB} O'Neil-QA", $c->full_name);
        $this->assertSame('n/a', $c->makeVisible('PasswordHash')->PasswordHash);

        Livewire::test(Customers\Index::class)->call('edit', $c->CustomerID)->assertSet('CompanyName', 'QA Co')->set('Phone', '555-0199')->call('save')->assertHasNoErrors();
        $this->assertSame('555-0199', $c->refresh()->Phone);

        Livewire::test(Customers\Index::class)->call('delete', $c->CustomerID)->assertSet('error', '');
        $this->assertNull(Customer::find($c->CustomerID));
    }

    #[Test]
    public function customer_with_orders_cannot_be_deleted(): void
    {
        $id = SalesOrderHeader::value('CustomerID');
        Livewire::test(Customers\Index::class)->call('delete', $id)->assertSee('still reference this one');
        $this->assertNotNull(Customer::find($id));
    }

    #[Test]
    public function customers_with_nulls_and_maximum_lengths_display_and_edit(): void
    {
        Livewire::test(Customers\Index::class)->set('search', 'Everywhere')->assertSee('EDGE Nulls');
        $long = Customer::where('LastName', str_repeat('L', 50))->firstOrFail();
        Livewire::test(Customers\Index::class)->call('edit', $long->CustomerID)->call('save')->assertHasNoErrors();
        $nulls = Customer::where('LastName', 'Everywhere')->firstOrFail();
        Livewire::test(Customers\Index::class)->call('edit', $nulls->CustomerID)->assertSet('CompanyName', '')->call('save')->assertHasNoErrors();
        $this->assertNull($nulls->refresh()->CompanyName);
    }

    // ---- orders (read-only) -----------------------------------------------------------------

    #[Test]
    public function orders_list_and_open_close_a_detail_panel(): void
    {
        $id = SalesOrderHeader::orderBy('SalesOrderID')->value('SalesOrderID');
        $t = Livewire::test(Orders\Index::class)->assertSee('read-only');
        $t->call('view', $id)->assertSet('viewingId', $id);
        $this->assertNotNull($t->viewData('order'));
        $this->assertGreaterThan(0, $t->viewData('order')->details->count());
        $t->call('view', $id)->assertSet('viewingId', null);
    }

    #[Test]
    public function orders_search_by_number(): void
    {
        $number = SalesOrderHeader::value('SalesOrderNumber');
        $t = Livewire::test(Orders\Index::class)->set('search', $number);
        $this->assertGreaterThanOrEqual(1, $t->viewData('rows')->total());
    }
}
