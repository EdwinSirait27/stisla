<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Lampiran training: file di S3 (kind file) atau tautan luar seperti video YouTube / Google Drive (kind link). */
class TrainingAttachment extends Model
{
    use HasUuids;

    protected $table = 'training_attachments';
    protected $fillable = ['training_id', 'kind', 'title', 'path', 'url', 'original_name', 'mime', 'size', 'sort_order'];
    protected $casts = ['size' => 'integer', 'sort_order' => 'integer'];

    /** Ekstensi → MIME yang boleh diunggah sebagai lampiran. */
    public const MIMES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
        'pdf' => 'application/pdf',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'mp4' => 'video/mp4',
    ];

    public function training() { return $this->belongsTo(Training::class); }

    public function isLink(): bool  { return $this->kind === 'link'; }
    public function isImage(): bool { return str_starts_with((string) $this->mime, 'image/'); }
    public function isPdf(): bool   { return $this->mime === 'application/pdf'; }
    public function isVideo(): bool { return str_starts_with((string) $this->mime, 'video/'); }

    /** image | pdf | video | office | link: menentukan cara ditampilkan. */
    public function getViewKindAttribute(): string
    {
        return match (true) {
            $this->isLink()  => 'link',
            $this->isImage() => 'image',
            $this->isPdf()   => 'pdf',
            $this->isVideo() => 'video',
            default          => 'office',
        };
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->title ?: ($this->original_name ?: ($this->url ?? 'Lampiran'));
    }

    public function getIconAttribute(): string
    {
        return match ($this->view_kind) {
            'link'  => 'fa-link',
            'image' => 'fa-image',
            'pdf'   => 'fa-file-pdf',
            'video' => 'fa-file-video',
            default => match (strtolower(pathinfo((string) $this->original_name, PATHINFO_EXTENSION))) {
                'xlsx' => 'fa-file-excel', 'pptx' => 'fa-file-powerpoint', default => 'fa-file-word',
            },
        };
    }
}
