<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $adminEmail = env('ADMIN_EMAIL', 'admin@kafala.local');
        $adminUsername = env('ADMIN_USERNAME', 'admin');
        $adminPassword = env('ADMIN_PASSWORD');

        if (empty($adminPassword)) {
            if (app()->environment('production')) {
                throw new RuntimeException('ADMIN_PASSWORD must be configured before running UserSeeder in production.');
            }

            $adminPassword = 'ChangeMe123!';
        }

        $adminRole = Role::where('code', 'system_admin')->firstOrFail();

        User::firstOrCreate(
            ['email' => $adminEmail],
            [
                'role_id' => $adminRole->id,
                'name' => 'مدير النظام',
                'username' => $adminUsername,
                'password' => Hash::make($adminPassword),
                'is_active' => true,
            ],
        );
    }
}
