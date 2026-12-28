<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RoleAndPermissionSeeder::class,
            HelperJobdeskHistorySeeder::class,
            HelperJobdeskRoutineSeeder::class,
            // HelperJobdeskDummyHistorySeeder::class,
        ]);

        $admin = User::firstOrCreate(
            ['email' => 'admin@gmail.com'],
            [
                'name' => 'Admin',
                'password' => Hash::make('123exata'),
                'email_verified_at' => now(),
            ]
        );

        if (! $admin->hasRole('Super Admin')) {
            $admin->assignRole('Super Admin');
        }

        $staff = User::firstOrCreate(
            ['email' => 'staff@exata-indonesia.id'],
            [
                'name' => 'Staff Exata',
                'password' => Hash::make('123exata'),
                'email_verified_at' => now(),
            ]
        );

        if (! $staff->hasRole('Staff')) {
            $staff->assignRole('Staff');
        }
    }
}
