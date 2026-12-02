<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Lampiran satu versi SOP (formulir, flowchart, contoh). Revisi baru menyalin barisnya, bukan filenya. */
class SopAttachment extends Model
{
    use HasUuids;

    protected $table = 'sop_attachments';
    protected $fillable = ['sop_version_id', 'title', 'path', 'original_name', 'mime', 'size', 'sort_order'];
    protected $casts = ['size' => 'integer', 'sort_order' => 'integer'];

    public function version() { return $this->belongsTo(SopVersion::class, 'sop_version_id'); }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }
}
