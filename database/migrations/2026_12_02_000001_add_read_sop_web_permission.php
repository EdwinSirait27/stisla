<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * ReadSopWeb: penerima SOP boleh membaca isinya di web. Tanpa permission ini karyawan membaca SOP
 * lewat aplikasi mobile, tempat screenshot & rekam layar diblokir. ManageSop / ViewSop, pembuat / PIC,
 * dan approver tetap bisa membaca di web tanpa permission ini. Awalnya hanya Admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::findOrCreate('ReadSopWeb', 'web');
        Role::where('name', 'Admin')->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'ReadSopWeb')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
