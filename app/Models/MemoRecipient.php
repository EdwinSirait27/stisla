<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Karyawan penerima memo: role "to" (kepada, internal memo) atau "cc" (tembusan). */
class MemoRecipient extends Model
{
    use HasUuids;

    protected $table = 'memo_recipients';
    protected $guarded = ['id'];
    protected $casts = ['read_at' => 'datetime', 'notified_at' => 'datetime'];

    public function memo()
    {
        return $this->belongsTo(Memo::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'id');
    }
}
