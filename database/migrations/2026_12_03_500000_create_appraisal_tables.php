<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Employee performance appraisal.
 *
 * Pengaturan (ManageAppraisalSetting):
 * - appraisal_periods    : jadwal dibukanya pengajuan appraisal (tanggal mulai s/d tanggal selesai).
 * - appraisal_categories : kelompok faktor (Kehandalan, Perilaku kerja, ...). supervisor_only = hanya
 *                          dinilai untuk karyawan yang punya bawahan.
 * - appraisal_factors    : faktor penilaian dengan uraian nilai 1-5 (1 = melampaui harapan).
 * - appraisal_grades     : batas nilai rata-rata untuk kinerja keseluruhan (Excellent s/d Poor).
 *
 * Transaksi:
 * - appraisals          : satu appraisal karyawan per periode. revision_number naik setiap dikembalikan.
 * - appraisal_scores    : salinan faktor saat appraisal dibuat + nilai dari penilai, jadi appraisal lama
 *                         tidak berubah kalau faktor di pengaturan diubah/dihapus.
 * - appraisal_approvals : langkah manager -> hr -> director per revisi, dengan salinan tanda tangan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appraisal_periods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->date('start_date');
            $table->date('end_date');
            $table->date('effective_date')->nullable(); // "Berlaku tanggal" bawaan untuk hasil appraisal
            $table->boolean('is_active')->default(true);
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['is_active', 'start_date', 'end_date']);
        });

        Schema::create('appraisal_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->boolean('supervisor_only')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('appraisal_factors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('category_id');
            $table->string('name');
            $table->text('description')->nullable();
            $table->text('level_1')->nullable(); // Melampaui harapan
            $table->text('level_2')->nullable(); // Sangat bagus
            $table->text('level_3')->nullable(); // Bagus
            $table->text('level_4')->nullable(); // Perlu perbaikan
            $table->text('level_5')->nullable(); // Sangat perlu perbaikan
            $table->decimal('weight', 5, 2)->default(1);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->foreign('category_id')->references('id')->on('appraisal_categories')->cascadeOnDelete();
        });

        Schema::create('appraisal_grades', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('label');
            $table->decimal('max_score', 4, 2); // rata-rata <= max_score masuk grade ini (urut naik)
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('appraisals', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->string('document_number', 60)->unique();
            $table->char('company_id', 36)->nullable();
            $table->char('employee_id', 36);
            $table->uuid('period_id');
            $table->unsignedSmallInteger('revision_number')->default(0);
            // pending = dalam persetujuan (lihat current_stage), revision = dikembalikan ke karyawan,
            // approved = disetujui semua, cancelled = dibatalkan karyawan
            $table->enum('status', ['pending', 'revision', 'approved', 'cancelled'])->default('pending');
            $table->enum('current_stage', ['manager', 'hr', 'director'])->nullable();
            $table->char('manager_id', 36)->nullable(); // atasan saat (ulang) diajukan

            // Identitas (salinan saat diajukan)
            $table->string('position_name')->nullable();
            $table->string('rated_position_name')->nullable(); // dinilai berdasarkan posisi
            $table->date('position_since')->nullable();         // tanggal dalam posisi
            $table->date('last_appraisal_date')->nullable();
            $table->date('join_date')->nullable();
            $table->date('appraisal_date')->nullable();          // tanggal penilaian (saat penilai menyetujui)
            $table->date('effective_date')->nullable();          // berlaku tanggal
            $table->boolean('include_supervisor')->default(false);

            // Bagian II - V
            $table->text('improvement_areas')->nullable(); // II: perlu ditingkatkan (penilai)
            $table->text('strengths')->nullable();         // II: sudah sangat bagus (penilai)
            $table->text('development_plan')->nullable();  // III (penilai)
            $table->text('career_target')->nullable();     // IV: target/tujuan (karyawan)
            $table->text('career_goal')->nullable();       // IV: karir (karyawan)
            $table->text('employee_comment')->nullable();  // IV: komentar karyawan
            $table->text('appraiser_comment')->nullable(); // V: komentar & rekomendasi penilai

            $table->decimal('overall_score', 4, 2)->nullable();
            $table->string('overall_grade')->nullable();
            $table->string('submitter_signature_path')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'period_id']);
            $table->index(['status', 'current_stage']);
            $table->foreign('period_id')->references('id')->on('appraisal_periods');
        });

        Schema::create('appraisal_scores', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->uuid('appraisal_id');
            $table->uuid('factor_id')->nullable();
            $table->string('category_name');
            $table->boolean('supervisor_only')->default(false);
            $table->string('factor_name');
            $table->text('description')->nullable();
            $table->json('levels');                 // [uraian nilai 1..5]
            $table->decimal('weight', 5, 2)->default(1);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unsignedTinyInteger('score')->nullable(); // 1-5, diisi penilai
            $table->timestamps();
            $table->foreign('appraisal_id')->references('id')->on('appraisals')->cascadeOnDelete();
        });

        Schema::create('appraisal_approvals', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->uuid('appraisal_id');
            $table->enum('stage', ['manager', 'hr', 'director']);
            $table->unsignedTinyInteger('sequence');
            $table->unsignedSmallInteger('revision_number')->default(0);
            // manager: diisi atasan sejak diajukan. hr/director: kosong sampai ada yang menyetujui/mengembalikan.
            $table->char('employee_id', 36)->nullable();
            $table->enum('status', ['waiting', 'pending', 'approved', 'returned', 'voided'])->default('waiting');
            $table->string('position_name')->nullable();
            $table->string('signature_path')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('acted_at')->nullable();
            $table->timestamps();
            $table->foreign('appraisal_id')->references('id')->on('appraisals')->cascadeOnDelete();
            $table->index(['appraisal_id', 'revision_number', 'sequence']);
            $table->index(['stage', 'status']);
            $table->index(['employee_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appraisal_approvals');
        Schema::dropIfExists('appraisal_scores');
        Schema::dropIfExists('appraisals');
        Schema::dropIfExists('appraisal_grades');
        Schema::dropIfExists('appraisal_factors');
        Schema::dropIfExists('appraisal_categories');
        Schema::dropIfExists('appraisal_periods');
    }
};
