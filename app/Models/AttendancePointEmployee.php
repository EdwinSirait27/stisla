<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;
use Ramsey\Uuid\Uuid;

class AttendancePointEmployee extends Pivot
{
    protected $table = 'attendance_point_employee';
    public $incrementing = false;
    protected $keyType = 'string';

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($m) {
            if (!$m->getKey()) $m->{$m->getKeyName()} = Uuid::uuid7()->toString();
        });
    }
}
