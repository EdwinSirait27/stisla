<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Hak akses offering letter dipisah:
 * - ManageOfferingLetter   : semua offering letter (tetap).
 * - ViewOfferingLetter     : hanya offering letter miliknya, yaitu yang dihubungkan HR ke data karyawannya (employee_id),
 *                            tanpa rincian upah di halaman (upah hanya di PDF); bisa unduh PDF dan unggah PDF bertanda tangan.
 * - ApprovalOfferingLetter : offering letter yang mencantumkan dia sebagai approver; bisa menyetujui / mengembalikan saat gilirannya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offering_letters', function (Blueprint $table) {
            $table->uuid('employee_id')->nullable()->after('created_by');
            $table->timestamp('employee_linked_at')->nullable()->after('employee_id');
            $table->index('employee_id');
        });

        $permission = Permission::findOrCreate('ApprovalOfferingLetter', 'web');
        foreach (['Admin', 'HeadHR', 'Director', 'Manager'] as $role) {
            Role::where('name', $role)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('offering_letters', function (Blueprint $table) {
            $table->dropIndex(['employee_id']);
            $table->dropColumn(['employee_id', 'employee_linked_at']);
        });
        Permission::where('name', 'ApprovalOfferingLetter')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
