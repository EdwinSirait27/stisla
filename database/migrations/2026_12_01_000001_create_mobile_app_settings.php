<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Pengaturan aplikasi mobile yang diatur HR dari web (halaman Mobile App Setting).
 * - mobile_app_settings: satu baris (id = 1). Kunci aplikasi (sidik jari / PIN) wajib atau tidak, dan
 *   jeda sebelum terkunci lagi setelah aplikasi ditinggal ke background.
 * - mobile_app_lock_exemptions: karyawan yang dikecualikan dari kunci aplikasi.
 * - Permission ManageMobileAppSetting.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_app_settings', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->boolean('app_lock_enabled')->default(true);
            $table->unsignedSmallInteger('app_lock_grace_seconds')->default(30);
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });
        DB::table('mobile_app_settings')->insert(['id' => 1, 'created_at' => now(), 'updated_at' => now()]);

        Schema::create('mobile_app_lock_exemptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('employee_id')->unique();
            $table->string('reason', 255)->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->foreign('employee_id')->references('id')->on('employees_tables')->cascadeOnDelete();
        });

        Permission::findOrCreate('ManageMobileAppSetting', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_app_lock_exemptions');
        Schema::dropIfExists('mobile_app_settings');
        Permission::where('name', 'ManageMobileAppSetting')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
