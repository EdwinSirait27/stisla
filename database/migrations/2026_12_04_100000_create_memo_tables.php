<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Internal memo & external memo dengan approval berurutan (alur sama dengan berita acara).
 *
 * - memos                     : satu memo, type internal/external. Nomor 001/IM-ABD/XII/2026 atau 001/EM-ABD/XII/2026.
 * - memo_approvals            : approver berurutan per putaran (round), dengan salinan tanda tangan.
 * - memo_recipients           : karyawan penerima, role to (kepada, hanya internal) / cc (tembusan).
 * - memo_external_recipients  : alamat email luar untuk external memo (diisi manual, bisa lebih dari satu).
 *
 * Permission: CreateInternalMemo / ManageInternalMemo, CreateExternalMemo / ManageExternalMemo.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['CreateInternalMemo', 'ManageInternalMemo', 'CreateExternalMemo', 'ManageExternalMemo'];

    public function up(): void
    {
        Schema::create('memos', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->enum('type', ['internal', 'external']);
            $table->string('document_number', 60)->unique();
            $table->char('company_id', 36)->nullable();
            $table->char('employee_id', 36); // pengaju (Dari)
            // pending = menunggu approver pertama, in_review = disetujui sebagian, revision = dikembalikan,
            // approved = disetujui semua (terkirim ke penerima), cancelled = dibatalkan pengaju
            $table->enum('status', ['pending', 'in_review', 'revision', 'approved', 'cancelled'])->default('pending');
            $table->string('subject');
            $table->string('to_text')->nullable(); // external: nama/instansi tujuan, mis. "Bapak Budi, PT ABC"
            $table->longText('body');              // HTML TinyMCE, dibersihkan App\Support\RichText
            $table->unsignedSmallInteger('round')->default(1);
            $table->string('submitter_signature_path')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['type', 'status']);
            $table->index(['employee_id', 'type']);
        });

        Schema::create('memo_approvals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('memo_id');
            $table->char('employee_id', 36);
            $table->unsignedTinyInteger('sequence');
            $table->unsignedSmallInteger('round')->default(1);
            $table->boolean('is_superior')->default(false);
            $table->enum('status', ['waiting', 'pending', 'approved', 'returned', 'voided'])->default('waiting');
            $table->string('signature_path')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('acted_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->foreign('memo_id')->references('id')->on('memos')->cascadeOnDelete();
            $table->index(['employee_id', 'status']);
            $table->index(['memo_id', 'round', 'sequence']);
        });

        Schema::create('memo_recipients', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('memo_id');
            $table->char('employee_id', 36);
            $table->enum('role', ['to', 'cc']);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->foreign('memo_id')->references('id')->on('memos')->cascadeOnDelete();
            $table->unique(['memo_id', 'employee_id']);
            $table->index(['employee_id', 'role']);
        });

        Schema::create('memo_external_recipients', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('memo_id');
            $table->string('email');
            $table->timestamp('queued_at')->nullable();
            $table->timestamps();
            $table->foreign('memo_id')->references('id')->on('memos')->cascadeOnDelete();
            $table->unique(['memo_id', 'email']);
        });

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }
        // Awalnya hanya Admin; role lain diberikan lewat Roles & Permissions
        Role::where('name', 'Admin')->where('guard_name', 'web')->first()?->givePermissionTo(self::PERMISSIONS);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('memo_external_recipients');
        Schema::dropIfExists('memo_recipients');
        Schema::dropIfExists('memo_approvals');
        Schema::dropIfExists('memos');
        Permission::whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
