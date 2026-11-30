<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Ramsey\Uuid\Uuid;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Titik absen (Attendance Mobile Setting) untuk karyawan attendance_type location_flexible.
 * Karyawan hanya bisa absen lewat aplikasi di radius titik yang ditugaskan kepadanya.
 */
class AttendancePoint extends Model
{
    use LogsActivity;

    protected $table = 'attendance_points';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = ['name', 'address', 'latitude', 'longitude', 'radius', 'is_active', 'notes', 'created_by'];

    protected $casts = ['latitude' => 'float', 'longitude' => 'float', 'radius' => 'integer', 'is_active' => 'boolean'];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($m) {
            if (!$m->getKey()) $m->{$m->getKeyName()} = Uuid::uuid7()->toString();
        });
    }

    public function employees()
    {
        return $this->belongsToMany(Employee::class, 'attendance_point_employee', 'attendance_point_id', 'employee_id')
            ->using(AttendancePointEmployee::class)->withTimestamps();
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'address' => $this->address,
            'latitude' => $this->latitude, 'longitude' => $this->longitude, 'radius' => $this->radius,
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'address', 'latitude', 'longitude', 'radius', 'is_active'])
            ->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('attendance_point')
            ->setDescriptionForEvent(function (string $event) {
                $actor = auth()->user()?->employee?->employee_name ?? 'Sistem';
                $verb = ['created' => 'dibuat', 'updated' => 'diubah', 'deleted' => 'dihapus'][$event] ?? $event;
                if ($event === 'updated' && $this->wasChanged('is_active')) $verb = $this->is_active ? 'diaktifkan' : 'dinonaktifkan';
                return "Titik absen {$this->name} {$verb} oleh {$actor}";
            });
    }
}

