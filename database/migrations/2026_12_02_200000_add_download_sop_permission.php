<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * DownloadSop: boleh mengunduh SOP berlaku yang boleh ia baca, di web maupun aplikasi mobile.
 * SOP editor / Word diunduh sebagai PDF salinan terkendali (nama pengunduh di setiap halaman),
 * SOP PDF upload diunduh file aslinya. Setiap unduhan tercatat di riwayat SOP.
 * Tanpa permission ini SOP hanya bisa dibaca. ManageSop tetap bisa mengunduh semua versi.
 * Awalnya hanya Admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::findOrCreate('DownloadSop', 'web');
        Role::where('name', 'Admin')->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'DownloadSop')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
