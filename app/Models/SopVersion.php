<?php

namespace App\Models;

use App\Support\RichText;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu revisi SOP. Alur status (sama seperti SK / berita acara):
 *   draft → pending → approved → published → superseded
 *   pending → revision (dikembalikan) → pending (diajukan ulang, round naik)
 *   draft / pending / revision → cancelled
 *
 * content_type editor: isi di body (HTML TinyMCE yang sudah disaring RichText).
 * content_type file:   file asli di file_path (PDF atau Word .docx). Untuk Word, body berisi hasil
 *                      konversi ke HTML supaya bisa dibaca di viewer terproteksi.
 */
class SopVersion extends Model
{
    use HasUuids;

    protected $table = 'sop_versions';

    protected $fillable = [
        'sop_id', 'revision_no', 'content_type', 'body', 'file_path', 'file_name', 'file_mime', 'file_size',
        'pdf_path', 'change_summary', 'status', 'approver_ids', 'round', 'effective_date', 'requires_ack',
        'ack_due_days', 'submitted_at', 'approved_at', 'published_at', 'published_by', 'superseded_at', 'created_by',
    ];

    protected $casts = [
        'approver_ids'   => 'array',
        'effective_date' => 'date',
        'requires_ack'   => 'boolean',
        'submitted_at'   => 'datetime',
        'approved_at'    => 'datetime',
        'published_at'   => 'datetime',
        'superseded_at'  => 'datetime',
        'revision_no'    => 'integer',
        'round'          => 'integer',
        'ack_due_days'   => 'integer',
        'file_size'      => 'integer',
    ];

    public const STATUS_LABELS = [
        'draft'      => 'Draf',
        'pending'    => 'Menunggu persetujuan',
        'revision'   => 'Perlu revisi',
        'approved'   => 'Disetujui, belum terbit',
        'published'  => 'Berlaku',
        'superseded' => 'Diganti revisi baru',
        'cancelled'  => 'Dibatalkan',
    ];

    /** Versi yang masih dikerjakan; satu SOP hanya boleh punya satu. */
    public const OPEN = ['draft', 'pending', 'revision', 'approved'];
    /** Bisa diubah isinya oleh pembuat / ManageSop. */
    public const EDITABLE = ['draft', 'revision'];

    public function sop()          { return $this->belongsTo(Sop::class, 'sop_id'); }
    public function creator()      { return $this->belongsTo(User::class, 'created_by'); }
    public function publisher()    { return $this->belongsTo(User::class, 'published_by'); }
    public function approvals()    { return $this->hasMany(SopApproval::class, 'sop_version_id')->orderBy('round')->orderBy('sequence'); }
    public function scopes()       { return $this->hasMany(SopScope::class, 'sop_version_id'); }
    public function distributions(){ return $this->hasMany(SopDistribution::class, 'sop_version_id'); }
    public function attachments()  { return $this->hasMany(SopAttachment::class, 'sop_version_id')->orderBy('sort_order')->orderBy('created_at'); }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    /** "Rev. 00", "Rev. 01", ... */
    public function getRevisionLabelAttribute(): string
    {
        return 'Rev. ' . str_pad((string) $this->revision_no, 2, '0', STR_PAD_LEFT);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE, true);
    }

    /** File asli berupa PDF (ditampilkan dengan PDF.js). */
    public function isPdf(): bool
    {
        return $this->content_type === 'file' && $this->file_mime === 'application/pdf';
    }

    /** Isi HTML untuk dibaca: editor, atau hasil konversi Word. */
    public function bodyHtml(): string
    {
        return RichText::toHtml($this->body);
    }

    public function hasReadableBody(): bool
    {
        return trim(RichText::plain($this->body)) !== '';
    }

    /** Langkah approval yang sedang menunggu (putaran terakhir). */
    public function currentStep(): ?SopApproval
    {
        return $this->approvals()->getQuery()->reorder()->where('status', 'pending')
            ->orderByDesc('round')->orderBy('sequence')->first();
    }

    /** Langkah approval putaran berjalan, urut. */
    public function currentSteps()
    {
        return $this->approvals->where('round', $this->round)->sortBy('sequence')->values();
    }
}
