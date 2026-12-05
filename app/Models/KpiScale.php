<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Konversi capaian (%) ke skor 1-5: capaian >= min_achievement mendapat skor ini. */
class KpiScale extends Model
{
    use HasUuids;

    protected $table = 'kpi_scales';
    protected $fillable = ['min_achievement', 'score', 'label'];
    protected $casts = ['min_achievement' => 'float', 'score' => 'integer'];

    public static function ordered()
    {
        return static::orderByDesc('min_achievement')->get();
    }
}
