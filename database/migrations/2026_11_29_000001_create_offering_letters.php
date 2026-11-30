<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Offering letter (surat penawaran kerja) untuk kandidat DW dan On Job Training. Modul sendiri
 * (bukan tabel documents) karena memuat gaji.
 * - Kandidat belum menjadi karyawan: data kandidat diisi manual (bukan pilih karyawan).
 * - Jabatan, departemen, lokasi kerja bisa lebih dari satu (JSON berisi id).
 * - Approval bertingkat seperti Berita Acara: daftar approver berurutan (offering_letter_approvals),
 *   per putaran pengajuan; dikembalikan → Revisi → diajukan ulang mulai dari approver pertama.
 * - Permission: ManageOfferingLetter (buat, ubah, ajukan, batalkan), ViewOfferingLetter (melihat semua).
 */
return new class extends Migration
{
    public const PERMISSIONS = ['ManageOfferingLetter', 'ViewOfferingLetter'];

    public function up(): void
    {
        Schema::create('offering_letters', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('letter_number')->unique();
            $table->uuid('company_id');
            $table->enum('letter_type', ['DW', 'On Job Training']);

            // Kandidat (belum ada di data karyawan)
            $table->string('candidate_name', 150);
            $table->string('candidate_email')->nullable();
            $table->string('candidate_phone', 30)->nullable();
            $table->string('candidate_address')->nullable();

            // Penawaran
            $table->date('join_date');
            $table->string('point_of_hire');
            $table->uuid('grading_id')->nullable();
            $table->json('position_ids');
            $table->json('department_ids')->nullable();
            $table->json('store_ids')->nullable();
            $table->decimal('basic_salary', 15, 2)->nullable();
            $table->decimal('position_allowance', 15, 2)->nullable();
            $table->decimal('daily_rate', 15, 2)->nullable();
            $table->text('notes')->nullable();

            // Rencana urutan approver (dipakai saat diajukan); langkah nyata di offering_letter_approvals
            $table->json('approver_ids');
            $table->enum('status', ['Draft', 'Pending', 'Revision', 'Issued', 'Cancelled'])->default('Draft');
            $table->unsignedSmallInteger('round')->default(0);
            $table->uuid('submitted_by')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->string('submitter_signature')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->foreign('company_id')->references('id')->on('company_tables');
            $table->index('status');
        });

        Schema::create('offering_letter_approvals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('offering_letter_id');
            $table->uuid('employee_id');
            $table->unsignedTinyInteger('sequence');
            $table->unsignedSmallInteger('round');
            $table->enum('status', ['waiting', 'pending', 'approved', 'returned', 'voided']);
            $table->string('signature_path')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('acted_at')->nullable();
            $table->timestamps();

            $table->foreign('offering_letter_id')->references('id')->on('offering_letters')->cascadeOnDelete();
            $table->foreign('employee_id')->references('id')->on('employees_tables');
            $table->index(['employee_id', 'status']);
            $table->index(['offering_letter_id', 'round']);
        });

        foreach (self::PERMISSIONS as $name) {
            $permission = Permission::findOrCreate($name, 'web');
            foreach (['Admin', 'HeadHR'] as $role) {
                Role::where('name', $role)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('offering_letter_approvals');
        Schema::dropIfExists('offering_letters');
        Permission::whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
