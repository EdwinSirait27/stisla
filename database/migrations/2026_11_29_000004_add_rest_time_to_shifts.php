<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jam istirahat per shift (informasi untuk karyawan: roster web, aplikasi mobile).
 * Berbeda dengan break_start/break_end yang khusus split shift (jeda antar blok dengan absen terpisah):
 * istirahat tidak diabsen dan tidak mengubah durasi kerja, rekap, atau payroll.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shifts_tables', function (Blueprint $table) {
            $table->time('rest_start')->nullable()->after('break_end');
            $table->time('rest_end')->nullable()->after('rest_start');
        });
    }

    public function down(): void
    {
        Schema::table('shifts_tables', function (Blueprint $table) {
            $table->dropColumn(['rest_start', 'rest_end']);
        });
    }
};
