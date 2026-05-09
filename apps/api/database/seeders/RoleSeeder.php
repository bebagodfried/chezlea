<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'settings:read',
            'settings:write',
        ];

        foreach ($permissions as $permission) {
            Permission::query()->firstOrCreate([
                'name'       => $permission,
                'guard_name' => 'web',
            ]);
        }

        $adminRole = Role::query()->firstOrCreate([
            'name'       => 'admin',
            'guard_name' => 'web',
        ]);
        $userRole = Role::query()->firstOrCreate([
            'name'       => 'user',
            'guard_name' => 'web',
        ]);

        $adminRole->syncPermissions($permissions);
        $userRole->syncPermissions([]);
    }
}
