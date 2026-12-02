<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission modul SOP:
 * - ManageSop : kelola semua SOP, kategori, scope, distribusi, terbit / cabut, usulan perubahan.
 * - CreateSop : membuat & mengajukan SOP (mis. manager departemen pemilik).
 * - ViewSop   : melihat seluruh pustaka SOP beserta laporan konfirmasi baca.
 * Menyetujui tidak butuh permission (akses dari keterlibatan sebagai approver), dan karyawan
 * selalu bisa membaca SOP yang didistribusikan kepadanya. Awalnya hanya Admin; role lain
 * diberikan lewat pengaturan role.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['ManageSop', 'CreateSop', 'ViewSop'];

    public function up(): void
    {
        $admin = Role::where('name', 'Admin')->where('guard_name', 'web')->first();
        foreach (self::PERMISSIONS as $name) {
            $admin?->givePermissionTo(Permission::findOrCreate($name, 'web'));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
