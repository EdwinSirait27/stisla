<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Faktor penilaian dengan uraian nilai 1 (melampaui harapan) s/d 5 (sangat perlu perbaikan). */
class AppraisalFactor extends Model
{
    use HasUuids;

    protected $table = 'appraisal_factors';
    protected $fillable = ['category_id', 'name', 'description', 'level_1', 'level_2', 'level_3', 'level_4', 'level_5', 'weight', 'sort_order', 'is_active'];
    protected $casts = ['is_active' => 'boolean', 'weight' => 'float'];

    public function category()
    {
        return $this->belongsTo(AppraisalCategory::class, 'category_id');
    }

    public function levels(): array
    {
        return [$this->level_1, $this->level_2, $this->level_3, $this->level_4, $this->level_5];
    }
}
