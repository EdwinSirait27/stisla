<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Pengaturan Annual Leave (satu baris, id = 1). Jatah lebih besar (grading_days) untuk karyawan yang
 * gradingnya dicentang (grading_ids); karyawan lain mendapat regular_days. Diubah lewat halaman Pengaturan Annual Leave
 * (AnnualLeaveSettingController, permission ManageAnnualLeaveSetting) dan dipakai command
 * leave:anniversary (GiveAnnualLeave).
 *
 * Yang BUKAN pengaturan (aturan bisnis, tetap di kode): hanya karyawan berstatus Active yang diberi,
 * satu saldo per karyawan per tahun kalender (tidak pernah dobel), saldo yang sudah diberikan tidak
 * diubah saat pengaturan berubah.
 *
 * Kalau tabel/baris belum ada (migrasi belum jalan), DEFAULTS dipakai: sama dengan nilai hardcode lama.
 */
class AnnualLeaveSetting extends Model
{
    protected $table = 'annual_leave_settings';

    /** Jenis cuti Annual Leave (leave_types_tables). */
    public const LEAVE_TYPE_ID = '019ab134-12f3-73ab-a003-d096b76b25f0';

    public const DEFAULTS = [
        'regular_days'      => 12,
        'grading_days'      => 15,
        'grading_ids'       => [],
        'min_tenure_months' => 12,
        'excluded_statuses' => ['DW', 'ON JOB TRAINING'],
    ];

    /** Status kepegawaian yang bisa dikecualikan: nilai simpan (huruf besar) => label. */
    public const STATUS_OPTIONS = ['PKWT' => 'PKWT', 'PKWTT' => 'PKWTT', 'DW' => 'DW', 'ON JOB TRAINING' => 'On Job Training'];

    protected $fillable = ['regular_days', 'grading_days', 'grading_ids', 'min_tenure_months', 'excluded_statuses', 'updated_by'];

    protected $casts = [
        'regular_days'      => 'float',
        'grading_days'      => 'float',
        'grading_ids'       => 'array',
        'min_tenure_months' => 'integer',
        'excluded_statuses' => 'array',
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

    /** Status dikecualikan, huruf besar (data status_employee campur huruf besar/kecil). */
    public function excluded(): array
    {
        return array_map('strtoupper', $this->excluded_statuses ?? []);
    }

    /** Grading yang mendapat jatah grading_days. */
    public function gradingIds(): array
    {
        return array_values($this->grading_ids ?? []);
    }

    /** Jatah hari untuk satu karyawan: grading dicentang → grading_days, selain itu regular_days. */
    public function daysFor(Employee $employee): float
    {
        return in_array($employee->grading_id, $this->gradingIds(), true) ? $this->grading_days : $this->regular_days;
    }

    /** Tanggal bergabung paling lambat supaya masa kerjanya cukup pada $at. */
    public function joinedOnOrBefore(?Carbon $at = null): Carbon
    {
        return ($at ?? now())->copy()->subMonthsNoOverflow($this->min_tenure_months)->endOfDay();
    }

    /** Karyawan yang berhak diberi Annual Leave saat ini: Active, masa kerja cukup, status tidak dikecualikan. */
    public function eligibleQuery(?Carbon $at = null): Builder
    {
        $excluded = $this->excluded();

        return Employee::query()
            ->whereNull('employees_tables.deleted_at')
            ->where('status', 'Active')
            ->whereNotNull('join_date')
            ->whereDate('join_date', '<=', $this->joinedOnOrBefore($at))
            ->when($excluded, fn($q) => $q->where(fn($w) => $w
                ->whereNull('status_employee')
                ->orWhereNotIn(DB::raw('UPPER(status_employee)'), $excluded)));
    }

    public static function num($value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }
}
