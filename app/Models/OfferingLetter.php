<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Ramsey\Uuid\Uuid;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Offering letter (surat penawaran kerja) untuk kandidat DW / On Job Training.
 * Kandidat belum menjadi karyawan. Alur persetujuan: OfferingLetterService.
 * Nomor: {urut}/OL-{DW|OJT}-{singkatan perusahaan}/{bulan romawi}/{tahun}, urut per perusahaan per tahun.
 */
class OfferingLetter extends Model
{
    use LogsActivity;

    protected $table = 'offering_letters';
    public $incrementing = false;
    protected $keyType = 'string';

    public const SALARY_FIELDS = ['basic_salary', 'position_allowance', 'daily_rate'];
    /** Satuan komponen upah tambahan. Hanya komponen bersatuan sama dengan upah utama yang dijumlahkan ke total. */
    public const WAGE_UNITS = ['bulan' => 'per bulan', 'hari' => 'per hari', 'jam' => 'per jam', 'sekali' => 'sekali bayar'];
    public const MAX_WAGE_COMPONENTS = 10;
    /** Isian awal komponen tambahan untuk surat On Job Training baru (sama dengan yang dulu tertulis tetap di PDF). */
    public const DEFAULT_OJT_COMPONENTS = [
        ['name' => 'Tunjangan lembur', 'amount' => 10000, 'unit' => 'jam'],
        ['name' => 'Tunjangan transportasi', 'amount' => null, 'unit' => 'bulan'],
        ['name' => 'Tunjangan komunikasi', 'amount' => null, 'unit' => 'bulan'],
    ];
    /** Status yang masih bisa diubah isinya. */
    public const EDITABLE = ['Draft', 'Revision'];

    protected $fillable = [
        'letter_number', 'company_id', 'letter_type',
        'candidate_name', 'candidate_email', 'candidate_phone', 'candidate_address', 'candidate_date_of_birth', 'candidate_sent_at',
        'signed_file_path', 'signed_file_name', 'signed_file_size', 'signed_uploaded_at', 'signed_uploaded_by',
        'join_date', 'point_of_hire', 'grading_id', 'position_ids', 'department_ids', 'store_ids',
        'basic_salary', 'position_allowance', 'daily_rate', 'wage_components', 'notes',
        'approver_ids', 'status', 'round', 'submitted_by', 'submitted_at', 'submitter_signature', 'issued_at', 'created_by',
        'employee_id', 'employee_linked_at', 'transferred_at', 'transferred_by',
    ];

    protected $casts = [
        'join_date' => 'date', 'candidate_date_of_birth' => 'date', 'submitted_at' => 'datetime', 'issued_at' => 'datetime', 'candidate_sent_at' => 'datetime', 'signed_uploaded_at' => 'datetime', 'employee_linked_at' => 'datetime', 'transferred_at' => 'datetime', 'signed_file_size' => 'integer',
        'position_ids' => 'array', 'department_ids' => 'array', 'store_ids' => 'array', 'approver_ids' => 'array', 'wage_components' => 'array',
        'basic_salary' => 'decimal:2', 'position_allowance' => 'decimal:2', 'daily_rate' => 'decimal:2', 'round' => 'integer',
    ];

    public const STATUS_LABELS = ['Draft' => 'Draft', 'Pending' => 'Menunggu persetujuan', 'Revision' => 'Dikembalikan', 'Issued' => 'Terbit', 'Cancelled' => 'Dibatalkan'];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($m) {
            if (!$m->getKey()) $m->{$m->getKeyName()} = Uuid::uuid7()->toString();
        });
    }

    public function company()   { return $this->belongsTo(Company::class, 'company_id', 'id'); }
    public function grading()   { return $this->belongsTo(Grading::class, 'grading_id', 'id'); }
    public function submitter() { return $this->belongsTo(Employee::class, 'submitted_by', 'id'); }
    /** Karyawan pemilik surat ini (dihubungkan HR setelah kandidat bergabung); dipakai untuk akses ViewOfferingLetter. */
    public function employee()  { return $this->belongsTo(Employee::class, 'employee_id', 'id'); }
    public function transferrer() { return $this->belongsTo(Employee::class, 'transferred_by', 'id'); }
    public function signedUploader() { return $this->belongsTo(Employee::class, 'signed_uploaded_by', 'id'); }
    public function approvals() { return $this->hasMany(OfferingLetterApproval::class, 'offering_letter_id', 'id'); }

    /** Langkah putaran sekarang, berurutan. */
    public function currentRoundApprovals()
    {
        return $this->approvals()->where('round', $this->round)->orderBy('sequence');
    }

    /** Langkah yang sedang menunggu persetujuan (null kalau tidak ada). */
    public function currentStep(): ?OfferingLetterApproval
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

    public function positionNames(): array   { return Position::whereIn('id', $this->position_ids ?? [])->orderBy('name')->pluck('name')->all(); }
    public function departmentNames(): array { return Departments::whereIn('id', $this->department_ids ?? [])->orderBy('department_name')->pluck('department_name')->all(); }
    public function storeNames(): array      { return Stores::whereIn('id', $this->store_ids ?? [])->orderBy('name')->pluck('name')->all(); }

    /** Password PDF yang sudah terbit: tanggal lahir kandidat YYYYMMDD (null kalau belum diisi). */
    public function pdfPassword(): ?string { return $this->candidate_date_of_birth?->format('Ymd'); }

    /** Bisa dikirim ke kandidat: sudah terbit, email valid, dan tanggal lahir (password) ada. */
    public function canSendToCandidate(): bool
    {
        return $this->status === 'Issued' && $this->pdfPassword() && filter_var(trim((string) $this->candidate_email), FILTER_VALIDATE_EMAIL);
    }

    /** Batas ukuran PDF bertanda tangan yang diunggah (KB). */
    public const MAX_SIGNED_KB = 10240;

    /** Sudah ada PDF hasil tanda tangan fisik yang diunggah kembali. */
    public function hasSignedFile(): bool { return (bool) $this->signed_file_path; }

    /** Sudah ditransfer menjadi karyawan (data karyawan, user, dan gaji dibuat dari surat ini). */
    public function isTransferred(): bool { return (bool) $this->transferred_at; }

    /** Bisa ditransfer: terbit, PDF bertanda tangan sudah diunggah, belum ditransfer, belum terhubung ke karyawan. */
    public function canTransfer(): bool
    {
        return $this->status === 'Issued' && $this->hasSignedFile() && !$this->isTransferred() && !$this->employee_id;
    }

    /** Satuan upah utama: DW per hari, On Job Training per bulan. */
    public function baseUnit(): string { return $this->letter_type === 'DW' ? 'hari' : 'bulan'; }

    /**
     * Rincian upah untuk detail & PDF: upah utama dulu, lalu komponen tambahan sesuai urutan di form.
     * Tiap baris: name, amount (null = tidak ada / "-"), unit, unit_label, fixed (baris utama), counted (ikut total).
     */
    public function wageRows(): array
    {
        $base = $this->baseUnit();
        $rows = $this->letter_type === 'DW'
            ? [['name' => 'Upah harian', 'amount' => (float) $this->daily_rate, 'unit' => 'hari', 'fixed' => true]]
            : [
                ['name' => 'Gaji pokok', 'amount' => (float) $this->basic_salary, 'unit' => 'bulan', 'fixed' => true],
                ['name' => 'Tunjangan jabatan', 'amount' => (float) $this->position_allowance ?: null, 'unit' => 'bulan', 'fixed' => true],
            ];
        foreach ($this->wage_components ?? [] as $c) {
            $rows[] = ['name' => $c['name'], 'amount' => isset($c['amount']) && $c['amount'] !== '' ? (float) $c['amount'] : null, 'unit' => $c['unit'] ?? $base, 'fixed' => false];
        }

        return array_map(fn($r) => $r + [
            'unit_label' => self::WAGE_UNITS[$r['unit']] ?? $r['unit'],
            'counted'    => $r['unit'] === $base && (float) $r['amount'] > 0,
        ], $rows);
    }

    /** Total upah tetap per satuan utama (per bulan / per hari). */
    public function wageTotal(): float
    {
        return (float) collect($this->wageRows())->where('counted', true)->sum('amount');
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->status === 'Pending') {
            $who = $this->currentStep()?->employee?->employee_name;
            return $who ? "Menunggu {$who}" : self::STATUS_LABELS['Pending'];
        }
        return self::STATUS_LABELS[$this->status] ?? (string) $this->status;
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Isi penawaran yang diubah. Nominal gaji tidak dicatat (sensitif); status dicatat oleh service.
        return LogOptions::defaults()
            ->logOnly(['letter_number', 'candidate_name', 'join_date', 'point_of_hire', 'letter_type', 'company_id', 'grading_id', 'position_ids', 'department_ids', 'store_ids', 'approver_ids', 'updated_at'])
            ->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('offering_letter')
            ->setDescriptionForEvent(function (string $event) {
                $actor = auth()->user()?->employee?->employee_name ?? 'Sistem';
                $verb = ['created' => 'dibuat', 'updated' => 'diubah', 'deleted' => 'dihapus'][$event] ?? $event;
                $salary = $event === 'updated' && collect($this->getChanges())->keys()->intersect([...self::SALARY_FIELDS, 'wage_components'])->isNotEmpty() ? ' (termasuk gaji)' : '';
                return "Offering letter {$this->letter_number} untuk {$this->candidate_name} {$verb} oleh {$actor}{$salary}";
            });
    }
}
