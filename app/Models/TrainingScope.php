<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Satu baris target training. Tipe & cara menggabungkannya sama dengan SopScope (SopScopeResolver). */
class TrainingScope extends Model
{
    use HasUuids;

    protected $table = 'training_scopes';
    protected $fillable = ['training_id', 'scope_type', 'scope_id', 'scope_value', 'is_exclude'];
    protected $casts = ['is_exclude' => 'boolean'];

    public function training() { return $this->belongsTo(Training::class); }
}
