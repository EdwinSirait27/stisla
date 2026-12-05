<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Jadwal dibukanya pengajuan appraisal (tanggal mulai s/d selesai, inklusif). */
class AppraisalPeriod extends Model
{
    use HasUuids;

    protected $table = 'appraisal_periods';
    protected $fillable = ['name', 'start_date', 'end_date', 'effective_date', 'is_active', 'note'];
    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'effective_date' => 'date', 'is_active' => 'boolean'];

    /** Periode aktif yang sedang dibuka hari ini. */
    public function scopeOpen($query)
    {
        $today = today()->toDateString();
        return $query->where('is_active', true)->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today);
    }

    public function isOpen(): bool
    {
        return $this->is_active && today()->betweenIncluded($this->start_date, $this->end_date);
    }

    public function appraisals()
    {
        return $this->hasMany(Appraisal::class, 'period_id');
    }
}
