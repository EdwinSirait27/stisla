<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transfer kandidat menjadi karyawan (OfferingLetterService::transferToEmployee): kapan dan oleh siapa.
 * Karyawan hasil transfer disimpan di employee_id (kolom yang sama dengan "karyawan pemilik").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offering_letters', function (Blueprint $table) {
            $table->timestamp('transferred_at')->nullable()->after('employee_linked_at');
            $table->uuid('transferred_by')->nullable()->after('transferred_at');
        });
    }

    public function down(): void
    {
        Schema::table('offering_letters', function (Blueprint $table) {
            $table->dropColumn(['transferred_at', 'transferred_by']);
        });
    }
};
