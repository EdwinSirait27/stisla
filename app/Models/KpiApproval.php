<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Satu langkah persetujuan KPI (atasan -> HR) dalam satu revisi. */
class KpiApproval extends Model
{
    use HasUuids;

    protected $table = 'kpi_approvals';
    protected $guarded = ['id'];
    protected $casts = ['acted_at' => 'datetime'];

    public const STAGE_LABELS = ['manager' => 'Atasan', 'hr' => 'HR'];
    public const STATUS_LABELS = [
        'waiting'  => 'Menunggu giliran',
        'pending'  => 'Perlu persetujuan',
        'approved' => 'Disetujui',
        'returned' => 'Dikembalikan',
        'voided'   => 'Batal',
    ];

    public function kpi()
    {
        return $this->belongsTo(Kpi::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'id');
    }

    public function getStageLabelAttribute(): string
    {
        return self::STAGE_LABELS[$this->stage] ?? $this->stage;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
