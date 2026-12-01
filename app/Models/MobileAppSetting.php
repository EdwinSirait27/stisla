<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan aplikasi mobile (satu baris, id = 1), diubah HR lewat halaman Mobile App Setting
 * (MobileAppSettingController, permission ManageMobileAppSetting). Dibaca aplikasi lewat
 * GET /api/mobile/app-settings (Api\AppSettingController).
 *
 * Kalau tabel/baris belum ada (migrasi belum jalan), DEFAULTS dipakai.
 */
class MobileAppSetting extends Model
{
    protected $table = 'mobile_app_settings';

    public const DEFAULTS = [
        'app_lock_enabled'       => true,
        'app_lock_grace_seconds' => 30,
    ];

    /** Pilihan jeda (detik) sebelum aplikasi terkunci lagi setelah ditinggal ke background. */
    public const GRACE_OPTIONS = [
        0   => 'Langsung',
        30  => '30 detik',
        60  => '1 menit',
        300 => '5 menit',
        900 => '15 menit',
    ];

    protected $fillable = ['app_lock_enabled', 'app_lock_grace_seconds', 'updated_by'];

    protected $casts = [
        'app_lock_enabled'       => 'boolean',
        'app_lock_grace_seconds' => 'integer',
    ];

    private static ?self $cached = null;

    public static function current(): self
    {
        if (self::$cached) return self::$cached;

        $setting = null;
        try {
            $setting = self::find(1);
        } catch (\Throwable $e) {
            // tabel belum ada: pakai default
        }

        return self::$cached = $setting ?? new self(self::DEFAULTS);
    }

    public static function forgetCurrent(): void
    {
        self::$cached = null;
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by', 'id');
    }

    /**
     * Aturan kunci aplikasi untuk satu karyawan: wajib kalau kunci aktif dan karyawan tidak dikecualikan.
     * @return array{required: bool, grace_seconds: int, exempt: bool}
     */
    public function appLockFor(?string $employeeId): array
    {
        $exempt = false;
        if ($employeeId) {
            try {
                $exempt = MobileAppLockExemption::where('employee_id', $employeeId)->exists();
            } catch (\Throwable $e) {
                // tabel belum ada
            }
        }

        return [
            'required'      => $this->app_lock_enabled && !$exempt,
            'grace_seconds' => $this->app_lock_grace_seconds,
            'exempt'        => $exempt,
        ];
    }
}
