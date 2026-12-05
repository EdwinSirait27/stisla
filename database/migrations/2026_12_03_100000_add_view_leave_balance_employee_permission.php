<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission halaman Saldo cuti per karyawan (leave.list.employee). Karyawan yang boleh dibuka tetap
 * mengikuti cakupan Daftar cuti: leave.list.view = semua, .manager = diri + bawahan, .human / tanpa = diri sendiri.
 * Awalnya diberikan ke role yang sudah bisa membuka Daftar cuti; selanjutnya atur lewat Roles & Permissions.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::findOrCreate('ViewLeaveBalanceEmployee', 'web');

        Role::where('guard_name', 'web')
            ->whereHas('permissions', fn($q) => $q->whereIn('name', ['leave.list.view', 'leave.list.view.manager', 'leave.list.view.human', 'ManageLeavesbalance']))
            ->get()
            ->each(fn(Role $role) => $role->givePermissionTo($permission));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'ViewLeaveBalanceEmployee')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
