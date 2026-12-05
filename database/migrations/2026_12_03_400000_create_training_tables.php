<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul Training (materi + kuis), mirip SOP tapi tanpa approval.
 *
 * - trainings             : satu materi. Isi ditulis di editor (body) atau diunggah (PDF / Word .docx,
 *                           Word dikonversi ke body supaya bisa dibaca). draft → published → archived.
 *                           revision_no naik kalau HR meminta semua penerima mengulang setelah materi diubah.
 * - training_attachments  : lampiran file (foto, PDF, Office, video pendek) atau tautan (video YouTube/Drive).
 * - training_questions    : soal kuis pilihan ganda. Tanpa soal = cukup konfirmasi sudah mempelajari.
 * - training_scopes       : siapa yang wajib ikut; aturan sama dengan sop_scopes (App\Services\SopScopeResolver).
 * - training_assignments  : satu baris per karyawan per training: dibuka, selesai, nilai terbaik, jumlah percobaan.
 * - training_attempts     : setiap pengerjaan kuis (jawaban, nilai, lulus).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trainings', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->string('code', 30)->unique();               // TRN-001
            $table->string('title');
            $table->string('category', 100)->nullable();
            $table->text('summary')->nullable();                // ringkasan / tujuan pembelajaran
            $table->enum('content_type', ['editor', 'file'])->default('editor');
            $table->longText('body')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('file_mime', 150)->nullable();
            $table->unsignedInteger('file_size')->default(0);
            $table->enum('status', ['draft', 'published', 'archived'])->default('draft');
            $table->unsignedSmallInteger('revision_no')->default(0);
            $table->unsignedTinyInteger('passing_score')->default(70);   // nilai minimal lulus kuis (0-100)
            $table->unsignedTinyInteger('max_attempts')->nullable();     // null = tidak dibatasi
            $table->boolean('shuffle')->default(true);                   // acak urutan soal & pilihan
            $table->unsignedSmallInteger('due_days')->nullable();        // batas selesai: hari setelah diterima
            $table->unsignedSmallInteger('duration_minutes')->nullable(); // perkiraan waktu belajar (info)
            $table->timestamp('published_at')->nullable();
            $table->uuid('published_by')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
            $table->foreign('published_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
            $table->index(['status', 'published_at']);
        });

        Schema::create('training_attachments', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->uuid('training_id');
            $table->enum('kind', ['file', 'link'])->default('file');
            $table->string('title')->nullable();
            $table->string('path')->nullable();
            $table->string('url', 500)->nullable();
            $table->string('original_name')->nullable();
            $table->string('mime', 150)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->foreign('training_id')->references('id')->on('trainings')->cascadeOnDelete();
        });

        Schema::create('training_questions', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->uuid('training_id');
            $table->text('question');
            $table->json('options');                            // ["pilihan A", "pilihan B", ...]
            $table->unsignedTinyInteger('correct_index');
            $table->text('explanation')->nullable();            // ditampilkan setelah lulus
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->foreign('training_id')->references('id')->on('trainings')->cascadeOnDelete();
        });

        Schema::create('training_scopes', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->uuid('training_id');
            $table->enum('scope_type', ['all', 'company', 'department', 'store', 'position', 'employee', 'status_employee']);
            $table->uuid('scope_id')->nullable();
            $table->string('scope_value', 50)->nullable();
            $table->boolean('is_exclude')->default(false);
            $table->timestamps();
            $table->foreign('training_id')->references('id')->on('trainings')->cascadeOnDelete();
            $table->index(['training_id', 'is_exclude']);
        });

        Schema::create('training_assignments', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->uuid('training_id');
            $table->uuid('employee_id');
            $table->enum('source', ['scope', 'manual', 'auto'])->default('scope');
            $table->timestamp('assigned_at')->nullable();
            $table->date('due_at')->nullable();
            $table->timestamp('opened_at')->nullable();          // pertama membuka materi
            $table->timestamp('completed_at')->nullable();       // lulus kuis / konfirmasi selesai
            $table->enum('completed_via', ['web', 'mobile'])->nullable();
            $table->unsignedSmallInteger('completed_revision')->nullable();
            $table->unsignedTinyInteger('best_score')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);  // percobaan pada revisi berjalan
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->foreign('training_id')->references('id')->on('trainings')->cascadeOnDelete();
            $table->foreign('employee_id')->references('id')->on('employees_tables')->cascadeOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->unique(['training_id', 'employee_id']);
            $table->index(['employee_id', 'completed_at']);
        });

        Schema::create('training_attempts', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->uuid('training_assignment_id');
            $table->unsignedSmallInteger('revision_no')->default(0);
            $table->unsignedTinyInteger('score');
            $table->unsignedSmallInteger('correct');
            $table->unsignedSmallInteger('total');
            $table->boolean('passed');
            $table->json('answers');                            // [{q, chosen, correct}]
            $table->enum('via', ['web', 'mobile'])->default('web');
            $table->timestamps();
            $table->foreign('training_assignment_id')->references('id')->on('training_assignments')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_attempts');
        Schema::dropIfExists('training_assignments');
        Schema::dropIfExists('training_scopes');
        Schema::dropIfExists('training_questions');
        Schema::dropIfExists('training_attachments');
        Schema::dropIfExists('trainings');
    }
};
