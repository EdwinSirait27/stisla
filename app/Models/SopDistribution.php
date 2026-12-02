<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** SOP yang diterima satu karyawan untuk satu versi, beserta bukti baca & konfirmasi. */
class SopDistribution extends Model
{
    use HasUuids;

    protected $table = 'sop_distributions';

    protected $fillable = [
        'sop_version_id', 'employee_id', 'source', 'distributed_at', 'due_at', 'read_at', 'acknowledged_at',
        'acknowledged_via', 'reminded_at', 'reminder_count', 'removed_at', 'created_by',
    ];

    protected $casts = [
        'distributed_at'  => 'datetime',
        'due_at'          => 'date',
        'read_at'         => 'datetime',
        'acknowledged_at' => 'datetime',
        'reminded_at'     => 'datetime',
        'removed_at'      => 'datetime',
        'reminder_count'  => 'integer',
    ];

    public const SOURCE_LABELS = [
        'scope'  => 'Dari scope saat terbit',
        'manual' => 'Ditambahkan manual',
        'auto'   => 'Otomatis (karyawan baru / mutasi)',
    ];

    public function version()  { return $this->belongsTo(SopVersion::class, 'sop_version_id'); }
    public function employee() { return $this->belongsTo(Employee::class, 'employee_id'); }
    public function creator()  { return $this->belongsTo(User::class, 'created_by'); }

    /** Masih aktif (belum dikeluarkan dari distribusi). */
    public function scopeActive($q)
    {
        return $q->whereNull('removed_at');
    }

    /** Status untuk laporan: acknowledged, overdue, read, unread. */
    public function getStateAttribute(): string
    {
        if ($this->acknowledged_at) return 'acknowledged';
        if ($this->due_at && $this->due_at->lt(today())) return 'overdue';
        return $this->read_at ? 'read' : 'unread';
    }

    public const STATE_LABELS = [
        'acknowledged' => 'Sudah konfirmasi',
        'overdue'      => 'Lewat batas',
        'read'         => 'Dibuka, belum konfirmasi',
        'unread'       => 'Belum dibuka',
    ];
}
