<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Salinan satu indikator di KPI karyawan, beserta target, realisasi, capaian dan skor. */
class KpiItem extends Model
{
    use HasUuids;

    protected $table = 'kpi_items';
    protected $guarded = ['id'];
    protected $casts = ['weight' => 'float', 'target' => 'float', 'actual' => 'float', 'achievement' => 'float', 'score' => 'integer'];

    public function kpi()
    {
        return $this->belongsTo(Kpi::class);
    }
}
