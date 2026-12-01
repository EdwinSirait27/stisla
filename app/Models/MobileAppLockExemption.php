<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Karyawan yang tidak wajib membuka aplikasi mobile dengan sidik jari / PIN (lihat MobileAppSetting). */
class MobileAppLockExemption extends Model
{
    use HasUuids;

    protected $table = 'mobile_app_lock_exemptions';

    protected $fillable = ['employee_id', 'reason', 'created_by'];

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }
}
