<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission modul Training:
 * - ManageTraining : membuat, mengubah, menerbitkan, mengarsipkan training dan mengatur penerimanya.
 * - ViewTraining   : melihat semua training beserta laporan penyelesaian (tanpa mengubah).
 * Karyawan penerima tidak butuh permission: training yang ditujukan kepadanya selalu bisa dikerjakan.
 * Awalnya diberikan ke role yang mengelola / melihat SOP; atur lanjut di Roles & Permissions.
 */
return new class extends Migration
{
    private const GRANTS = [
        'ManageTraining' => ['ManageSop', 'ManageEmployeeTraining'],
        'ViewTraining'   => ['ManageSop', 'ViewSop', 'ManageEmployeeTraining'],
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
