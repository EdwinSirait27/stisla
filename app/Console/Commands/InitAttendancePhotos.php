<?php

namespace App\Console\Commands;

use App\Models\Employee;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Isi awal kolom attendance_photos dari foto profil (photos) untuk karyawan yang belum punya foto absensi.
 * File DISALIN ke folder employees-attendance-photos (bukan memakai path yang sama), karena mengganti
 * foto profil di form karyawan menghapus file lamanya. Aman dijalankan berulang: yang sudah punya
 * foto absensi dilewati.
 */
class InitAttendancePhotos extends Command
{
    protected $signature = 'employees:init-attendance-photos {--dry-run : Hanya tampilkan yang akan disalin}';
    protected $description = 'Salin foto profil ke foto absensi (attendance_photos) untuk karyawan yang belum punya';

    public function handle(): int
    {
        $disk = Storage::disk('s3');
        $dry = (bool) $this->option('dry-run');
        $copied = 0;
        $missing = [];

        Employee::query()->whereNull('attendance_photos')->whereNotNull('photos')->where('photos', '!=', '')
            ->orderBy('employee_name')->select(['id', 'employee_name', 'photos'])
            ->chunk(100, function ($employees) use ($disk, $dry, &$copied, &$missing) {
                foreach ($employees as $e) {
                    if (!$disk->exists($e->photos)) {
                        $missing[] = $e->employee_name;
                        continue;
                    }
                    $ext = strtolower(pathinfo($e->photos, PATHINFO_EXTENSION)) ?: 'jpg';
                    $target = 'employees-attendance-photos/' . (Str::slug($e->employee_name) ?: 'karyawan') . '-attendance-'
                        . now()->format('YmdHis') . '-' . Str::lower(Str::random(6)) . '.' . $ext;
                    if (!$dry) {
                        $disk->copy($e->photos, $target);
                        // Tanpa event model: tidak membuat log aktivitas untuk ratusan karyawan sekaligus
                        DB::table('employees_tables')->where('id', $e->id)->whereNull('attendance_photos')
                            ->update(['attendance_photos' => $target, 'attendance_photos_updated_at' => now()]);
                    }
                    $copied++;
                }
            });

        $this->info(($dry ? 'Akan disalin: ' : 'Disalin: ') . $copied . ' karyawan.');
        if ($missing) {
            $this->warn('Foto profil tidak ditemukan di S3 (' . count($missing) . '): ' . implode(', ', array_slice($missing, 0, 30)) . (count($missing) > 30 ? ', ...' : ''));
        }
        $without = Employee::where('status', 'Active')->where(fn($q) => $q->whereNull('attendance_photos')->orWhere('attendance_photos', ''))->count();
        $this->line("Karyawan aktif tanpa foto absensi (absen di aplikasi dikunci): {$without}" . ($dry ? ' (sebelum disalin)' : ''));

        return self::SUCCESS;
    }
}
