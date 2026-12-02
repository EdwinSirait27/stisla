<?php

namespace App\Console\Commands;

use App\Models\SopVersion;
use App\Services\SopDistributionService;
use Illuminate\Console\Command;

/**
 * Mencocokkan ulang distribusi semua SOP yang berlaku dengan scope-nya: karyawan baru atau yang
 * mutasi ke lokasi / jabatan / departemen dalam scope ikut menerima SOP, yang keluar scope
 * ditandai dikeluarkan (riwayat bacanya tetap). Tambahan manual tidak disentuh.
 */
class SyncSopDistributions extends Command
{
    protected $signature = 'sop:sync-distributions';
    protected $description = 'Cocokkan distribusi SOP yang berlaku dengan scope (karyawan baru / mutasi)';

    public function handle(SopDistributionService $distribution): int
    {
        $totals = ['added' => 0, 'removed' => 0, 'restored' => 0];
        SopVersion::where('status', 'published')->whereHas('sop', fn($q) => $q->where('status', 'active'))
            ->each(function (SopVersion $version) use ($distribution, &$totals) {
                try {
                    foreach ($distribution->sync($version) as $k => $n) $totals[$k] += $n;
                } catch (\Throwable $e) {
                    report($e);
                    $this->warn("Gagal untuk versi {$version->id}: {$e->getMessage()}");
                }
            });

        $this->info("Ditambahkan {$totals['added']}, dikembalikan {$totals['restored']}, dikeluarkan {$totals['removed']}.");

        return self::SUCCESS;
    }
}
