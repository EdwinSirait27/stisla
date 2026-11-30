<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Ramsey\Uuid\Uuid;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Surat Keputusan (SK). Alur & penerapan: App\Services\SkLetterService.
 *
 * Persetujuan berurutan seperti Berita Acara: approver_ids (urutan dari form) → sk_letter_approvals per putaran.
 * approver_1 / approver_1_at / approver_1_signature = HR yang mengajukan (pengaju) dan tanda tangannya.
 * Nomor: {urut}/{singkatan jenis}-{singkatan perusahaan}/{bulan romawi}/{tahun}, urut per perusahaan per tahun.
 */
class SkLetter extends Model
{
    use HasFactory, LogsActivity;

    protected $table = 'sk_letters';
    public $incrementing = false;
    protected $keyType = 'string';

    /** Disetujui semua approver (SK sah, perubahan diterapkan). */
    public const FINAL_STATUS = 'Approved';
    /** Isi SK masih bisa diubah. */
    public const EDITABLE = ['Draft', 'Revision'];
    public const MAX_APPROVERS = 10;

    public const STATUS_LABELS = [
        'Draft'     => 'Draft',
        'Pending'   => 'Menunggu persetujuan',
        'Revision'  => 'Dikembalikan',
        'Approved'  => 'Disetujui',
        'Cancelled' => 'Dibatalkan',
    ];

    protected $fillable = [
        'sk_type_id', 'title', 'sk_number', 'company_id',
        'approver_1', 'approver_2', 'approver_3', 'approver_1_at', 'approver_2_at', 'approver_3_at',
        'approver_ids', 'round',
        'effective_date', 'location', 'inactive_date', 'status', 'menetapkan_text', 'notes',
        'approver_1_signature', 'approver_2_signature', 'approver_3_signature',
        'returned_note', 'returned_by', 'returned_at', 'completed_at',
    ];

    protected $casts = [
        'effective_date' => 'date',
        'inactive_date'  => 'date',
        'approver_1_at'  => 'datetime',
        'approver_2_at'  => 'datetime',
        'approver_3_at'  => 'datetime',
        'returned_at'    => 'datetime',
        'completed_at'   => 'datetime',
        'approver_ids'   => 'array',
        'round'          => 'integer',
    ];

    public static function getRomanMonth($month): string
    {
        return [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'][(int) $month] ?? '';
    }

    /**
     * Nomor berikutnya untuk perusahaan & tahun ini (dipanggil di dalam transaksi).
     * Memakai urutan terbesar yang sudah ada (bukan jumlah baris), jadi nomor tidak bisa kembar.
     */
    public static function nextNumber(string $companyId, ?string $typeId, ?string $exceptId = null): string
    {
        $year = now()->year;
        $last = self::where('company_id', $companyId)->whereYear('created_at', $year)
            ->when($exceptId, fn($q) => $q->where('id', '!=', $exceptId))->lockForUpdate()
            ->pluck('sk_number')->map(fn($n) => (int) explode('/', (string) $n)[0])->max() ?? 0;
        $type = strtoupper(Sktype::find($typeId)?->nickname ?: 'SK');
        $company = strtoupper(Company::find($companyId)?->nickname ?: 'COMP');

        return str_pad($last + 1, 3, '0', STR_PAD_LEFT) . "/{$type}-{$company}/" . self::getRomanMonth(now()->month) . "/{$year}";
    }

    protected static function booted()
    {
        static::creating(function ($model) {
            if (!$model->getKey()) {
                $model->{$model->getKeyName()} = Uuid::uuid7()->toString();
            }
            if (!$model->sk_number) {
                $model->sk_number = self::nextNumber($model->company_id, $model->sk_type_id);
            }
        });
    }

    public function setTitleAttribute($value)
    {
        $this->attributes['title'] = $value === null ? null : mb_strtoupper($value);
    }

    // ── Persetujuan ──

    public function approvals()
    {
        return $this->hasMany(SkLetterApproval::class, 'sk_letter_id', 'id');
    }

    /** Langkah yang sedang menunggu persetujuan (null kalau tidak ada). */
    public function currentStep(): ?SkLetterApproval
    {
        if ($this->status !== 'Pending') return null;
        return $this->relationLoaded('approvals')
            ? $this->approvals->where('round', $this->round)->where('status', 'pending')->sortBy('sequence')->first()
            : $this->approvals()->where('round', $this->round)->where('status', 'pending')->orderBy('sequence')->first();
    }

    public function currentApproverId(): ?string
    {
        return $this->currentStep()?->employee_id;
    }

    public function isFinal(): bool
    {
        return $this->status === self::FINAL_STATUS;
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE, true);
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->status === 'Pending') {
            $who = $this->currentStep()?->employee?->employee_name;
            return $who ? "Menunggu {$who}" : self::STATUS_LABELS['Pending'];
        }
        return self::STATUS_LABELS[$this->status] ?? (string) $this->status;
    }

    public static function getStatusOptions(): array
    {
        return self::STATUS_LABELS;
    }

    /** SK yang sedang menunggu persetujuan karyawan ini. */
    public static function myTurnQuery(Employee $me)
    {
        return self::where('status', 'Pending')
            ->whereHas('approvals', fn($q) => $q->where('employee_id', $me->id)->where('status', 'pending')
                ->whereColumn('sk_letter_approvals.round', 'sk_letters.round'));
    }

    /**
     * Penanda tangan untuk kontrak yang dibuat dari SK ini (kontrak hanya punya 3 kolom approver):
     * 1 = pengaju, 2 = approver pertama, 3 = approver terakhir (kalau lebih dari satu).
     */
    public function contractApproverSlots(): array
    {
        $steps = $this->approvals()->where('round', $this->round)->where('status', 'approved')->orderBy('sequence')->get();
        $first = $steps->first();
        $last = $steps->count() > 1 ? $steps->last() : null;

        return [
            'approver_1' => $this->approver_1, 'approver_1_at' => $this->approver_1_at, 'approver_1_signature' => $this->approver_1_signature,
            'approver_2' => $first?->employee_id, 'approver_2_at' => $first?->acted_at, 'approver_2_signature' => $first?->signature_path,
            'approver_3' => $last?->employee_id, 'approver_3_at' => $last?->acted_at, 'approver_3_signature' => $last?->signature_path,
        ];
    }

    // ── Relasi ──

    public function skType()   { return $this->belongsTo(Sktype::class, 'sk_type_id', 'id'); }
    public function company()  { return $this->belongsTo(Company::class, 'company_id', 'id'); }
    /** HR yang mengajukan (penanda tangan pertama). */
    public function approver1() { return $this->belongsTo(Employee::class, 'approver_1', 'id'); }
    /** Kolom lama (sebelum persetujuan berurutan); dipertahankan untuk data lama. */
    public function approver2() { return $this->belongsTo(Employee::class, 'approver_2', 'id'); }
    public function approver3() { return $this->belongsTo(Employee::class, 'approver_3', 'id'); }

    public function employees()
    {
        return $this->belongsToMany(Employee::class, 'sk_letter_employees', 'sk_letter_id', 'employee_id')
            ->using(SkLetterEmployee::class)
            ->withPivot([
                'id', 'previous_structure_id', 'new_structure_id', 'position_id', 'group_id', 'grading_id', 'department_id',
                'basic_salary', 'positional_allowance', 'daily_rate', 'notes', 'previous_store_id', 'previous_status_employee',
                'new_position_id', 'new_department_id', 'new_store_id', 'new_grading_id', 'new_group_id', 'new_status_employee',
                'applied_at', 'salary_id',
            ])
            ->withTimestamps();
    }

    public function contracts() { return $this->hasMany(Contract::class, 'sk_letter_id', 'id'); }
    public function menimbang() { return $this->hasMany(SkMenimbang::class, 'sk_letter_id', 'id')->orderBy('order_no'); }
    public function mengingat() { return $this->hasMany(SkMengingat::class, 'sk_letter_id', 'id')->orderBy('order_no'); }
    public function keputusan() { return $this->hasMany(SkKeputusan::class, 'sk_letter_id', 'id')->orderBy('order_no'); }

    /**
     * Log otomatis hanya untuk perubahan isi SK (dibuat / diubah). Langkah persetujuan dicatat oleh
     * SkLetterService dengan kalimat sendiri. Gaji ada di tabel karyawan SK, tidak ikut tercatat.
     */
    public function getActivitylogOptions(): LogOptions
    {
        $labels = [
            'sk_type_id' => 'jenis', 'title' => 'judul', 'sk_number' => 'nomor', 'company_id' => 'perusahaan',
            'effective_date' => 'tanggal berlaku', 'inactive_date' => 'berlaku sampai', 'location' => 'tempat ditetapkan',
            'menetapkan_text' => 'menetapkan', 'notes' => 'catatan', 'approver_ids' => 'approver',
        ];

        return LogOptions::defaults()
            ->logOnly(array_keys($labels))
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('SkLetter')
            ->setDescriptionForEvent(function (string $event) use ($labels) {
                $actor = auth()->user()?->employee?->employee_name ?? 'Sistem';
                if ($event === 'created') return "SK {$this->sk_number} dibuat oleh {$actor}";
                if ($event === 'deleted') return "SK {$this->sk_number} dihapus oleh {$actor}";
                $fields = collect($this->getChanges())->keys()->map(fn($k) => $labels[$k] ?? null)->filter()->unique()->implode(', ');
                return "SK {$this->sk_number} diubah oleh {$actor}" . ($fields ? " ({$fields})" : '');
            });
    }
}
