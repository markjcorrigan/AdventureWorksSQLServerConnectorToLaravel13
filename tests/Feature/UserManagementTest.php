<?php

namespace Tests\Feature;

use App\Livewire\Users\Index;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\AdventureWorksTestCase;

class UserManagementTest extends AdventureWorksTestCase
{
    private function as(string $role): User
    {
        $u = $this->userWithRole($role);
        $this->actingAs($u);

        return $u;
    }

    public function test_only_admins_reach_the_page_and_the_nav_link_follows(): void
    {
        foreach (['viewer', 'editor'] as $role) {
            $this->actingAs($this->userWithRole($role))->get('/users')->assertForbidden();
        }
        $this->actingAs($this->userWithRole('admin'))->get('/users')->assertOk()->assertSee('href="/users"', false)->assertSee('Roles and permissions');
        auth()->logout();
        $this->get('/users')->assertRedirect('/login');
    }

    public function test_admin_creates_a_user_with_a_hashed_password_and_the_chosen_role(): void
    {
        $this->as('admin');
        Livewire::test(Index::class)->call('create')->set('name', 'New Person')->set('email', 'new@lab.test')->set('role', 'editor')
            ->set('password', 'long-enough-pw')->set('password_confirmation', 'long-enough-pw')->call('save')
            ->assertHasNoErrors()->assertSee('Created New Person as editor');

        $u = User::where('email', 'new@lab.test')->firstOrFail();
        $this->assertTrue($u->hasRole('editor'));
        $this->assertNotSame('long-enough-pw', $u->password);
        $this->assertTrue(Hash::check('long-enough-pw', $u->password));
    }

    public function test_validation_rejects_short_unconfirmed_duplicate_and_unknown_role(): void
    {
        $admin = $this->as('admin');
        Livewire::test(Index::class)->call('create')->set('name', '')->set('email', $admin->email)->set('role', 'nonsense')
            ->set('password', 'short')->set('password_confirmation', 'other')->call('save')
            ->assertHasErrors(['name', 'email', 'role', 'password']);
        $this->assertSame(0, User::where('name', '')->count());
    }

    public function test_editing_keeps_the_password_when_blank_and_changes_role(): void
    {
        $this->as('admin');
        $target = User::factory()->create(['password' => 'original-pw-1']);
        $target->assignRole('viewer');
        $old = $target->password;

        Livewire::test(Index::class)->call('edit', $target->id)->assertSet('email', $target->email)->assertSet('role', 'viewer')
            ->set('name', 'Renamed')->set('role', 'editor')->call('save')->assertHasNoErrors();

        $target->refresh();
        $this->assertSame('Renamed', $target->name);
        $this->assertTrue($target->hasRole('editor') && ! $target->hasRole('viewer'));
        $this->assertSame($old, $target->password);

        Livewire::test(Index::class)->call('edit', $target->id)->set('password', 'brand-new-pw-2')->set('password_confirmation', 'brand-new-pw-2')->call('save');
        $this->assertTrue(Hash::check('brand-new-pw-2', $target->fresh()->password));
    }

    public function test_an_admin_cannot_grant_super_admin_or_touch_one(): void
    {
        $this->as('admin');
        $super = User::factory()->create();
        $super->assignRole('Super Admin');

        Livewire::test(Index::class)->call('create')->set('name', 'Sneaky')->set('email', 's@lab.test')->set('role', 'Super Admin')
            ->set('password', 'long-enough-pw')->set('password_confirmation', 'long-enough-pw')->call('save')->assertHasErrors('role');
        $this->assertNull(User::where('email', 's@lab.test')->first());

        Livewire::test(Index::class)->call('edit', $super->id)->assertSee('Only a Super Admin');
        Livewire::test(Index::class)->call('delete', $super->id)->assertSee('Only a Super Admin');
        $this->assertNotNull($super->fresh());
    }

    public function test_nobody_can_delete_or_edit_their_own_account_here(): void
    {
        $admin = $this->as('admin');
        Livewire::test(Index::class)->call('delete', $admin->id)->assertSee('cannot delete your own');
        Livewire::test(Index::class)->call('edit', $admin->id)->assertSee('cannot change your own');
        $this->assertNotNull($admin->fresh());
    }

    public function test_a_super_admin_can_remove_another_super_admin_but_never_themselves(): void
    {
        $owner = $this->as('Super Admin');
        $only = User::role('Super Admin')->count();
        $this->assertSame(1, $only);

        $second = User::factory()->create();
        $second->assignRole('Super Admin');
        Livewire::test(Index::class)->call('delete', $second->id)->assertSee('Deleted');
        $this->assertNull($second->fresh());

        // The self-delete rule already blocks removing the last one; the extra last-Super-Admin check is defence in depth.
        Livewire::test(Index::class)->call('delete', $owner->id)->assertSee('cannot delete your own');
        $this->assertSame(1, User::role('Super Admin')->count());
        $this->assertNotNull($owner->fresh());
    }

    public function test_admin_can_delete_a_viewer(): void
    {
        $this->as('admin');
        $v = User::factory()->create();
        $v->assignRole('viewer');
        Livewire::test(Index::class)->call('delete', $v->id)->assertSee('Deleted');
        $this->assertNull($v->fresh());
    }

    public function test_actions_check_the_permission_themselves(): void
    {
        $this->as('admin');
        $creating = Livewire::test(Index::class);
        $deleting = Livewire::test(Index::class);
        $victim = User::factory()->create();
        $this->actingAs($this->userWithRole('editor'));

        $creating->call('create')->assertForbidden();
        $deleting->call('delete', $victim->id)->assertForbidden();
        $this->assertNotNull($victim->fresh());
    }

    public function test_search_treats_percent_literally(): void
    {
        $this->as('admin');
        User::factory()->create(['name' => 'Zed Findme', 'email' => 'zed@lab.test']);
        Livewire::test(Index::class)->set('search', 'findme')->assertSee('Zed Findme')->assertDontSee('Lab Viewer')
            ->set('search', '%')->assertDontSee('Zed Findme');
    }
}
