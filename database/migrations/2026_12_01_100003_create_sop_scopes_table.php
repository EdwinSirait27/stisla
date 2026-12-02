<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Scope SOP: siapa yang wajib menerima / menjalankan suatu versi SOP.
 *
 * scope_type:
 *   all             → semua karyawan Active
 *   company         → scope_id = company_tables.id
 *   department      → scope_id = departments_tables.id
 *   store           → scope_id = stores_tables.id
 *   position        → scope_id = position_tables.id
 *   employee        → scope_id = employees_tables.id
 *   status_employee → scope_value = PKWT / PKWTT / DW / On Job Training
 *
 * Cara menghitung penerima (App\Services\SopScopeResolver), hanya karyawan Active:
 *   - Baris is_exclude = false menjadi filter: dalam satu tipe digabung OR, antar tipe digabung AND.
 *     Mis. store A, store B + jabatan Kasir = kasir di store A atau B.
 *     Tipe 'all' = tanpa filter (semua karyawan aktif).
 *   - Tipe 'employee' (bukan pengecualian) selalu ditambahkan di luar filter, untuk orang tertentu.
 *   - Baris is_exclude = true mengeluarkan siapa pun yang cocok dengan salah satunya.
 * Scope menempel ke versi karena revisi bisa mengubah siapa yang terkena.
 * Tidak ada FK ke tabel target karena scope_id menunjuk ke tabel yang berbeda-beda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sop_scopes', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->uuid('sop_version_id');
            $table->enum('scope_type', ['all', 'company', 'department', 'store', 'position', 'employee', 'status_employee']);
            $table->uuid('scope_id')->nullable();
            $table->string('scope_value', 50)->nullable();
            $table->boolean('is_exclude')->default(false);
            $table->timestamps();

            $table->foreign('sop_version_id')->references('id')->on('sop_versions')->cascadeOnDelete();
            $table->index(['sop_version_id', 'is_exclude']);
            $table->index(['scope_type', 'scope_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sop_scopes');
    }
};
