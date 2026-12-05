<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Alamat email luar tujuan external memo (diisi manual). */
class MemoExternalRecipient extends Model
{
    use HasUuids;

    protected $table = 'memo_external_recipients';
    protected $guarded = ['id'];
    protected $casts = ['queued_at' => 'datetime'];

    public function memo()
    {
        return $this->belongsTo(Memo::class);
    }
}
