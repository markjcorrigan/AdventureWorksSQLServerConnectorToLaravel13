<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Livewire\Categories;
use App\Livewire\Customers;
use App\Livewire\Products;
use App\Models\AdventureWorks\Customer;
use App\Models\AdventureWorks\Product;
use App\Models\AdventureWorks\ProductCategory;
use App\Models\User;
use Database\Seeders\LabUsersSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\AdventureWorksTestCase;

class PermissionsTest extends AdventureWorksTestCase
{
    private function as(string $role): static
    {
        $this->actingAs($this->userWithRole($role));

        return $this;
    }

    private function fill($t)
    {
        return $t->set('Name', 'Perm Widget')->set('ProductNumber', 'PERM-1')->set('StandardCost', '1')->set('ListPrice', '2')->set('SellStartDate', '2026-01-01');
    }

    // ---- seeding -----------------------------------------------------------------------------

    #[Test]
    public function roles_and_permissions_are_seeded_once_and_idempotently(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->assertSame(15, Permission::count());
        $this->assertEqualsCanonicalizing(['Super Admin', 'admin', 'editor', 'viewer'], Role::pluck('name')->all());
        $this->assertSame(5, Role::findByName('viewer')->permissions()->count());
        $this->assertSame(11, Role::findByName('editor')->permissions()->count());
        $this->assertSame(15, Role::findByName('admin')->permissions()->count());
        $this->assertSame(0, Role::findByName('Super Admin')->permissions()->count(), 'Super Admin works through Gate::before, not a permission list');
    }

    #[Test]
    public function lab_accounts_are_seeded_with_hashed_passwords_taken_from_the_environment(): void
    {
        $this->seed(LabUsersSeeder::class);
        $owner = User::where('email', 'superadmin@lab.test')->firstOrFail();
        $this->assertTrue($owner->hasRole('Super Admin'));
        $this->assertNotSame('test-only-superadmin-pw', $owner->password);
        $this->assertTrue(Hash::check('test-only-superadmin-pw', $owner->password));
        foreach (['viewer', 'editor', 'admin'] as $role) {
            $this->assertTrue(User::where('email', "{$role}@lab.test")->firstOrFail()->hasRole($role));
        }
        $this->seed(LabUsersSeeder::class);   // second run changes nothing
        $this->assertSame(1, User::where('email', 'superadmin@lab.test')->count());
    }

    // ---- sign in ------------------------------------------------------------------------------------

    #[Test]
    public function guests_are_sent_to_the_login_page_for_every_page(): void
    {
        Auth::logout();
        foreach (['/', '/products', '/categories', '/customers', '/orders', '/full/orders'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $this->get('/login')->assertOk()->assertSee('Sign in');
        $this->post('/logout')->assertRedirect('/login');
    }

    #[Test]
    public function login_succeeds_with_the_right_password_and_fails_with_the_wrong_one(): void
    {
        Auth::logout();
        $this->seed(LabUsersSeeder::class);

        Livewire::test(Login::class)->set('email', 'superadmin@lab.test')->set('password', 'wrong')->call('login')
            ->assertSet('error', 'These credentials do not match our records.')->assertSet('password', '');
        $this->assertGuest();

        Livewire::test(Login::class)->set('email', 'superadmin@lab.test')->set('password', 'test-only-superadmin-pw')->call('login')
            ->assertRedirect('/products');
        $this->assertAuthenticated();
    }

    #[Test]
    public function login_is_rate_limited_after_five_failures(): void
    {
        Auth::logout();
        $this->seed(LabUsersSeeder::class);
        RateLimiter::clear('superadmin@lab.test|127.0.0.1');
        $t = Livewire::test(Login::class)->set('email', 'superadmin@lab.test');
        for ($i = 0; $i < 5; $i++) {
            $t->set('password', 'bad')->call('login');
        }
        // the sixth attempt is refused even with the right password
        $t->set('password', 'test-only-superadmin-pw')->call('login');
        $this->assertGuest();
        $this->assertStringContainsString('Too many attempts', $t->get('error'));
    }

    #[Test]
    public function validation_errors_on_the_login_form(): void
    {
        Auth::logout();
        Livewire::test(Login::class)->call('login')->assertHasErrors(['email', 'password']);
        Livewire::test(Login::class)->set('email', 'nope')->set('password', 'x')->call('login')->assertHasErrors(['email']);
    }

    #[Test]
    public function logout_ends_the_session(): void
    {
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/products')->assertRedirect('/login');
    }

    // ---- page access by role -----------------------------------------------------------------------------

    public static function pageAccess(): array
    {
        // role => [url => expected status]
        return [
            'viewer' => ['viewer', ['/products' => 200, '/categories' => 200, '/customers' => 200, '/orders' => 200, '/full/orders' => 200]],
            'editor' => ['editor', ['/products' => 200, '/categories' => 200, '/customers' => 200, '/orders' => 200, '/full/orders' => 200]],
            'admin' => ['admin', ['/products' => 200, '/categories' => 200, '/customers' => 200, '/orders' => 200, '/full/orders' => 200]],
            'Super Admin' => ['Super Admin', ['/products' => 200, '/categories' => 200, '/customers' => 200, '/orders' => 200, '/full/orders' => 200]],
        ];
    }

    #[Test]
    #[DataProvider('pageAccess')]
    public function roles_with_view_permissions_can_open_the_pages(string $role, array $urls): void
    {
        $this->as($role);
        foreach ($urls as $url => $status) {
            $this->get($url)->assertStatus($status);
        }
    }

    #[Test]
    public function a_user_without_any_role_is_forbidden_everywhere(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['/products', '/categories', '/customers', '/orders', '/full/orders'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    #[Test]
    public function a_direct_permission_opens_only_that_page(): void
    {
        $u = User::factory()->create();
        $u->givePermissionTo('orders.view');
        $this->actingAs($u);
        $this->get('/orders')->assertOk();
        $this->get('/products')->assertForbidden();
        $this->get('/full/orders')->assertForbidden();
    }

    #[Test]
    public function revoking_a_permission_stops_an_already_open_page_on_its_next_request(): void
    {
        $u = User::factory()->create();
        $u->givePermissionTo('products.view');
        $this->actingAs($u);
        $t = Livewire::test(Products\Index::class)->assertOk();
        $u->revokePermissionTo('products.view');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($u->fresh());
        $t->call('nextPage')->assertStatus(403);
    }

    #[Test]
    public function navigation_shows_only_what_the_user_may_open_and_the_role_name(): void
    {
        $u = User::factory()->create(['name' => 'Only Orders']);
        $u->givePermissionTo('orders.view');
        $this->actingAs($u);
        $this->get('/orders')->assertOk()->assertSee('href="/orders"', false)->assertDontSee('href="/products"', false)->assertSee('Only Orders')->assertSee('no role');
        $this->as('editor')->get('/products')->assertSee('editor')->assertSee('Sign out');
    }

    // ---- actions by role: products ----------------------------------------------------------------------------

    #[Test]
    public function viewer_sees_no_action_buttons_and_cannot_call_actions_directly(): void
    {
        $this->as('viewer');
        $page = Livewire::test(Products\Index::class)->set('search', 'EDGE')
            ->assertSee('EDGE 100% Cotton Sock')->assertDontSee('New product')->assertDontSee('>Edit<', false)->assertDontSee('>Delete<', false);

        $id = Product::where('ProductNumber', 'EDGE-001')->value('ProductID');
        $page->call('create')->assertSet('showForm', false)->assertSee('do not have permission to create');
        $page->call('edit', $id)->assertSet('showForm', false)->assertSee('do not have permission to edit');
        $page->call('delete', $id)->assertSee('do not have permission to delete');
        $this->assertNotNull(Product::find($id), 'row still there');

        $this->fill(Livewire::test(Products\Index::class))->call('save')->assertSee('do not have permission to create');
        $this->assertSame(0, Product::where('ProductNumber', 'PERM-1')->count(), 'nothing was written');
    }

    #[Test]
    public function viewer_cannot_edit_by_forging_the_editing_id(): void
    {
        $this->as('viewer');
        $id = Product::where('ProductNumber', 'EDGE-001')->value('ProductID');
        $t = Livewire::test(Products\Index::class);
        // Livewire locks component state to the signed snapshot, but even if editingId were set, save() re-checks.
        $t->set('editingId', $id)->set('Name', 'Hacked')->set('ProductNumber', 'EDGE-001')->set('StandardCost', '1')->set('ListPrice', '2')->set('SellStartDate', '2026-01-01');
        $t->call('save');
        $this->assertSame('EDGE 100% Cotton Sock', Product::find($id)->Name);
    }

    #[Test]
    public function editor_can_create_and_edit_but_not_delete(): void
    {
        $this->as('editor');
        $t = Livewire::test(Products\Index::class);
        $this->fill($t->call('create'))->call('save')->assertHasNoErrors();
        $p = Product::where('ProductNumber', 'PERM-1')->firstOrFail();

        Livewire::test(Products\Index::class)->call('edit', $p->ProductID)->set('ListPrice', '9')->call('save')->assertHasNoErrors();
        $this->assertSame('9.00', $p->refresh()->ListPrice);

        Livewire::test(Products\Index::class)->set('search', 'PERM-1')->assertSee('Perm Widget')->assertSee('>Edit<', false)->assertDontSee('>Delete<', false)
            ->call('delete', $p->ProductID)->assertSee('do not have permission to delete');
        $this->assertNotNull(Product::find($p->ProductID));
    }

    #[Test]
    public function admin_and_super_admin_can_delete(): void
    {
        foreach (['admin', 'Super Admin'] as $i => $role) {
            $this->as($role);
            $t = Livewire::test(Products\Index::class);
            $this->fill($t->call('create'))->set('ProductNumber', "PERM-D{$i}")->call('save')->assertHasNoErrors();
            $p = Product::where('ProductNumber', "PERM-D{$i}")->firstOrFail();
            Livewire::test(Products\Index::class)->set('search', "PERM-D{$i}")->assertSee('>Delete<', false)->call('delete', $p->ProductID)->assertSet('error', '');
            $this->assertNull(Product::find($p->ProductID), "{$role} deleted it");
        }
    }

    // ---- other entities ----------------------------------------------------------------------------------------------

    public static function entityMatrix(): array
    {
        $rows = [];
        foreach (['viewer' => [false, false, false], 'editor' => [true, true, false], 'admin' => [true, true, true], 'Super Admin' => [true, true, true]] as $role => [$c, $e, $d]) {
            $rows["{$role} / categories"] = [$role, 'categories', $c, $e, $d];
            $rows["{$role} / customers"] = [$role, 'customers', $c, $e, $d];
        }

        return $rows;
    }

    #[Test]
    #[DataProvider('entityMatrix')]
    public function permission_matrix_for_categories_and_customers(string $role, string $entity, bool $create, bool $edit, bool $delete): void
    {
        $this->as($role);
        if ($entity === 'categories') {
            $component = Categories\Index::class;
            $make = fn ($t) => $t->set('Name', 'Perm Cat');
            $existing = ProductCategory::where('Name', 'EDGE Empty')->value('ProductCategoryID');
            $count = fn () => ProductCategory::where('Name', 'Perm Cat')->count();
            $exists = fn ($id) => ProductCategory::find($id) !== null;
        } else {
            $component = Customers\Index::class;
            $make = fn ($t) => $t->set('FirstName', 'Perm')->set('LastName', 'Customer');
            $existing = Customer::where('LastName', 'Everywhere')->value('CustomerID');
            $count = fn () => Customer::where('LastName', 'Customer')->where('FirstName', 'Perm')->count();
            $exists = fn ($id) => Customer::find($id) !== null;
        }

        $t = Livewire::test($component)->call('create');
        $make($t)->call('save');
        $this->assertSame($create ? 1 : 0, $count(), "{$role} create {$entity}");

        $t = Livewire::test($component)->call('edit', $existing);
        $this->assertSame($edit, $t->get('showForm'), "{$role} edit form {$entity}");

        Livewire::test($component)->call('delete', $existing);
        $this->assertSame(! $delete, $exists($existing), "{$role} delete {$entity}");
    }

    // ---- misc -----------------------------------------------------------------------------------------------------------

    #[Test]
    public function super_admin_passes_a_check_for_a_permission_that_does_not_exist(): void
    {
        $owner = $this->userWithRole('Super Admin');
        $this->assertTrue($owner->can('anything.at.all'));
        $this->assertFalse($this->userWithRole('admin')->can('anything.at.all'));
    }

    #[Test]
    public function the_api_endpoints_used_by_the_load_tests_stay_stateless_and_unauthenticated(): void
    {
        Auth::logout();
        $this->getJson('/api/full/health')->assertOk()->assertJsonPath('ok', true);
    }
}
