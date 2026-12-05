<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * KPI satu karyawan per periode. Alur & perhitungan di App\Services\KpiService.
 * Nomor mengikuti format berita acara: 001/KPI-{nickname perusahaan}/{bulan romawi}/{tahun}.
 */
class Kpi extends Model
{
    use HasUuids;

    protected $table = 'kpis';
    protected $guarded = ['id', 'document_number'];
    protected $casts = ['total_score' => 'float', 'submitted_at' => 'datetime', 'completed_at' => 'datetime', 'revision_number' => 'integer'];

    public const STATUS_LABELS = [
        'draft'     => 'Draf',
        'pending'   => 'Menunggu persetujuan',
        'revision'  => 'Perlu revisi',
        'approved'  => 'Disetujui',
        'cancelled' => 'Dibatalkan',
    ];

    private const ROMAN = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    /** Dipanggil di dalam transaksi: urutan per perusahaan per bulan. */
    public static function nextDocumentNumber(?Company $company, ?Carbon $date = null): string
    {
        $date ??= now();
        $nick = strtoupper(trim((string) ($company?->nickname ?: 'MJM')));
        $suffix = "/KPI-{$nick}/" . self::ROMAN[$date->month] . "/{$date->year}";

        $last = static::where('document_number', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], $suffix))
            ->lockForUpdate()
            ->orderByRaw('CAST(SUBSTRING_INDEX(document_number, "/", 1) AS UNSIGNED) DESC')
            ->value('document_number');

        return str_pad((string) ($last ? ((int) explode('/', $last)[0]) + 1 : 1), 3, '0', STR_PAD_LEFT) . $suffix;
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'id');
    }

    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id', 'id');
    }

    public function period()
    {
        return $this->belongsTo(KpiPeriod::class, 'period_id');
    }

    public function items()
    {
        return $this->hasMany(KpiItem::class)->orderBy('sort_order');
    }

    public function approvals()
    {
        return $this->hasMany(KpiApproval::class)->orderBy('revision_number')->orderBy('sequence');
    }

    /** Langkah putaran terakhir (saat revisi, revision_number sudah naik tapi langkahnya belum dibuat). */
    public function latestSteps()
    {
        $round = $this->approvals->max('revision_number');
        return $this->approvals->where('revision_number', $round)->values();
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->status === 'pending' && $this->current_stage) {
            return 'Menunggu ' . (KpiApproval::STAGE_LABELS[$this->current_stage] ?? $this->current_stage);
        }
        return self::STATUS_LABELS[$this->status] ?? (string) $this->status;
    }

    public function getRevisionLabelAttribute(): string
    {
        return str_pad((string) $this->revision_number, 2, '0', STR_PAD_LEFT);
    }

    /** Status yang masih bisa diubah karyawan. */
    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'revision'], true);
    }
}
