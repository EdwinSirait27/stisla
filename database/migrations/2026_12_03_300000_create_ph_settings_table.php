<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaturan Public Holiday yang sebelumnya hardcode:
 * - masa berlaku saldo PH tukar (RosterPHCarryover::expiryFor): akhir periode tanggal PH + 2 periode,
 * - status yang tidak mendapat PH (DW, ditulis di banyak controller),
 * - lokasi yang PH hari Minggu-nya hangus (PublicHoliday::STATIC_STORE_IDS + 3 salinan konstanta).
 * Satu baris saja (id = 1), diubah lewat halaman PH Setting. Nilai awal = nilai hardcode lama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ph_settings', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedTinyInteger('validity_periods')->default(2); // periode setelah periode tanggal PH
            $table->json('excluded_statuses')->nullable();                // status_employee yang tidak mendapat PH
            $table->json('sunday_void_store_ids')->nullable();            // lokasi yang PH Minggu-nya hangus
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });

        DB::table('ph_settings')->insert([
            'id'                    => 1,
            'validity_periods'      => 2,
            'excluded_statuses'     => json_encode(['DW']),
            'sunday_void_store_ids' => json_encode([
                '019623ad-de58-7368-8873-e3cbff2b0aff',
                '019a230d-6146-7001-848d-046ccdbdf163',
                '019963a7-cdb8-7002-b10b-163645c199d0',
            ]),
            'created_at'            => now(),
            'updated_at'            => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('ph_settings');
    }
};
