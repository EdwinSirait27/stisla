<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Internal / external memo dengan approval berurutan. Alur di App\Services\MemoService.
 * Nomor mengikuti format berita acara: 001/IM-{nickname perusahaan}/{bulan romawi}/{tahun} (EM untuk external).
 */
class Memo extends Model
{
    use HasUuids;

    protected $table = 'memos';
    protected $guarded = ['id', 'document_number'];
    protected $casts = ['submitted_at' => 'datetime', 'completed_at' => 'datetime', 'round' => 'integer'];

    public const TYPES = [
        'internal' => ['label' => 'Internal memo', 'code' => 'IM', 'create' => 'CreateInternalMemo', 'manage' => 'ManageInternalMemo'],
        'external' => ['label' => 'External memo', 'code' => 'EM', 'create' => 'CreateExternalMemo', 'manage' => 'ManageExternalMemo'],
    ];

    public const IN_APPROVAL = ['pending', 'in_review'];

    public const STATUS_LABELS = [
        'pending'   => 'Menunggu persetujuan',
        'in_review' => 'Disetujui sebagian',
        'revision'  => 'Perlu revisi',
        'approved'  => 'Disetujui',
        'cancelled' => 'Dibatalkan',
    ];

    private const ROMAN = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    /** Dipanggil di dalam transaksi: urutan per jenis, per perusahaan, per bulan. */
    public static function nextDocumentNumber(string $type, ?Company $company, ?Carbon $date = null): string
    {
        $date ??= now();
        $nick = strtoupper(trim((string) ($company?->nickname ?: 'MJM')));
        $suffix = '/' . self::TYPES[$type]['code'] . "-{$nick}/" . self::ROMAN[$date->month] . "/{$date->year}";

        $last = static::where('document_number', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], $suffix))
            ->lockForUpdate()
            ->orderByRaw('CAST(SUBSTRING_INDEX(document_number, "/", 1) AS UNSIGNED) DESC')
            ->value('document_number');

        $sequence = $last ? ((int) explode('/', $last)[0]) + 1 : 1;

        return str_pad((string) $sequence, 3, '0', STR_PAD_LEFT) . $suffix;
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'id');
    }

    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id', 'id');
    }

    /** Semua langkah, semua putaran. */
    public function approvals()
    {
        return $this->hasMany(MemoApproval::class)->orderBy('round')->orderBy('sequence');
    }

    public function recipients()
    {
        return $this->hasMany(MemoRecipient::class);
    }

    public function externalRecipients()
    {
        return $this->hasMany(MemoExternalRecipient::class)->orderBy('created_at')->orderBy('email');
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type]['label'] ?? $this->type;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? (string) $this->status;
    }

    public function bodyHtml(): string
    {
        return \App\Support\RichText::toHtml($this->body);
    }
}
