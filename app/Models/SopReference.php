<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** SOP terkait (related_sop_id) atau referensi luar (regulasi, standar). */
class SopReference extends Model
{
    use HasUuids;

    protected $table = 'sop_references';
    protected $fillable = ['sop_id', 'related_sop_id', 'external_title', 'external_url', 'note'];

    public function sop()        { return $this->belongsTo(Sop::class, 'sop_id'); }
    public function relatedSop() { return $this->belongsTo(Sop::class, 'related_sop_id'); }
}
