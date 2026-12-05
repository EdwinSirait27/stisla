<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * KPI (key performance indicator) per position.
 *
 * Pengaturan (ManageKpiSetting):
 * - kpi_periods        : periode kinerja (tanggal bebas, dibuat HR) + batas pengisian + batas maksimal capaian.
 * - kpi_templates      : satu template per position.
 * - kpi_template_items : indikator template: satuan, arah (makin tinggi/rendah makin baik), bobot (total 100), target bawaan.
 * - kpi_scales         : konversi capaian % ke skor 1-5 beserta labelnya.
 *
 * Transaksi:
 * - kpis          : KPI satu karyawan per periode (draft -> pending -> approved). revision_number naik saat dikembalikan.
 * - kpi_items     : salinan indikator template + target, realisasi, capaian, skor (template boleh berubah tanpa mengubah KPI lama).
 * - kpi_approvals : langkah atasan -> HR per revisi, dengan salinan tanda tangan.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'ManageKpiSetting', 'CreateKpi', 'ManageKpi', 'ViewKpi', 'ManageKpiSPVManager',
        'approve.kpi.manager', 'approve.kpi.hr',
    ];

    public function up(): void
    {
        Schema::create('kpi_periods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->date('start_date');
            $table->date('end_date');
            $table->date('submit_until'); // batas karyawan mengisi & mengajukan
            $table->unsignedSmallInteger('achievement_cap')->default(120); // capaian maksimal yang dihitung (%)
            $table->boolean('is_active')->default(true);
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('kpi_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('position_id', 36)->unique();
            $table->text('note')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('kpi_template_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('template_id');
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('unit', 30);                          // %, Rp, angka, hari, jam, ...
            $table->enum('direction', ['higher', 'lower']);      // makin tinggi / makin rendah makin baik
            $table->decimal('weight', 5, 2);                     // bobot %, total per template 100
            $table->decimal('default_target', 18, 2)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->foreign('template_id')->references('id')->on('kpi_templates')->cascadeOnDelete();
        });

        Schema::create('kpi_scales', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->decimal('min_achievement', 6, 2); // capaian >= ini mendapat skor ini
            $table->unsignedTinyInteger('score');     // 1-5
            $table->string('label');
            $table->timestamps();
        });

        Schema::create('kpis', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->string('document_number', 60)->unique();
            $table->char('company_id', 36)->nullable();
            $table->char('employee_id', 36);
            $table->uuid('period_id');
            $table->char('position_id', 36)->nullable();
            $table->string('position_name')->nullable();
            $table->unsignedSmallInteger('revision_number')->default(0);
            // draft = masih diisi karyawan, pending = dalam persetujuan (current_stage), revision = dikembalikan,
            // approved = disetujui atasan & HR, cancelled = dibatalkan karyawan
            $table->enum('status', ['draft', 'pending', 'revision', 'approved', 'cancelled'])->default('draft');
            $table->enum('current_stage', ['manager', 'hr'])->nullable();
            $table->char('manager_id', 36)->nullable();
            $table->decimal('total_score', 4, 2)->nullable();
            $table->string('grade')->nullable();
            $table->text('employee_note')->nullable();
            $table->string('submitter_signature_path')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'period_id']);
            $table->index(['status', 'current_stage']);
            $table->foreign('period_id')->references('id')->on('kpi_periods');
        });

        Schema::create('kpi_items', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->uuid('kpi_id');
            $table->uuid('template_item_id')->nullable();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('unit', 30);
            $table->enum('direction', ['higher', 'lower']);
            $table->decimal('weight', 5, 2);
            $table->decimal('target', 18, 2)->nullable();
            $table->decimal('actual', 18, 2)->nullable();
            $table->decimal('achievement', 7, 2)->nullable(); // % setelah dibatasi achievement_cap
            $table->unsignedTinyInteger('score')->nullable();
            $table->text('note')->nullable(); // keterangan / bukti realisasi
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->foreign('kpi_id')->references('id')->on('kpis')->cascadeOnDelete();
        });

        Schema::create('kpi_approvals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('kpi_id');
            $table->enum('stage', ['manager', 'hr']);
            $table->unsignedTinyInteger('sequence');
            $table->unsignedSmallInteger('revision_number')->default(0);
            $table->char('employee_id', 36)->nullable(); // manager: sejak diajukan; hr: yang bertindak
            $table->enum('status', ['waiting', 'pending', 'approved', 'returned', 'voided'])->default('waiting');
            $table->string('position_name')->nullable();
            $table->string('signature_path')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('acted_at')->nullable();
            $table->timestamps();
            $table->foreign('kpi_id')->references('id')->on('kpis')->cascadeOnDelete();
            $table->index(['kpi_id', 'revision_number', 'sequence']);
            $table->index(['stage', 'status']);
            $table->index(['employee_id', 'status']);
        });

        $now = now();
        foreach ([[110, 5, 'Excellent'], [100, 4, 'Very Good'], [90, 3, 'Good'], [75, 2, 'Need Improvement'], [0, 1, 'Poor']] as [$min, $score, $label]) {
            DB::table('kpi_scales')->insert(['id' => (string) Str::orderedUuid(), 'min_achievement' => $min, 'score' => $score, 'label' => $label, 'created_at' => $now, 'updated_at' => $now]);
        }

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }
        Role::where('name', 'Admin')->where('guard_name', 'web')->first()?->givePermissionTo(['ManageKpiSetting', 'ManageKpi']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('kpi_approvals');
        Schema::dropIfExists('kpi_items');
        Schema::dropIfExists('kpis');
        Schema::dropIfExists('kpi_scales');
        Schema::dropIfExists('kpi_template_items');
        Schema::dropIfExists('kpi_templates');
        Schema::dropIfExists('kpi_periods');
        Permission::whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
