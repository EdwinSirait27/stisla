<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * SOP master: identitas yang tetap antar revisi. Isi, approval, scope, dan distribusi ada di
 * SopVersion. current_version_id = versi yang sedang berlaku (status published).
 */
class Sop extends Model
{
    use HasUuids;

    protected $table = 'sops';

    protected $fillable = [
        'code', 'title', 'sop_category_id', 'company_id', 'owner_department_id', 'owner_employee_id',
        'current_version_id', 'status', 'review_cycle_months', 'next_review_at',
        'obsoleted_at', 'obsoleted_by', 'obsolete_reason', 'created_by',
    ];

    protected $casts = [
        'next_review_at' => 'date',
        'obsoleted_at'   => 'datetime',
        'review_cycle_months' => 'integer',
    ];

    public const STATUS_LABELS = [
        'draft'    => 'Belum terbit',
        'active'   => 'Berlaku',
        'obsolete' => 'Dicabut',
    ];

    public function category()        { return $this->belongsTo(SopCategory::class, 'sop_category_id'); }
    public function company()         { return $this->belongsTo(Company::class, 'company_id'); }
    public function ownerDepartment() { return $this->belongsTo(Departments::class, 'owner_department_id'); }
    public function owner()           { return $this->belongsTo(Employee::class, 'owner_employee_id'); }
    public function creator()         { return $this->belongsTo(User::class, 'created_by'); }
    public function obsoletedBy()     { return $this->belongsTo(User::class, 'obsoleted_by'); }
    public function currentVersion()  { return $this->belongsTo(SopVersion::class, 'current_version_id'); }
    public function versions()        { return $this->hasMany(SopVersion::class, 'sop_id')->orderByDesc('revision_no'); }
    public function latestVersion()   { return $this->hasOne(SopVersion::class, 'sop_id')->ofMany('revision_no', 'max'); }
    public function references()      { return $this->hasMany(SopReference::class, 'sop_id'); }
    public function changeRequests()  { return $this->hasMany(SopChangeRequest::class, 'sop_id'); }

    /** Versi yang sedang dikerjakan (draf, diajukan, revisi, atau disetujui menunggu terbit). */
    public function openVersion()
    {
        return $this->hasOne(SopVersion::class, 'sop_id')->ofMany(['revision_no' => 'max'], fn($q) => $q->whereIn('status', SopVersion::OPEN));
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function isReviewDue(): bool
    {
        return $this->status === 'active' && $this->next_review_at && $this->next_review_at->lte(today());
    }

    /**
     * Nomor SOP berikutnya: SOP-{prefix}-001 per kategori, atau SOP-001 tanpa kategori.
     * Dipanggil di dalam transaksi; baris kategori dikunci supaya dua pembuatan bersamaan tidak
     * mendapat nomor yang sama.
     */
    public static function nextCode(?SopCategory $category): string
    {
        $prefix = $category ? 'SOP-' . strtoupper($category->prefix) . '-' : 'SOP-';
        if ($category) {
            SopCategory::whereKey($category->id)->lockForUpdate()->first();
        }

        $last = (int) DB::table('sops')
            ->where('code', 'like', str_replace(['%', '_'], ['\%', '\_'], $prefix) . '%')
            ->whereRaw('code REGEXP ?', ['^' . preg_quote($prefix) . '[0-9]+$'])
            ->lockForUpdate()
            ->selectRaw("MAX(CAST(SUBSTRING(code, ?) AS UNSIGNED)) AS n", [strlen($prefix) + 1])
            ->value('n');

        return $prefix . str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT);
    }
}
