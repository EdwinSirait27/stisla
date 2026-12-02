<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foto absensi: foto wajah acuan untuk verifikasi wajah (DeepFace) saat absen kerja dan absen lembur
 * di aplikasi mobile. Terpisah dari `photos` (foto profil), supaya mengganti foto profil tidak
 * mengubah acuan absen, dan HR bisa memakai foto wajah yang jelas khusus untuk absen.
 *
 * - attendance_photos            : path S3 (folder employees-attendance-photos). Kosong = absen dikunci.
 * - attendance_photos_updated_at : kapan foto absensi terakhir diganti.
 *
 * Isi awal: jalankan `php artisan employees:init-attendance-photos` setelah migrasi. Perintah itu
 * menyalin foto profil yang ada ke file terpisah (bukan menunjuk file yang sama, karena mengganti
 * foto profil menghapus file lamanya).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees_tables', function (Blueprint $table) {
            $table->string('attendance_photos')->nullable()->after('photos');
            $table->timestamp('attendance_photos_updated_at')->nullable()->after('attendance_photos');
        });
    }

    public function down(): void
    {
        Schema::table('employees_tables', function (Blueprint $table) {
            $table->dropColumn(['attendance_photos', 'attendance_photos_updated_at']);
        });
    }
};
