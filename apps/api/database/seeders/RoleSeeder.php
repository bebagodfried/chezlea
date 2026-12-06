<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Permission;
use App\Enums\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role as RoleModel;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = Permission::cases();

        foreach ($permissions as $permission) {
            PermissionModel::query()->firstOrCreate([
                'name'       => $permission->value,
                'guard_name' => 'web',
            ]);
        }

        $adminRole = RoleModel::query()->firstOrCreate([
            'name'       => Role::Admin->value,
            'guard_name' => 'web',
        ]);
        $userRole = RoleModel::query()->firstOrCreate([
            'name'       => Role::User->value,
            'guard_name' => 'web',
        ]);

        RoleModel::query()->firstOrCreate(['name' => Role::Cashier->value, 'guard_name' => 'web']);
        RoleModel::query()->firstOrCreate(['name' => Role::Server->value, 'guard_name' => 'web']);

        RoleModel::query()->firstOrCreate(['name' => Role::Supervisor->value, 'guard_name' => 'web']);

        RoleModel::query()->firstOrCreate(['name' => Role::Kitchen->value, 'guard_name' => 'web']);

        $adminRole->syncPermissions(array_column($permissions, 'value'));
        $userRole->syncPermissions([]);
    }
}
