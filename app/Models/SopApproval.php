<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu langkah persetujuan SOP (sama seperti SkLetterApproval / DocumentApproval).
 * waiting (belum giliran) → pending (giliran) → approved / returned; sisanya voided saat
 * dikembalikan, diajukan ulang, atau dibatalkan.
 */
class SopApproval extends Model
{
    use HasUuids;

    protected $table = 'sop_approvals';

    protected $fillable = ['sop_version_id', 'employee_id', 'sequence', 'round', 'status', 'signature_path', 'note', 'acted_at', 'notified_at'];

    protected $casts = ['acted_at' => 'datetime', 'notified_at' => 'datetime', 'sequence' => 'integer', 'round' => 'integer'];

    public const STATUS_LABELS = [
        'waiting'  => 'Menunggu giliran',
        'pending'  => 'Perlu persetujuan',
        'approved' => 'Disetujui',
        'returned' => 'Dikembalikan',
        'voided'   => 'Tidak berlaku',
    ];

    public function version()  { return $this->belongsTo(SopVersion::class, 'sop_version_id'); }
    public function employee() { return $this->belongsTo(Employee::class, 'employee_id'); }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
