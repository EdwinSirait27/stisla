<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Training yang wajib diikuti satu karyawan, beserta kemajuannya (dibuka, percobaan kuis, selesai). */
class TrainingAssignment extends Model
{
    use HasUuids;

    protected $table = 'training_assignments';

    protected $fillable = [
        'training_id', 'employee_id', 'source', 'assigned_at', 'due_at', 'opened_at', 'completed_at', 'completed_via',
        'completed_revision', 'best_score', 'attempts', 'reminded_at', 'removed_at', 'created_by',
    ];

    protected $casts = [
        'assigned_at'  => 'datetime',
        'due_at'       => 'date',
        'opened_at'    => 'datetime',
        'completed_at' => 'datetime',
        'reminded_at'  => 'datetime',
        'removed_at'   => 'datetime',
        'best_score'   => 'integer',
        'attempts'     => 'integer',
        'completed_revision' => 'integer',
    ];

    public const STATE_LABELS = [
        'completed'   => 'Selesai',
        'failed'      => 'Tidak lulus',
        'overdue'     => 'Lewat batas',
        'in_progress' => 'Sedang belajar',
        'new'         => 'Belum dibuka',
    ];

    public const SOURCE_LABELS = [
        'scope'  => 'Dari scope saat terbit',
        'manual' => 'Ditambahkan manual',
        'auto'   => 'Otomatis (karyawan baru / mutasi)',
    ];

    public function training() { return $this->belongsTo(Training::class); }
    public function employee() { return $this->belongsTo(Employee::class, 'employee_id'); }
    public function attemptsLog() { return $this->hasMany(TrainingAttempt::class, 'training_assignment_id')->latest(); }

    public function scopeActive($q)
    {
        return $q->whereNull('removed_at');
    }

    /** Percobaan kuis sudah habis tanpa lulus. */
    public function outOfAttempts(?Training $training = null): bool
    {
        $training ??= $this->training;
        return !$this->completed_at && $training->max_attempts && $this->attempts >= $training->max_attempts;
    }

    /** completed | failed | overdue | in_progress | new */
    public function getStateAttribute(): string
    {
        if ($this->completed_at) return 'completed';
        if ($this->relationLoaded('training') && $this->outOfAttempts()) return 'failed';
        if ($this->due_at && $this->due_at->lt(today())) return 'overdue';
        return $this->opened_at || $this->attempts ? 'in_progress' : 'new';
    }
}
