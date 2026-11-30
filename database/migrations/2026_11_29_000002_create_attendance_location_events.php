<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pelacakan lokasi absensi mobile untuk attendance_type store_bound, antara check-in dan check-out.
 * Satu baris = satu kali keluar dari radius store: kapan keluar, kapan kembali (atau ditutup saat
 * check-out), dan alasannya. Kalau karyawan tidak mengisi alasan sampai kembali / check-out,
 * reason diisi "Tanpa keterangan" dan reason_source = auto.
 * Terhubung ke log check-in (attendance_log_id); attendance_logs sendiri tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_location_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('employee_id');
            $table->uuid('attendance_log_id');           // log check-in sesi yang sedang berjalan
            $table->uuid('store_id')->nullable();
            $table->date('work_date');
            $table->unsignedTinyInteger('session')->default(1);

            $table->timestamp('left_at');
            $table->decimal('left_latitude', 10, 7);
            $table->decimal('left_longitude', 10, 7);
            $table->decimal('left_distance', 8, 2);      // meter dari titik store
            $table->decimal('left_accuracy', 8, 2)->nullable();

            $table->timestamp('ended_at')->nullable();
            $table->enum('ended_by', ['return', 'checkout'])->nullable();
            $table->decimal('return_latitude', 10, 7)->nullable();
            $table->decimal('return_longitude', 10, 7)->nullable();
            $table->decimal('return_distance', 8, 2)->nullable();
            $table->decimal('max_distance', 8, 2)->nullable();

            $table->text('reason')->nullable();
            $table->enum('reason_source', ['employee', 'auto'])->nullable();
            $table->timestamp('reason_at')->nullable();

            $table->boolean('is_mock_location')->default(false);
            $table->string('device_id')->nullable();
            $table->timestamps();

            $table->foreign('employee_id')->references('id')->on('employees_tables')->cascadeOnDelete();
            $table->foreign('attendance_log_id')->references('id')->on('attendance_logs')->cascadeOnDelete();
            $table->index(['employee_id', 'work_date']);
            $table->index(['attendance_log_id', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_location_events');
    }
};
