<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Satu langkah approval memo (berurutan per putaran). */
class MemoApproval extends Model
{
    use HasUuids;

    protected $table = 'memo_approvals';
    protected $guarded = ['id'];
    protected $casts = ['acted_at' => 'datetime', 'notified_at' => 'datetime', 'is_superior' => 'boolean'];

    public const STATUS_LABELS = [
        'waiting'  => 'Menunggu giliran',
        'pending'  => 'Perlu persetujuan',
        'approved' => 'Disetujui',
        'returned' => 'Dikembalikan untuk revisi',
        'voided'   => 'Batal (diajukan ulang)',
    ];

    public function memo()
    {
        return $this->belongsTo(Memo::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'id');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
