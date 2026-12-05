<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Salinan satu faktor saat appraisal dibuat, beserta nilai 1-5 dari penilai. */
class AppraisalScore extends Model
{
    use HasUuids;

    protected $table = 'appraisal_scores';
    protected $guarded = ['id'];
    protected $casts = ['levels' => 'array', 'supervisor_only' => 'boolean', 'weight' => 'float', 'score' => 'integer'];

    public function appraisal()
    {
        return $this->belongsTo(Appraisal::class);
    }
}
