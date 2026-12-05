<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaturan Annual Leave yang sebelumnya hardcode di GiveAnnualLeave (12 hari, 15 untuk is_manager,
 * masa kerja 1 tahun). Satu baris saja (id = 1), diubah lewat halaman Pengaturan Annual Leave.
 * Jatah lebih besar sekarang ditentukan grading (dicentang di halaman), bukan flag is_manager.
 * Nilai awal: 12 hari, 15 hari untuk grading Manager ke atas (level 1-5), masa kerja 12 bulan;
 * status yang dikecualikan (DW, On Job Training) sama dengan status yang memang tidak bisa
 * mengajukan cuti (LeavetypesController::DEFAULT_BLOCKED).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('annual_leave_settings', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->decimal('regular_days', 5, 2)->default(12);            // jatah per tahun karyawan biasa
            $table->decimal('grading_days', 5, 2)->default(15);            // jatah per tahun untuk grading terpilih
            $table->json('grading_ids')->nullable();                       // grading yang mendapat grading_days
            $table->unsignedSmallInteger('min_tenure_months')->default(12); // masa kerja minimal sebelum dapat jatah
            $table->json('excluded_statuses')->nullable();                 // status_employee yang tidak diberi jatah
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });

        DB::table('annual_leave_settings')->insert([
            'id'                => 1,
            'excluded_statuses' => json_encode(['DW', 'ON JOB TRAINING']),
            // Manager ke atas (Director .. Manager): pengganti flag is_manager yang dulu dapat 15 hari
            'grading_ids'       => json_encode(DB::table('grading')->whereRaw('CAST(level AS UNSIGNED) BETWEEN 1 AND 5')->pluck('id')->all()),
            'created_at'        => now(),
            'updated_at'        => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('annual_leave_settings');
    }
};
