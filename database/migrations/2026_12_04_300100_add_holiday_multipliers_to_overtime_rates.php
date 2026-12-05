<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengali lembur di hari libur (roster Off / Public Holiday), per rate.
 * holiday_method same = sama dengan hari kerja; tiered = tiga tingkat, mis. PP 35/2021 untuk 5 hari kerja:
 * 8 jam pertama 2x, jam ke-9 3x, jam berikutnya 4x (6 hari kerja: 7 jam pertama).
 * Rate lama otomatis "same", jadi perhitungan tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('overtime_rates', function (Blueprint $table) {
            $table->enum('holiday_method', ['same', 'tiered'])->default('same')->after('next_multiplier');
            $table->boolean('holiday_on_off')->default(true)->after('holiday_method');           // berlaku di roster Off
            $table->boolean('holiday_on_public')->default(true)->after('holiday_on_off');        // berlaku di roster Public Holiday
            $table->decimal('holiday_first_hours', 4, 2)->default(8)->after('holiday_on_public');
            $table->decimal('holiday_first_multiplier', 4, 2)->default(2)->after('holiday_first_hours');
            $table->decimal('holiday_second_hours', 4, 2)->default(1)->after('holiday_first_multiplier');
            $table->decimal('holiday_second_multiplier', 4, 2)->default(3)->after('holiday_second_hours');
            $table->decimal('holiday_next_multiplier', 4, 2)->default(4)->after('holiday_second_multiplier');
        });
    }

    public function down(): void
    {
        Schema::table('overtime_rates', function (Blueprint $table) {
            $table->dropColumn(['holiday_method', 'holiday_on_off', 'holiday_on_public', 'holiday_first_hours', 'holiday_first_multiplier',
                'holiday_second_hours', 'holiday_second_multiplier', 'holiday_next_multiplier']);
        });
    }
};
