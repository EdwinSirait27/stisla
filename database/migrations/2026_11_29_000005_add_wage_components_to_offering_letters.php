<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Komponen upah tambahan offering letter (di luar gaji pokok / tunjangan jabatan / daily rate):
 * [{name, amount|null, unit: bulan|hari|jam|sekali}], urutan sesuai yang diatur di form.
 * Surat On Job Training yang sudah ada diisi dengan baris yang sebelumnya tertulis tetap di PDF,
 * jadi isi suratnya tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offering_letters', function (Blueprint $table) {
            $table->json('wage_components')->nullable()->after('daily_rate');
        });

        DB::table('offering_letters')->where('letter_type', 'On Job Training')->whereNull('wage_components')
            ->update(['wage_components' => json_encode([
                ['name' => 'Tunjangan lembur', 'amount' => 10000, 'unit' => 'jam'],
                ['name' => 'Tunjangan transportasi', 'amount' => null, 'unit' => 'bulan'],
                ['name' => 'Tunjangan komunikasi', 'amount' => null, 'unit' => 'bulan'],
            ])]);
    }

    public function down(): void
    {
        Schema::table('offering_letters', function (Blueprint $table) {
            $table->dropColumn('wage_components');
        });
    }
};
