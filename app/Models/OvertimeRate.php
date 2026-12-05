<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Rate lembur Cash untuk satu company atau satu karyawan (pengecualian), berlaku mulai effective_from.
 * Penentuan rate & perhitungan nominal di App\Services\OvertimeRateService.
 */
class OvertimeRate extends Model
{
    use HasUuids;

    protected $table = 'overtime_rates';
    protected $fillable = ['company_id', 'employee_id', 'effective_from', 'rate_per_hour', 'method', 'first_hours', 'first_multiplier', 'next_multiplier',
        'holiday_method', 'holiday_on_off', 'holiday_on_public', 'holiday_first_hours', 'holiday_first_multiplier',
        'holiday_second_hours', 'holiday_second_multiplier', 'holiday_next_multiplier', 'note', 'created_by', 'updated_by'];
    protected $casts = [
        'effective_from'   => 'date',
        'rate_per_hour'    => 'float',
        'first_hours'      => 'float',
        'first_multiplier' => 'float',
        'next_multiplier'  => 'float',
        'holiday_on_off'            => 'boolean',
        'holiday_on_public'         => 'boolean',
        'holiday_first_hours'       => 'float',
        'holiday_first_multiplier'  => 'float',
        'holiday_second_hours'      => 'float',
        'holiday_second_multiplier' => 'float',
        'holiday_next_multiplier'   => 'float',
    ];

    public const METHODS = [
        'flat'   => 'Flat (rate x jam)',
        'tiered' => 'Bertingkat (pengali jam pertama & berikutnya)',
    ];

    public const HOLIDAY_METHODS = [
        'same'   => 'Sama dengan hari kerja',
        'tiered' => 'Pengali khusus hari libur (3 tingkat)',
    ];

    /** Roster day_type yang dihitung sebagai hari libur untuk rate ini. */
    public function holidayDayTypes(): array
    {
        if ($this->holiday_method !== 'tiered') return [];
        return array_values(array_filter([
            $this->holiday_on_off ? 'Off' : null,
            $this->holiday_on_public ? 'Public Holiday' : null,
        ]));
    }

    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'id');
    }

    /** Nama sasaran rate untuk log & tampilan. */
    public function getTargetLabelAttribute(): string
    {
        return $this->employee_id
            ? 'karyawan ' . ($this->employee?->employee_name ?? '-')
            : 'company ' . ($this->company?->name ?? '-');
    }
}
