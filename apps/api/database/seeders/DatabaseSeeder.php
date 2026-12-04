<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(SettingSeeder::class);
        $this->call(RoleSeeder::class);
        $this->call(FamilySeeder::class);
        $this->call(TableSeeder::class);
        $this->call(ArticleSeeder::class);

        $adminPassword = env('ADMIN_SEED_PASSWORD');

        if (! $adminPassword) {
            if (app()->environment('production')) {
                throw new RuntimeException(
                    'ADMIN_SEED_PASSWORD must be set explicitly before seeding an admin account in production.',
                );
            }

            $adminPassword = 'Secret@123';
        }

        $admin = User::factory()->create([
            'username' => 'dev.admin',
            'email'    => 'dev@bebagodfried.com',
            'password' => $adminPassword,
            'active'   => true,
        ]);

        $admin->assignRole('admin');
    }
}
