<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Satu langkah persetujuan appraisal (manager -> hr -> director) dalam satu revisi. */
class AppraisalApproval extends Model
{
    use HasUuids;

    protected $table = 'appraisal_approvals';
    protected $guarded = ['id'];
    protected $casts = ['acted_at' => 'datetime'];

    public const STAGE_LABELS = [
        'manager'  => 'Atasan',
        'hr'       => 'HR',
        'director' => 'Direktur',
    ];

    public const STATUS_LABELS = [
        'waiting'  => 'Menunggu giliran',
        'pending'  => 'Perlu persetujuan',
        'approved' => 'Disetujui',
        'returned' => 'Dikembalikan',
        'voided'   => 'Batal',
    ];

    public function appraisal()
    {
        return $this->belongsTo(Appraisal::class);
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
