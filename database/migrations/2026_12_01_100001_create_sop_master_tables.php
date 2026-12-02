<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SOP Master.
 *
 * - sop_categories : kategori SOP; `prefix` dipakai untuk nomor SOP (mis. SOP-HR-001).
 * - sops           : identitas SOP yang tetap antar revisi (nomor, judul, pemilik, jadwal review).
 *                    current_version_id = versi yang sedang berlaku.
 * - sop_versions   : satu baris per revisi. Approval, scope, distribusi, dan lampiran menempel
 *                    ke versi, jadi riwayat revisi lama tetap utuh.
 *
 * Isi versi bisa dua cara (content_type):
 *   editor → body (HTML TinyMCE, disaring App\Support\RichText), PDF di-generate ke pdf_path
 *   file   → upload PDF / Word di file_path; kalau PDF, pdf_path = file_path
 *
 * Status versi (alur sama seperti SK / berita acara):
 *   draft → pending (diajukan, menunggu approver berurutan) → approved (semua setuju)
 *   → published (berlaku, mulai effective_date) → superseded (diganti revisi baru)
 *   revision  = dikembalikan approver untuk diperbaiki, lalu diajukan ulang (round naik)
 *   cancelled = dibatalkan pengaju
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sop_categories', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->string('name', 100);
            $table->string('prefix', 20)->unique();          // HR, OPS, FIN → SOP-HR-001
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('sops', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->string('code', 50)->unique();            // nomor SOP, tetap antar revisi
            $table->string('title');
            $table->uuid('sop_category_id')->nullable();
            $table->uuid('company_id')->nullable();
            $table->uuid('owner_department_id')->nullable(); // departemen pemilik proses
            $table->uuid('owner_employee_id')->nullable();   // PIC / pemilik SOP
            $table->uuid('current_version_id')->nullable();  // versi yang berlaku (FK di bawah)
            // draft = belum pernah terbit, active = punya versi berlaku, obsolete = dicabut
            $table->enum('status', ['draft', 'active', 'obsolete'])->default('draft');
            $table->unsignedTinyInteger('review_cycle_months')->nullable(); // mis. 12 = review tiap tahun
            $table->date('next_review_at')->nullable();
            $table->timestamp('obsoleted_at')->nullable();
            $table->uuid('obsoleted_by')->nullable();
            $table->text('obsolete_reason')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->foreign('sop_category_id')->references('id')->on('sop_categories')->nullOnDelete();
            $table->foreign('company_id')->references('id')->on('company_tables')->nullOnDelete();
            $table->foreign('owner_department_id')->references('id')->on('departments_tables')->nullOnDelete();
            $table->foreign('owner_employee_id')->references('id')->on('employees_tables')->nullOnDelete();
            $table->foreign('obsoleted_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->index(['status', 'next_review_at']);
        });

        Schema::create('sop_versions', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->uuid('sop_id');
            $table->unsignedSmallInteger('revision_no')->default(0); // Rev. 00, 01, ...
            $table->enum('content_type', ['editor', 'file'])->default('editor');
            $table->longText('body')->nullable();            // HTML TinyMCE (content_type editor)
            $table->string('file_path')->nullable();         // upload asli PDF / Word (content_type file)
            $table->string('file_name')->nullable();
            $table->string('file_mime', 150)->nullable();
            $table->unsignedInteger('file_size')->default(0);
            $table->string('pdf_path')->nullable();          // PDF untuk dilihat / diunduh
            $table->text('change_summary')->nullable();      // ringkasan perubahan dari revisi sebelumnya
            $table->enum('status', ['draft', 'pending', 'revision', 'approved', 'published', 'superseded', 'cancelled'])
                ->default('draft');
            // Approval berurutan seperti SK / berita acara: approver dipilih di form, round naik tiap diajukan
            $table->json('approver_ids')->nullable();
            $table->unsignedSmallInteger('round')->default(0);
            $table->date('effective_date')->nullable();      // tanggal mulai berlaku
            $table->boolean('requires_ack')->default(true);  // karyawan wajib konfirmasi sudah baca
            $table->unsignedSmallInteger('ack_due_days')->nullable(); // batas konfirmasi (hari setelah distribusi)
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->uuid('published_by')->nullable();
            $table->timestamp('superseded_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->foreign('sop_id')->references('id')->on('sops')->cascadeOnDelete();
            $table->foreign('published_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->unique(['sop_id', 'revision_no']);
            $table->index(['status', 'effective_date']);
        });

        Schema::table('sops', function (Blueprint $table) {
            $table->foreign('current_version_id')->references('id')->on('sop_versions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sops', fn(Blueprint $table) => $table->dropForeign(['current_version_id']));
        Schema::dropIfExists('sop_versions');
        Schema::dropIfExists('sops');
        Schema::dropIfExists('sop_categories');
    }
};
