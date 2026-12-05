<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Indikator dalam template KPI position. */
class KpiTemplateItem extends Model
{
    use HasUuids;

    protected $table = 'kpi_template_items';
    protected $fillable = ['template_id', 'name', 'description', 'unit', 'direction', 'weight', 'default_target', 'sort_order'];
    protected $casts = ['weight' => 'float', 'default_target' => 'float'];

    public const DIRECTIONS = ['higher' => 'Makin tinggi makin baik', 'lower' => 'Makin rendah makin baik'];
    public const UNITS = ['%', 'Rp', 'angka', 'hari', 'jam', 'kali'];

    public function template()
    {
        return $this->belongsTo(KpiTemplate::class, 'template_id');
    }
}
