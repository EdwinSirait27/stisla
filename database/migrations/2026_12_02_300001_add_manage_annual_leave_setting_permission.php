<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission halaman Pengaturan Annual Leave. Awalnya diberikan ke role yang sudah bisa mengelola
 * Jenis Cuti (ManageLeavestype), supaya halaman langsung bisa dipakai; selanjutnya atur lewat Roles & Permissions.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::findOrCreate('ManageAnnualLeaveSetting', 'web');

        Role::where('guard_name', 'web')
            ->whereHas('permissions', fn($q) => $q->where('name', 'ManageLeavestype'))
            ->get()
            ->each(fn(Role $role) => $role->givePermissionTo($permission));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'ManageAnnualLeaveSetting')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
