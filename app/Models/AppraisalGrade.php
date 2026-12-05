<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Batas kinerja keseluruhan: rata-rata <= max_score masuk grade ini (dicek urut max_score naik). */
class AppraisalGrade extends Model
{
    use HasUuids;

    protected $table = 'appraisal_grades';
    protected $fillable = ['label', 'max_score', 'sort_order'];
    protected $casts = ['max_score' => 'float'];

    public static function ordered()
    {
        return static::orderBy('max_score')->orderBy('sort_order')->get();
    }

    public static function labelFor(?float $score): ?string
    {
        if ($score === null) return null;
        $grades = static::ordered();
        return $grades->first(fn($g) => round($score, 2) <= $g->max_score)?->label ?? $grades->last()?->label;
    }
}
