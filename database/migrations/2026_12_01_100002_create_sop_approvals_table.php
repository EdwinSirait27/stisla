<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Approval SOP berurutan, sama seperti sk_letter_approvals / document_approvals (berita acara).
 *
 * Satu baris per approver per putaran (sop_versions.round):
 *   waiting  = menunggu giliran
 *   pending  = giliran menyetujui
 *   approved = disetujui (tanda tangan disalin ke signature_path)
 *   returned = dikembalikan untuk revisi → versi jadi 'revision'
 *   voided   = batal karena diajukan ulang / dibatalkan
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sop_approvals', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->uuid('sop_version_id');
            $table->uuid('employee_id');
            $table->unsignedTinyInteger('sequence');         // urutan sesuai pilihan pengaju, mulai 1
            $table->unsignedSmallInteger('round');
            $table->enum('status', ['waiting', 'pending', 'approved', 'returned', 'voided'])->default('waiting');
            $table->string('signature_path')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('acted_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->foreign('sop_version_id')->references('id')->on('sop_versions')->cascadeOnDelete();
            $table->foreign('employee_id')->references('id')->on('employees_tables');
            $table->index(['employee_id', 'status']);
            $table->index(['sop_version_id', 'round', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sop_approvals');
    }
};
