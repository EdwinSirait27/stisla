<?php

namespace App\Models;

use App\Support\RichText;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Materi training. Alur: draft → published (dibagikan ke penerima dari scope) → archived (tidak bisa
 * dikerjakan lagi, riwayat tetap). Tanpa approval. Soal kuis opsional: tanpa soal, karyawan cukup
 * menekan "Sudah mempelajari". Lihat App\Services\TrainingService.
 */
class Training extends Model
{
    use HasUuids;

    protected $table = 'trainings';

    protected $fillable = [
        'code', 'title', 'category', 'summary', 'content_type', 'body', 'file_path', 'file_name', 'file_mime', 'file_size',
        'status', 'revision_no', 'passing_score', 'max_attempts', 'shuffle', 'due_days', 'duration_minutes',
        'published_at', 'published_by', 'archived_at', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'published_at'     => 'datetime',
        'archived_at'      => 'datetime',
        'shuffle'          => 'boolean',
        'revision_no'      => 'integer',
        'passing_score'    => 'integer',
        'max_attempts'     => 'integer',
        'due_days'         => 'integer',
        'duration_minutes' => 'integer',
        'file_size'        => 'integer',
    ];

    public const STATUS_LABELS = [
        'draft'     => 'Draf',
        'published' => 'Berjalan',
        'archived'  => 'Diarsipkan',
    ];

    public function attachments() { return $this->hasMany(TrainingAttachment::class)->orderBy('sort_order')->orderBy('created_at'); }
    public function questions()   { return $this->hasMany(TrainingQuestion::class)->orderBy('sort_order'); }
    public function scopes()      { return $this->hasMany(TrainingScope::class); }
    public function assignments() { return $this->hasMany(TrainingAssignment::class); }
    public function creator()     { return $this->belongsTo(User::class, 'created_by'); }
    public function editor()      { return $this->belongsTo(User::class, 'updated_by'); }
    public function publisher()   { return $this->belongsTo(User::class, 'published_by'); }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function hasQuiz(): bool
    {
        return $this->relationLoaded('questions') ? $this->questions->isNotEmpty() : $this->questions()->exists();
    }

    public function isPdf(): bool
    {
        return $this->content_type === 'file' && $this->file_mime === 'application/pdf';
    }

    public function bodyHtml(): string
    {
        return RichText::toHtml($this->body);
    }

    public function hasReadableBody(): bool
    {
        return trim(RichText::plain($this->body)) !== '';
    }

    /** Nomor berikutnya: TRN-001, TRN-002, ... (dipanggil di dalam transaksi). */
    public static function nextCode(): string
    {
        $last = (int) DB::table('trainings')->where('code', 'like', 'TRN-%')->whereRaw("code REGEXP '^TRN-[0-9]+$'")
            ->lockForUpdate()->selectRaw('MAX(CAST(SUBSTRING(code, 5) AS UNSIGNED)) AS n')->value('n');

        return 'TRN-' . str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT);
    }
}
