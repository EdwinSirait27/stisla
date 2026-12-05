<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Rate lembur Cash per company + pengecualian per karyawan, dengan tanggal berlaku.
 *
 * - Satu baris = satu rate untuk satu company ATAU satu karyawan (salah satu terisi), berlaku mulai effective_from.
 *   Rate yang dipakai untuk satu lembur = baris terbaru dengan effective_from <= tanggal lembur;
 *   pengecualian karyawan didahulukan, kalau tidak ada dipakai rate company.
 * - method flat: rate x jam. method tiered: first_hours pertama x first_multiplier, sisanya x next_multiplier
 *   (mis. 1 jam pertama 1,5x, berikutnya 2x), dihitung per lembur (satu lembur per hari).
 *
 * Data lama (employee_overtime_rates, satu rate per karyawan tanpa tanggal) dipindahkan:
 * rate terbanyak di tiap company menjadi rate company, karyawan dengan rate berbeda / tanpa company
 * menjadi pengecualian. Semua berlaku mulai 2000-01-01 supaya payroll lama tetap sama bila di-generate ulang.
 * Tabel employee_overtime_rates tidak dihapus (cadangan), tapi tidak dipakai lagi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('overtime_rates', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->uuid('id')->primary();
            $table->char('company_id', 36)->nullable();
            $table->char('employee_id', 36)->nullable();
            $table->date('effective_from');
            $table->decimal('rate_per_hour', 12, 2);
            $table->enum('method', ['flat', 'tiered'])->default('flat');
            $table->decimal('first_hours', 4, 2)->default(1);
            $table->decimal('first_multiplier', 4, 2)->default(1.5);
            $table->decimal('next_multiplier', 4, 2)->default(2);
            $table->string('note', 500)->nullable();
            $table->char('created_by', 36)->nullable();
            $table->char('updated_by', 36)->nullable();
            $table->timestamps();
            $table->index(['company_id', 'effective_from']);
            $table->index(['employee_id', 'effective_from']);
        });

        if (!Schema::hasTable('employee_overtime_rates')) {
            return;
        }

        $now = now();
        $from = '2000-01-01';
        $rows = DB::table('employee_overtime_rates as r')
            ->join('employees_tables as e', 'e.id', '=', 'r.employee_id')
            ->select('r.employee_id', 'r.rate_per_hour', 'e.company_id', 'e.status')
            ->get();

        // Rate terbanyak per company (karyawan aktif didahulukan sebagai acuan)
        $companyRate = $rows->whereNotNull('company_id')->groupBy('company_id')->map(function ($g) {
            $pool = $g->where('status', 'Active')->isNotEmpty() ? $g->where('status', 'Active') : $g;
            return (float) $pool->countBy(fn($r) => (string) (float) $r->rate_per_hour)->sortDesc()->keys()->first();
        });

        $insert = [];
        foreach ($companyRate as $companyId => $rate) {
            $insert[] = ['id' => (string) Str::orderedUuid(), 'company_id' => $companyId, 'employee_id' => null, 'effective_from' => $from,
                'rate_per_hour' => $rate, 'method' => 'flat', 'note' => 'Dipindahkan dari rate per karyawan', 'created_at' => $now, 'updated_at' => $now];
        }
        foreach ($rows as $r) {
            if ($r->company_id && isset($companyRate[$r->company_id]) && (float) $r->rate_per_hour === $companyRate[$r->company_id]) {
                continue;
            }
            $insert[] = ['id' => (string) Str::orderedUuid(), 'company_id' => null, 'employee_id' => $r->employee_id, 'effective_from' => $from,
                'rate_per_hour' => $r->rate_per_hour, 'method' => 'flat', 'note' => 'Dipindahkan dari rate per karyawan', 'created_at' => $now, 'updated_at' => $now];
        }
        foreach (array_chunk($insert, 200) as $chunk) {
            DB::table('overtime_rates')->insert($chunk);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('overtime_rates');
    }
};
