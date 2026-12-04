<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Roles: viewer (read), editor (read, create, edit), admin (everything incl. delete), Super Admin (bypasses all checks). */
class RolesAndPermissionsSeeder extends Seeder
{
    public const ENTITIES = ['products', 'categories', 'customers'];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $all = [];
        foreach (self::ENTITIES as $e) {
            foreach (['view', 'create', 'edit', 'delete'] as $a) {
                $all[] = "{$e}.{$a}";
            }
        }
        array_push($all, 'orders.view', 'fullorders.view', 'lab.view', 'docs.view', 'users.view', 'users.create', 'users.edit', 'users.delete');
        foreach ($all as $name) {
            Permission::findOrCreate($name, 'web');
        }

        // Query Lab runs raw demo queries (including rolled-back writes): admin and Super Admin only.
        $views = array_values(array_filter($all, fn ($p) => str_ends_with($p, '.view') && $p !== 'lab.view' && ! str_starts_with($p, 'users.')));
        $edits = array_values(array_filter($all, fn ($p) => ! str_ends_with($p, '.delete') && $p !== 'lab.view' && ! str_starts_with($p, 'users.')));

        Role::findOrCreate('viewer', 'web')->syncPermissions($views);
        Role::findOrCreate('editor', 'web')->syncPermissions($edits);
        Role::findOrCreate('admin', 'web')->syncPermissions($all);
        Role::findOrCreate('Super Admin', 'web'); // no permissions listed: Gate::before in AppServiceProvider allows everything

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
