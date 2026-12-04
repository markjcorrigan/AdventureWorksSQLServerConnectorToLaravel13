<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class LabUsersSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        $accounts = [
            [config('lab.superadmin_email'), 'Super Admin', 'Lab Owner', config('lab.superadmin_password')],
            ['viewer@lab.test', 'viewer', 'Lab Viewer', config('lab.user_password')],
            ['editor@lab.test', 'editor', 'Lab Editor', config('lab.user_password')],
            ['admin@lab.test', 'admin', 'Lab Admin', config('lab.user_password')],
        ];
        foreach ($accounts as [$email, $role, $name, $password]) {
            if (! $email || ! $password) {
                $this->command?->warn("Skipping {$role}: email or password missing in .env");

                continue;
            }
            $user = User::updateOrCreate(['email' => $email], ['name' => $name, 'password' => $password]);
            $user->syncRoles([$role]);
        }
    }
}
