<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        $this->call(RoleSeeder::class);

        $admin = User::factory()->create([
            'username' => 'dev.admin',
            'email'    => 'dev@bebagodfried.com',
            'password' => 'Secret@123',
            'active'   => true,
        ]);

        $admin->assignRole('admin');

        $this->call(SettingSeeder::class);
    }
}
