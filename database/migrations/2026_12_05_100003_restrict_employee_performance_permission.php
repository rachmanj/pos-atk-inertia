<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSION_NAME = 'reports.employee_performance';

    private const USERNAMES = ['sofie', 'rachman'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permission = Permission::query()->firstOrCreate([
            'name' => self::PERMISSION_NAME,
            'guard_name' => 'web',
        ]);

        $adminRoleName = config('roles.admin', 'admin');

        $role = Role::query()
            ->where('name', $adminRoleName)
            ->where('guard_name', 'web')
            ->first();

        if ($role !== null && $role->hasPermissionTo($permission)) {
            $role->revokePermissionTo($permission);
        }

        $users = User::query()->whereIn('username', self::USERNAMES)->get();

        foreach ($users as $user) {
            if (! $user->hasDirectPermission($permission->name) && ! $user->hasPermissionTo($permission)) {
                $user->givePermissionTo($permission);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permission = Permission::query()
            ->where('name', self::PERMISSION_NAME)
            ->where('guard_name', 'web')
            ->first();

        if ($permission === null) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return;
        }

        $users = User::query()->whereIn('username', self::USERNAMES)->get();

        foreach ($users as $user) {
            if ($user->hasPermissionTo($permission)) {
                $user->revokePermissionTo($permission);
            }
        }

        $adminRoleName = config('roles.admin', 'admin');

        $role = Role::query()
            ->where('name', $adminRoleName)
            ->where('guard_name', 'web')
            ->first();

        if ($role !== null && ! $role->hasPermissionTo($permission)) {
            $role->givePermissionTo($permission);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};