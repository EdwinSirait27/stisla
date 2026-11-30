<?php

namespace App\Models;

use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Ramsey\Uuid\Uuid;

/**
 * Riwayat notifikasi push ke aplikasi mobile. Lihat App\Services\PushNotifier.
 * (employee_id, type, ref) unik: notifikasi yang sama hanya dikirim sekali.
 */
class PushNotificationLog extends Model
{
    use MassPrunable;

    protected $table = 'push_notification_logs';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = ['employee_id', 'type', 'ref', 'title', 'body', 'data', 'token_count', 'status', 'error', 'sent_at'];

    protected $casts = ['data' => 'array', 'sent_at' => 'datetime'];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($m) {
            if (!$m->getKey()) $m->{$m->getKeyName()} = Uuid::uuid7()->toString();
        });
    }

    /** Disimpan 90 hari (php artisan model:prune). */
    public function prunable()
    {
        return static::where('created_at', '<', now()->subDays(90));
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'id');
    }
}
