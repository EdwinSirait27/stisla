<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Template KPI untuk satu position. */
class KpiTemplate extends Model
{
    use HasUuids;

    protected $table = 'kpi_templates';
    protected $fillable = ['position_id', 'note', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];

    public function position()
    {
        return $this->belongsTo(Position::class, 'position_id', 'id');
    }

    public function items()
    {
        return $this->hasMany(KpiTemplateItem::class, 'template_id')->orderBy('sort_order');
    }
}
