<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Kelompok faktor appraisal. supervisor_only: hanya dinilai untuk karyawan yang punya bawahan. */
class AppraisalCategory extends Model
{
    use HasUuids;

    protected $table = 'appraisal_categories';
    protected $fillable = ['name', 'supervisor_only', 'sort_order', 'is_active'];
    protected $casts = ['supervisor_only' => 'boolean', 'is_active' => 'boolean'];

    public function factors()
    {
        return $this->hasMany(AppraisalFactor::class, 'category_id')->orderBy('sort_order')->orderBy('name');
    }
}
