<?php

namespace Tests\Feature;

use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_user_seeder_creates_login_ready_admin_account(): void
    {
        $this->seed(AdminUserSeeder::class);

        $this->postJson('/api/auth/login', [
            'username' => 'admin',
            'password' => 'admin123',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.username', 'admin')
            ->assertJsonPath('data.user.full_name', 'Administrator');
    }
}
