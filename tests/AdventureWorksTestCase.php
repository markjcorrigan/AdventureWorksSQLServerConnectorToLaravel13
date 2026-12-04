<?php

namespace Tests;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/**
 * Base for tests that read or write SQL Server. Each test:
 *  - gets a freshly migrated in-memory SQLite app database (users, roles, permissions) and is signed in as an
 *    `admin` user (so the permission wiring is exercised everywhere; permission tests switch user);
 *  - runs inside a transaction on the `adventureworks` connection that is rolled back afterwards, so the seeded QA
 *    database stays untouched (identity counters still advance).
 */
abstract class AdventureWorksTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        DB::connection('adventureworks')->beginTransaction();
        $this->beforeApplicationDestroyed(function () {
            $conn = DB::connection('adventureworks');
            while ($conn->transactionLevel() > 0) {
                $conn->rollBack();
            }
        });

        $this->actingAs($this->userWithRole('admin'));
    }

    protected function userWithRole(string $role): User
    {
        static $n = 0;
        $user = User::factory()->create(['email' => 'u'.++$n.'@lab.test']);
        $user->assignRole($role);

        return $user;
    }
}
