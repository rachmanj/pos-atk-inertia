<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const CASHIER_PERMISSIONS = [
        'restock_lists.index',
        'restock_lists.create',
    ];

    private const ADMIN_ONLY_PERMISSIONS = [
        'restock_lists.check',
        'restock_lists.close',
    ];

    private const ALL_PERMISSIONS = [
        'restock_lists.index',
        'restock_lists.create',
        'restock_lists.check',
        'restock_lists.close',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $adminRoleName = config('roles.admin', 'admin');
        $cashierRoleName = config('roles.cashier', 'cashier');

        $adminRole = Role::query()
            ->where('name', $adminRoleName)
            ->where('guard_name', 'web')
            ->first();

        $cashierRole = Role::query()
            ->where('name', $cashierRoleName)
            ->where('guard_name', 'web')
            ->first();

        foreach (self::ALL_PERMISSIONS as $permissionName) {
            Permission::query()->firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        foreach (self::ALL_PERMISSIONS as $permissionName) {
            $permission = Permission::query()
                ->where('name', $permissionName)
                ->where('guard_name', 'web')
                ->first();

            if ($permission === null) {
                continue;
            }

            if ($adminRole !== null && ! $adminRole->hasPermissionTo($permission)) {
                $adminRole->givePermissionTo($permission);
            }
        }

        foreach (self::CASHIER_PERMISSIONS as $permissionName) {
            $permission = Permission::query()
                ->where('name', $permissionName)
                ->where('guard_name', 'web')
                ->first();

            if ($permission !== null && $cashierRole !== null && ! $cashierRole->hasPermissionTo($permission)) {
                $cashierRole->givePermissionTo($permission);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $adminRoleName = config('roles.admin', 'admin');
        $cashierRoleName = config('roles.cashier', 'cashier');

        $adminRole = Role::query()
            ->where('name', $adminRoleName)
            ->where('guard_name', 'web')
            ->first();

        $cashierRole = Role::query()
            ->where('name', $cashierRoleName)
            ->where('guard_name', 'web')
            ->first();

        $permissionIds = Permission::query()
            ->whereIn('name', self::ALL_PERMISSIONS)
            ->where('guard_name', 'web')
            ->pluck('id');

        if ($adminRole !== null && $permissionIds->isNotEmpty()) {
            $adminRole->permissions()->detach($permissionIds);
        }

        if ($cashierRole !== null) {
            $cashierPermissionIds = Permission::query()
                ->whereIn('name', self::CASHIER_PERMISSIONS)
                ->where('guard_name', 'web')
                ->pluck('id');

            if ($cashierPermissionIds->isNotEmpty()) {
                $cashierRole->permissions()->detach($cashierPermissionIds);
            }
        }

        foreach (self::ALL_PERMISSIONS as $permissionName) {
            Permission::query()
                ->where('name', $permissionName)
                ->where('guard_name', 'web')
                ->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};