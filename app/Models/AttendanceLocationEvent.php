<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Ramsey\Uuid\Uuid;

/**
 * Satu kali karyawan keluar dari radius lokasi kerja selama jam kerja (antara check-in & check-out):
 * store (store_bound, store_id) atau titik absen (location_flexible, attendance_point_id).
 * Dibuat & ditutup oleh Api\AttendanceTrackingController; ditutup juga saat check-out.
 */
class AttendanceLocationEvent extends Model
{
    protected $table = 'attendance_location_events';
    public $incrementing = false;
    protected $keyType = 'string';

    public const NO_REASON = 'Tanpa keterangan';

    protected $fillable = [
        'employee_id', 'attendance_log_id', 'store_id', 'attendance_point_id', 'work_date', 'session',
        'left_at', 'left_latitude', 'left_longitude', 'left_distance', 'left_accuracy',
        'ended_at', 'ended_by', 'return_latitude', 'return_longitude', 'return_distance', 'max_distance',
        'reason', 'reason_source', 'reason_at', 'is_mock_location', 'device_id',
    ];

    protected $casts = [
        'work_date' => 'date', 'left_at' => 'datetime', 'ended_at' => 'datetime', 'reason_at' => 'datetime',
        'is_mock_location' => 'boolean', 'left_distance' => 'float', 'return_distance' => 'float',
        'max_distance' => 'float', 'left_accuracy' => 'float',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($m) {
            if (!$m->getKey()) $m->{$m->getKeyName()} = Uuid::uuid7()->toString();
        });
    }

    public function employee()      { return $this->belongsTo(Employee::class, 'employee_id', 'id'); }
    public function attendanceLog() { return $this->belongsTo(AttendanceLog::class, 'attendance_log_id', 'id'); }
    public function store()         { return $this->belongsTo(Stores::class, 'store_id', 'id'); }
    public function attendancePoint() { return $this->belongsTo(AttendancePoint::class, 'attendance_point_id', 'id'); }

    /** Tutup event: alasan kosong menjadi "Tanpa keterangan" (otomatis). */
    public function close(string $by, $at, ?float $lat = null, ?float $lng = null, ?float $distance = null): void
    {
        $data = [
            'ended_at' => $at, 'ended_by' => $by,
            'return_latitude' => $lat, 'return_longitude' => $lng, 'return_distance' => $distance,
        ];
        if (!$this->reason) {
            $data += ['reason' => self::NO_REASON, 'reason_source' => 'auto', 'reason_at' => $at];
        }
        $this->update($data);
    }

    public function durationMinutes(): ?int
    {
        return $this->ended_at ? (int) $this->left_at->diffInMinutes($this->ended_at) : null;
    }

    public function toApi(): array
    {
        return [
            'id'               => $this->id,
            'left_at'          => $this->left_at,
            'ended_at'         => $this->ended_at,
            'ended_by'         => $this->ended_by,
            'left_distance'    => $this->left_distance !== null ? (int) round($this->left_distance) : null,
            'max_distance'     => $this->max_distance !== null ? (int) round($this->max_distance) : null,
            'duration_minutes' => $this->durationMinutes(),
            'reason'           => $this->reason,
            'reason_source'    => $this->reason_source,
            'needs_reason'     => $this->reason === null,
        ];
    }
}
