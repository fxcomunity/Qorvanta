<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\WorkspaceService;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database safely (no Faker / dev-only dependency).
     */
    public function run(): void
    {
        if (! Schema::hasTable('users')) {
            $this->command?->warn('Table "users" does not exist yet. Run php artisan migrate --force first.');

            return;
        }

        $admin = User::query()->firstOrCreate(
            ['email' => '19250779@bsi.ac.id'],
            [
                'name' => 'Muhammad Rizki Sumantri',
                'email_verified_at' => now(),
                'password' => Hash::make('140306'),
                'role' => 'admin',
                'is_active' => true,
                'timezone' => 'Asia/Jakarta',
            ]
        );

        if ($admin->role !== 'admin') {
            $admin->forceFill(['role' => 'admin', 'is_active' => true])->save();
        }

        if (Schema::hasTable('workspaces') && Schema::hasTable('workspace_members')) {
            app(WorkspaceService::class)->currentWorkspace($admin);
        }
    }
}
