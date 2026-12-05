<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Employee performance appraisal. Alur & aturan ada di App\Services\AppraisalService.
 * Nomor mengikuti format berita acara: 001/APP-{nickname perusahaan}/{bulan romawi}/{tahun}.
 */
class Appraisal extends Model
{
    use HasUuids;

    protected $table = 'appraisals';
    protected $guarded = ['id', 'document_number'];
    protected $casts = [
        'position_since' => 'date', 'last_appraisal_date' => 'date', 'join_date' => 'date',
        'appraisal_date' => 'date', 'effective_date' => 'date', 'include_supervisor' => 'boolean',
        'overall_score' => 'float', 'submitted_at' => 'datetime', 'completed_at' => 'datetime',
        'revision_number' => 'integer',
    ];

    public const DOC_CODE = 'APP';

    public const STATUS_LABELS = [
        'pending'   => 'Menunggu persetujuan',
        'revision'  => 'Perlu revisi',
        'approved'  => 'Disetujui',
        'cancelled' => 'Dibatalkan',
    ];

    private const ROMAN = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    /**
     * Nomor berikutnya untuk perusahaan & bulan ini. Dipanggil di dalam transaksi (lockForUpdate),
     * urutan per perusahaan per bulan seperti berita acara.
     */
    public static function nextDocumentNumber(?Company $company, ?Carbon $date = null): string
    {
        $date ??= now();
        $nick = strtoupper(trim((string) ($company?->nickname ?: 'MJM')));
        $suffix = '/' . self::DOC_CODE . "-{$nick}/" . self::ROMAN[$date->month] . "/{$date->year}";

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

    public function manager()
    {
        return $this->belongsTo(Employee::class, 'manager_id', 'id');
    }

    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id', 'id');
    }

    public function period()
    {
        return $this->belongsTo(AppraisalPeriod::class, 'period_id');
    }

    public function scores()
    {
        return $this->hasMany(AppraisalScore::class)->orderBy('sort_order');
    }

    /** Semua langkah, semua revisi. */
    public function approvals()
    {
        return $this->hasMany(AppraisalApproval::class)->orderBy('revision_number')->orderBy('sequence');
    }

    /** Langkah putaran terakhir (saat revisi, revision_number sudah naik tapi langkahnya belum dibuat). */
    public function latestSteps()
    {
        $round = $this->approvals->max('revision_number');
        return $this->approvals->where('revision_number', $round)->values();
    }

    /** Faktor yang dinilai: faktor supervisor hanya kalau include_supervisor. */
    public function ratedScores()
    {
        return $this->scores->filter(fn($s) => !$s->supervisor_only || $this->include_supervisor)->values();
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->status === 'pending' && $this->current_stage) {
            return 'Menunggu ' . (AppraisalApproval::STAGE_LABELS[$this->current_stage] ?? $this->current_stage);
        }
        return self::STATUS_LABELS[$this->status] ?? (string) $this->status;
    }

    /** "00", "01", ... seperti di form. */
    public function getRevisionLabelAttribute(): string
    {
        return str_pad((string) $this->revision_number, 2, '0', STR_PAD_LEFT);
    }
}
