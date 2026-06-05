<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            DB::table('roles')->updateOrInsert(
                ['role_name' => 'admin'],
                ['role_name' => 'admin']
            );

            $roleId = DB::table('roles')->where('role_name', 'admin')->value('role_id');
            $user = DB::table('wtp_users')->where('username', 'admin')->first();

            if ($user) {
                DB::table('wtp_users')
                    ->where('user_id', $user->user_id)
                    ->update([
                        'email' => 'admin@wtpkp.local',
                        'full_name' => 'Administrator',
                        'role_id' => $roleId,
                    ]);

                $userId = $user->user_id;
            } else {
                $userId = DB::table('wtp_users')->insertGetId([
                    'username' => 'admin',
                    'email' => 'admin@wtpkp.local',
                    'full_name' => 'Administrator',
                    'role_id' => $roleId,
                    'created_at' => now(),
                ], 'user_id');
            }

            DB::table('user_auth')->updateOrInsert(
                ['user_id' => $userId],
                ['password_hash' => Hash::make('admin123')]
            );
        });
    }
}
