<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoUsersSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            [
                'nim' => null,
                'name' => 'Dr. Ahmad Mustofa',
                'email' => 'lecturer@amoj.local',
                'role' => UserRole::Lecturer,
                'password' => Hash::make('password'),
            ],
            [
                'nim' => '23010001',
                'name' => 'Rina Pratama (Asprak)',
                'email' => 'ta@amoj.local',
                'role' => UserRole::Ta,
                'password' => Hash::make('password'),
            ],
            [
                'nim' => '25010101',
                'name' => 'Budi Santoso',
                'email' => 'student@amoj.local',
                'role' => UserRole::Student,
                'password' => Hash::make('password'),
            ],
        ];

        foreach ($users as $data) {
            User::updateOrCreate(
                ['email' => $data['email']],
                array_merge($data, ['is_active' => true, 'email_verified_at' => now()])
            );
        }
    }
}
