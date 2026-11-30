<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Attendance Mobile Setting: titik absen untuk karyawan attendance_type location_flexible.
 * Satu titik = koordinat + radius, dan daftar karyawan yang boleh absen di sana. Karyawan
 * location_flexible hanya bisa absen lewat aplikasi di radius titik miliknya (store tidak dihitung).
 * attendance_logs.attendance_point_id mencatat titik yang dipakai saat absen.
 */
return new class extends Migration
{
    public const PERMISSION = 'ManageAttendanceMobileSetting';

    public function up(): void
    {
        Schema::create('attendance_points', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('address')->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('radius');              // meter
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('attendance_point_employee', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('attendance_point_id');
            $table->uuid('employee_id');
            $table->timestamps();

            $table->foreign('attendance_point_id')->references('id')->on('attendance_points')->cascadeOnDelete();
            $table->foreign('employee_id')->references('id')->on('employees_tables')->cascadeOnDelete();
            $table->unique(['attendance_point_id', 'employee_id']);
            $table->index('employee_id');
        });

        Schema::table('attendance_logs', function (Blueprint $table) {
            $table->uuid('attendance_point_id')->nullable()->after('store_id');
            $table->foreign('attendance_point_id')->references('id')->on('attendance_points')->nullOnDelete();
        });

        $permission = Permission::findOrCreate(self::PERMISSION, 'web');
        foreach (['Admin', 'HeadHR'] as $role) {
            Role::where('name', $role)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('attendance_logs', function (Blueprint $table) {
            $table->dropForeign(['attendance_point_id']);
            $table->dropColumn('attendance_point_id');
        });
        Schema::dropIfExists('attendance_point_employee');
        Schema::dropIfExists('attendance_points');
        Permission::where('name', self::PERMISSION)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
