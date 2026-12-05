<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission halaman PH Setting. Awalnya diberikan ke role yang sudah bisa mengelola Public Holiday (ManagePH),
 * supaya halaman langsung bisa dipakai; selanjutnya atur lewat Roles & Permissions.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::findOrCreate('ManagePhSetting', 'web');

        Role::where('guard_name', 'web')
            ->whereHas('permissions', fn($q) => $q->where('name', 'ManagePH'))
            ->get()
            ->each(fn(Role $role) => $role->givePermissionTo($permission));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'ManagePhSetting')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
