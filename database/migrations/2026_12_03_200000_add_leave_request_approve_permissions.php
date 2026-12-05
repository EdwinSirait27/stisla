<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission cuti di aplikasi mobile:
 * - leave.request : mengajukan cuti. Awalnya ke role yang punya dashboard karyawan (semua yang bisa mengajukan di web).
 * - leave.approve : menyetujui / menolak cuti bawahan. Awalnya ke role yang di web bisa approve
 *                   (dashboardManager | dashboardSupervisor); route web approve/reject juga menerima permission ini.
 * Hak per pengajuan tetap: hanya atasan si pengaju (Leaverequest::canBeApprovedBy). Atur lanjut di Roles & Permissions.
 */
return new class extends Migration
{
    private const GRANTS = [
        'leave.request' => ['dashboardHuman', 'dashboardManager', 'dashboardSupervisor', 'dashboardHR', 'dashboardDirector', 'dashboardAdmin'],
        'leave.approve' => ['dashboardManager', 'dashboardSupervisor'],
    ];

    public function up(): void
    {
        foreach (self::GRANTS as $name => $from) {
            $permission = Permission::findOrCreate($name, 'web');
            Role::where('guard_name', 'web')
                ->whereHas('permissions', fn($q) => $q->whereIn('name', $from))
                ->get()
                ->each(fn(Role $role) => $role->givePermissionTo($permission));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', array_keys(self::GRANTS))->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
