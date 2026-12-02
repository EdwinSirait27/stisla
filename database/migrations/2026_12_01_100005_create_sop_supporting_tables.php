<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fitur pendukung SOP.
 *
 * - sop_attachments     : lampiran per versi (formulir, flowchart, contoh).
 * - sop_references      : SOP terkait, atau referensi luar (regulasi, dokumen eksternal).
 * - sop_change_requests : usulan SOP baru / revisi / pencabutan dari karyawan atau manager.
 *                         Kalau diterima, sop_version_id diisi dengan versi yang dibuat dari usulan itu.
 *
 * Audit trail memakai Spatie activitylog, notifikasi memakai push_notification_logs (PushNotifier).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sop_attachments', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->uuid('sop_version_id');
            $table->string('title')->nullable();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 150)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('sop_version_id')->references('id')->on('sop_versions')->cascadeOnDelete();
        });

        Schema::create('sop_references', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->uuid('sop_id');
            $table->uuid('related_sop_id')->nullable();      // SOP lain di sistem
            $table->string('external_title')->nullable();    // atau referensi luar (UU, PP, ISO, dll)
            $table->string('external_url', 500)->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->foreign('sop_id')->references('id')->on('sops')->cascadeOnDelete();
            $table->foreign('related_sop_id')->references('id')->on('sops')->cascadeOnDelete();
            $table->unique(['sop_id', 'related_sop_id']);
        });

        Schema::create('sop_change_requests', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->uuid('sop_id')->nullable();              // null = usulan SOP baru
            $table->enum('type', ['new', 'revision', 'obsolete']);
            $table->string('title');
            $table->text('reason');
            $table->uuid('proposed_by');                     // karyawan pengusul
            $table->enum('status', ['open', 'accepted', 'rejected', 'cancelled'])->default('open');
            $table->uuid('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->uuid('sop_version_id')->nullable();      // versi yang dibuat dari usulan
            $table->timestamps();

            $table->foreign('sop_id')->references('id')->on('sops')->nullOnDelete();
            $table->foreign('proposed_by')->references('id')->on('employees_tables');
            $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('sop_version_id')->references('id')->on('sop_versions')->nullOnDelete();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sop_change_requests');
        Schema::dropIfExists('sop_references');
        Schema::dropIfExists('sop_attachments');
    }
};
