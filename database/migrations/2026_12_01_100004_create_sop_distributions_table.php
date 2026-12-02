<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Distribusi SOP ke karyawan + konfirmasi "sudah baca & paham".
 *
 * Satu baris per karyawan per versi. Dibuat saat versi terbit (dari sop_scopes), ditambah manual,
 * atau otomatis saat ada karyawan baru / mutasi store-posisi-departemen yang masuk scope.
 *   source:     scope | manual | auto
 *   read_at:         pertama kali dibuka
 *   acknowledged_at: karyawan menekan konfirmasi sudah baca & paham
 *   due_at:          batas konfirmasi (dari sop_versions.ack_due_days)
 *   removed_at:      karyawan keluar scope (mutasi / resign); baris tetap ada sebagai riwayat
 * Saat versi diganti revisi baru, baris versi lama tetap ada sebagai bukti audit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sop_distributions', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->uuid('sop_version_id');
            $table->uuid('employee_id');
            $table->enum('source', ['scope', 'manual', 'auto'])->default('scope');
            $table->timestamp('distributed_at')->nullable();
            $table->date('due_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->enum('acknowledged_via', ['web', 'mobile'])->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->unsignedTinyInteger('reminder_count')->default(0);
            $table->timestamp('removed_at')->nullable();
            $table->uuid('created_by')->nullable();          // pengguna yang menambah manual
            $table->timestamps();

            $table->foreign('sop_version_id')->references('id')->on('sop_versions')->cascadeOnDelete();
            $table->foreign('employee_id')->references('id')->on('employees_tables')->cascadeOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->unique(['sop_version_id', 'employee_id']);
            $table->index(['employee_id', 'acknowledged_at']);
            $table->index(['acknowledged_at', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sop_distributions');
    }
};
