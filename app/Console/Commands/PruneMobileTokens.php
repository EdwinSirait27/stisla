<?php

namespace App\Console\Commands;

use App\Models\PushToken;
use Illuminate\Console\Command;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Hapus token aplikasi mobile yang tidak dipakai sanctum.idle_days hari (sudah ditolak AuthServiceProvider),
 * lalu matikan push token user yang tidak punya token aktif lagi, supaya HP yang sesinya habis tidak
 * terus menerima notifikasi.
 */
class PruneMobileTokens extends Command
{
    protected $signature = 'mobile:prune-tokens';
    protected $description = 'Hapus token mobile yang tidak dipakai 30 hari dan matikan push token-nya';

    public function handle(): int
    {
        $cutoff = now()->subDays(config('sanctum.idle_days', 30));
        $stale = fn($q) => $q->where(fn($q) => $q->where('last_used_at', '<', $cutoff)
            ->orWhere(fn($q) => $q->whereNull('last_used_at')->where('created_at', '<', $cutoff)));

        $userIds = PersonalAccessToken::where($stale)->where('tokenable_type', \App\Models\User::class)
            ->distinct()->pluck('tokenable_id');
        $deleted = PersonalAccessToken::where($stale)->delete();

        $stillActive = PersonalAccessToken::whereIn('tokenable_id', $userIds)
            ->where('tokenable_type', \App\Models\User::class)->pluck('tokenable_id');
        $pushOff = $userIds->diff($stillActive)->isEmpty() ? 0 : PushToken::whereIn('user_id', $userIds->diff($stillActive)->values())
            ->where('is_active', true)->update(['is_active' => false]);

        $this->info("Token dihapus: {$deleted}, push token dimatikan: {$pushOff}");
        return self::SUCCESS;
    }
}
