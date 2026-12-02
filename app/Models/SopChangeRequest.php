<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Usulan SOP baru, revisi, atau pencabutan dari karyawan. Ditinjau oleh pemegang ManageSop. */
class SopChangeRequest extends Model
{
    use HasUuids;

    protected $table = 'sop_change_requests';

    protected $fillable = ['sop_id', 'type', 'title', 'reason', 'proposed_by', 'status', 'reviewed_by', 'reviewed_at', 'review_note', 'sop_version_id'];

    protected $casts = ['reviewed_at' => 'datetime'];

    public const TYPE_LABELS = ['new' => 'SOP baru', 'revision' => 'Revisi', 'obsolete' => 'Pencabutan'];
    public const STATUS_LABELS = ['open' => 'Menunggu ditinjau', 'accepted' => 'Diterima', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan'];

    public function sop()      { return $this->belongsTo(Sop::class, 'sop_id'); }
    public function proposer() { return $this->belongsTo(Employee::class, 'proposed_by'); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function version()  { return $this->belongsTo(SopVersion::class, 'sop_version_id'); }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
