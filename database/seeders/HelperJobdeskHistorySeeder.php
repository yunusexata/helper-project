<?php

namespace Database\Seeders;

use App\Models\EmployeeWhitelist;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class HelperJobdeskHistorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $helpersData = [
            [
                'name' => 'Pak Musa',
                'email' => 'musa@exata-indonesia.id',
                'employee_id' => 'EMP-001',
                'division' => 'Helper Office',
            ],
            // [
            //     'name' => 'Pak Budi',
            //     'email' => 'budi@exata-indonesia.id',
            //     'employee_id' => 'EMP-002',
            //     'division' => 'Helper Office',
            // ],
        ];

        foreach ($helpersData as $data) {
            $user = User::firstOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => Hash::make('123exata'),
                    'email_verified_at' => now(),
                ]
            );

            if (! $user->hasRole('Helper')) {
                $user->assignRole('Helper');
            }

            $whitelist = EmployeeWhitelist::firstOrCreate(
                ['email' => $data['email']],
                [
                    'user_id' => $user->id,
                    'employee_id' => $data['employee_id'],
                    'name' => $data['name'],
                    'division' => $data['division'],
                ]
            );

            if ($whitelist->user_id !== $user->id) {
                $whitelist->update(['user_id' => $user->id]);
            }
        }
    }
}
