<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Ramsey\Uuid\Uuid;

/**
 * Satu langkah persetujuan SK (seperti document_approvals untuk Berita Acara).
 * Status: waiting (belum giliran) → pending (giliran) → approved / returned; sisa langkah saat
 * dikembalikan atau dibatalkan menjadi voided. Setiap pengajuan ulang membuat putaran (round) baru.
 */
class SkLetterApproval extends Model
{
    protected $table = 'sk_letter_approvals';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = ['sk_letter_id', 'employee_id', 'sequence', 'round', 'status', 'signature_path', 'note', 'acted_at'];

    protected $casts = ['acted_at' => 'datetime', 'sequence' => 'integer', 'round' => 'integer'];

    public const STATUS_LABELS = [
        'waiting' => 'Belum giliran', 'pending' => 'Menunggu persetujuan', 'approved' => 'Disetujui',
        'returned' => 'Dikembalikan', 'voided' => 'Tidak berlaku',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($m) {
            if (!$m->getKey()) $m->{$m->getKeyName()} = Uuid::uuid7()->toString();
        });
    }

    public function skLetter()   { return $this->belongsTo(SkLetter::class, 'sk_letter_id', 'id'); }
    public function employee() { return $this->belongsTo(Employee::class, 'employee_id', 'id'); }
}
