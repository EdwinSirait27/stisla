<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Notifikasi push aplikasi mobile (App\Services\PushNotifier):
 * - push_notification_logs : satu baris per karyawan per notifikasi. Kunci unik (employee_id, type, ref)
 *                            menjamin notifikasi yang sama tidak terkirim dua kali walaupun scheduler
 *                            berjalan tiap menit.
 * - announcements.push_sent_at : kapan pengumuman dikirim sebagai push. Pengumuman yang sudah ada
 *                            ditandai terkirim supaya tidak dikirim ulang massal setelah deploy.
 * - attendance_location_events.attendance_point_id : pelacakan radius juga untuk karyawan
 *                            location_flexible (titik absen), selain store_bound (store).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_notification_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('employee_id');
            $table->string('type', 40);
            $table->string('ref', 120);
            $table->string('title');
            $table->string('body', 500);
            $table->json('data')->nullable();
            $table->unsignedSmallInteger('token_count')->default(0);
            $table->enum('status', ['queued', 'sent', 'failed', 'no_token'])->default('queued');
            $table->string('error', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'type', 'ref']);
            $table->index('created_at');
        });

        Schema::table('announcements', function (Blueprint $table) {
            $table->timestamp('push_sent_at')->nullable();
        });
        DB::table('announcements')->update(['push_sent_at' => now()]);

        Schema::table('attendance_location_events', function (Blueprint $table) {
            $table->uuid('attendance_point_id')->nullable()->after('store_id');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_location_events', function (Blueprint $table) {
            $table->dropColumn('attendance_point_id');
        });
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropColumn('push_sent_at');
        });
        Schema::dropIfExists('push_notification_logs');
    }
};
