<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $users = [
            [
                'name' => 'ユーザー1',
                'email' => 'user1@example.com',
                'admin_status' => 0,
            ],
            [
                'name' => 'ユーザー2',
                'email' => 'user2@example.com',
                'admin_status' => 0,
            ],
            [
                'name' => '管理者',
                'email' => 'user3@example.com',
                'admin_status' => 1,
            ],
        ];

        foreach ($users as $data) {
            $user = User::firstOrNew([
                'email' => $data['email'],
            ]);

            $user->name = $data['name'];
            $user->password = 'password';
            $user->admin_status = $data['admin_status'];
            $user->email_verified_at = now();

            $user->save();
        }
    }
}
