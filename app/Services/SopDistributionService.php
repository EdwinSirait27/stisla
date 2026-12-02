<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\SopDistribution;
use App\Models\SopVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Distribusi SOP ke karyawan (web).
 *
 * - distribute(): saat terbit, satu baris per karyawan dalam scope (source 'scope').
 * - sync(): dicocokkan ulang dengan scope (tombol di laporan distribusi dan perintah harian
 *   sop:sync-distributions). Karyawan baru / mutasi yang masuk scope ditambahkan (source 'auto');
 *   yang keluar scope ditandai removed_at. Tambahan manual tidak pernah dikeluarkan oleh sync.
 * - Bukti baca: read_at saat pertama membuka, acknowledged_at saat menekan konfirmasi.
 */
class SopDistributionService
{
    public function __construct(private SopScopeResolver $resolver)
    {
    }

    /** Distribusi pertama saat terbit. Mengembalikan jumlah penerima aktif. */
    public function distribute(SopVersion $version, ?User $user = null): int
    {
        $ids = $this->resolver->forVersion($version);
        $this->insertMissing($version, $ids, 'scope', $user);

        return SopDistribution::where('sop_version_id', $version->id)->active()->count();
    }

    /** @return array{added:int, removed:int, restored:int} */
    public function sync(SopVersion $version, ?User $user = null): array
    {
        if ($version->status !== 'published') return ['added' => 0, 'removed' => 0, 'restored' => 0];

        $inScope = array_flip($this->resolver->forVersion($version));
        $rows = SopDistribution::where('sop_version_id', $version->id)->get(['id', 'employee_id', 'source', 'removed_at']);
        $existing = $rows->keyBy('employee_id');

        // Keluar scope (bukan tambahan manual): ditandai removed_at, baris tetap ada sebagai riwayat
        $remove = $rows->filter(fn($r) => !$r->removed_at && $r->source !== 'manual' && !isset($inScope[$r->employee_id]))->pluck('id');
        // Pernah dikeluarkan lalu masuk scope lagi
        $restore = $rows->filter(fn($r) => $r->removed_at && isset($inScope[$r->employee_id]))->pluck('id');
        $new = array_values(array_filter(array_keys($inScope), fn($id) => !$existing->has($id)));

        DB::transaction(function () use ($remove, $restore) {
            if ($remove->isNotEmpty()) SopDistribution::whereIn('id', $remove)->update(['removed_at' => now()]);
            if ($restore->isNotEmpty()) SopDistribution::whereIn('id', $restore)->update(['removed_at' => null]);
        });
        $this->insertMissing($version, $new, 'auto', $user);

        return ['added' => count($new), 'removed' => $remove->count(), 'restored' => $restore->count()];
    }

    /** Tambah karyawan secara manual (di luar scope). Mengembalikan jumlah yang benar-benar baru. */
    public function addManual(SopVersion $version, array $employeeIds, User $user): int
    {
        $ids = Employee::where('status', 'Active')->whereIn('id', $employeeIds)->pluck('id')->all();
        $before = SopDistribution::where('sop_version_id', $version->id)->active()->count();
        SopDistribution::where('sop_version_id', $version->id)->whereIn('employee_id', $ids)->whereNotNull('removed_at')
            ->update(['removed_at' => null, 'source' => 'manual']);
        $this->insertMissing($version, $ids, 'manual', $user);

        return SopDistribution::where('sop_version_id', $version->id)->active()->count() - $before;
    }

    public function remove(SopDistribution $row): void
    {
        $row->update(['removed_at' => now()]);
    }

    /** Karyawan membuka SOP: catat waktu pertama dibuka. */
    public function markRead(SopVersion $version, Employee $employee): ?SopDistribution
    {
        $row = SopDistribution::where('sop_version_id', $version->id)->where('employee_id', $employee->id)->active()->first();
        if ($row && !$row->read_at) {
            $row->update(['read_at' => now()]);
        }
        return $row;
    }

    public function acknowledge(SopDistribution $row): void
    {
        $row->update(['read_at' => $row->read_at ?? now(), 'acknowledged_at' => now(), 'acknowledged_via' => 'web']);
    }

    /** Ringkasan per versi: total, acknowledged, read, unread, overdue. */
    public static function summary(string $versionId): array
    {
        $today = today()->toDateString();
        $r = DB::table('sop_distributions')->where('sop_version_id', $versionId)->whereNull('removed_at')
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('SUM(acknowledged_at IS NOT NULL) AS acknowledged')
            ->selectRaw('SUM(acknowledged_at IS NULL AND read_at IS NOT NULL) AS read_only')
            ->selectRaw('SUM(acknowledged_at IS NULL AND read_at IS NULL) AS unread')
            ->selectRaw('SUM(acknowledged_at IS NULL AND due_at < ?) AS overdue', [$today])
            ->first();

        return [
            'total'        => (int) $r->total,
            'acknowledged' => (int) $r->acknowledged,
            'read'         => (int) $r->read_only,
            'unread'       => (int) $r->unread,
            'overdue'      => (int) $r->overdue,
        ];
    }

    private function insertMissing(SopVersion $version, array $employeeIds, string $source, ?User $user): void
    {
        if (!$employeeIds) return;
        $have = SopDistribution::where('sop_version_id', $version->id)->whereIn('employee_id', $employeeIds)->pluck('employee_id')->flip();
        $now = now();
        $due = $version->requires_ack && $version->ack_due_days ? today()->addDays($version->ack_due_days)->toDateString() : null;

        $rows = [];
        foreach (array_unique($employeeIds) as $id) {
            if ($have->has($id)) continue;
            $rows[] = [
                'id' => (string) \Illuminate\Support\Str::orderedUuid(), 'sop_version_id' => $version->id, 'employee_id' => $id,
                'source' => $source, 'distributed_at' => $now, 'due_at' => $due, 'created_by' => $source === 'manual' ? $user?->id : null,
                'reminder_count' => 0, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            try {
                SopDistribution::insertOrIgnore($chunk);
            } catch (\Throwable $e) {
                Log::warning('Distribusi SOP gagal sebagian', ['sop_version_id' => $version->id, 'error' => $e->getMessage()]);
                throw $e;
            }
        }
    }
}
