<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Periode KPI, dibuat HR dengan tanggal bebas (bulanan, kuartalan, tahunan).
 * Karyawan bisa mengisi & mengajukan dari start_date sampai submit_until.
 */
class KpiPeriod extends Model
{
    use HasUuids;

    protected $table = 'kpi_periods';
    protected $fillable = ['name', 'start_date', 'end_date', 'submit_until', 'achievement_cap', 'is_active', 'note'];
    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'submit_until' => 'date', 'is_active' => 'boolean', 'achievement_cap' => 'integer'];

    /** Periode aktif yang sedang bisa diisi hari ini. */
    public function scopeOpen($query)
    {
        $today = today()->toDateString();
        return $query->where('is_active', true)->whereDate('start_date', '<=', $today)->whereDate('submit_until', '>=', $today);
    }

    public function isOpen(): bool
    {
        return $this->is_active && today()->betweenIncluded($this->start_date, $this->submit_until);
    }

    public function kpis()
    {
        return $this->hasMany(Kpi::class, 'period_id');
    }
}
