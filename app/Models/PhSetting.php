<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan Public Holiday (satu baris, id = 1). Diubah lewat halaman PH Setting
 * (PhSettingController, permission ManagePhSetting). Satu sumber untuk semua tempat yang memakai aturan PH:
 * roster (manual, bulk, import, auto roster), sinkron hari libur, rekap fingerprint & absensi mobile,
 * kalender libur di aplikasi, dan notifikasi hari libur.
 *
 * Yang BUKAN pengaturan (aturan bisnis, tetap di kode): periode ditutup tanggal 25 (periode payroll),
 * PH mengikuti agama (Hindu / Non Hindu / All), saldo PH hanya sah kalau karyawan terbukti masuk di hari PH.
 *
 * Kalau tabel/baris belum ada (migrasi belum jalan), DEFAULTS dipakai: sama dengan nilai hardcode lama.
 */
class PhSetting extends Model
{
    protected $table = 'ph_settings';

    public const DEFAULTS = [
        'validity_periods'      => 2,
        'excluded_statuses'     => ['DW'],
        'sunday_void_store_ids' => [
            '019623ad-de58-7368-8873-e3cbff2b0aff',
            '019a230d-6146-7001-848d-046ccdbdf163',
            '019963a7-cdb8-7002-b10b-163645c199d0',
        ],
    ];

    /** Status kepegawaian: nilai simpan (huruf besar) => label. */
    public const STATUS_OPTIONS = AnnualLeaveSetting::STATUS_OPTIONS;

    protected $fillable = ['validity_periods', 'excluded_statuses', 'sunday_void_store_ids', 'updated_by'];

    protected $casts = [
        'validity_periods'      => 'integer',
        'excluded_statuses'     => 'array',
        'sunday_void_store_ids' => 'array',
    ];

    private static ?self $cached = null;

    public static function current(): self
    {
        if (self::$cached) {
            return self::$cached;
        }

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

    /** Status yang tidak mendapat PH, huruf besar (data status_employee campur huruf besar/kecil). */
    public function excluded(): array
    {
        return array_map(fn($s) => strtoupper(trim($s)), $this->excluded_statuses ?? []);
    }

    /** Apakah karyawan dengan status ini mendapat PH. */
    public static function eligible(?string $statusEmployee): bool
    {
        return !in_array(strtoupper(trim((string) $statusEmployee)), self::current()->excluded(), true);
    }

    /** Lokasi (stores_tables.id) yang PH hari Minggu-nya hangus. */
    public static function sundayVoidStoreIds(): array
    {
        return array_values(self::current()->sunday_void_store_ids ?? []);
    }

    public static function voidsSunday(?string $storeId): bool
    {
        return $storeId !== null && in_array($storeId, self::sundayVoidStoreIds(), true);
    }

    /** Akhir periode (tanggal 25) yang memuat $date. Periode: 26 bulan lalu s/d 25 bulan ini. */
    public static function periodEnd($date): Carbon
    {
        $date = Carbon::parse($date);

        return $date->day >= 26
            ? $date->copy()->startOfMonth()->addMonthNoOverflow()->day(25)
            : $date->copy()->day(25);
    }

    /** Batas pakai saldo PH tukar: akhir periode tanggal PH + validity_periods periode. */
    public function expiryFor($phDate, ?int $periods = null): Carbon
    {
        return self::periodEnd($phDate)->addMonthsNoOverflow($periods ?? $this->validity_periods)->startOfDay();
    }
}
