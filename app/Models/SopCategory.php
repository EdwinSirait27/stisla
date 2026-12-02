<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Kategori SOP. `prefix` membentuk nomor SOP: SOP-{prefix}-001. */
class SopCategory extends Model
{
    use HasUuids;

    protected $table = 'sop_categories';
    protected $fillable = ['name', 'prefix', 'description', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];

    public function sops()
    {
        return $this->hasMany(Sop::class, 'sop_category_id');
    }
}
