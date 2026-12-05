<?php

namespace App\Console\Commands;

use App\Models\Training;
use App\Services\TrainingService;
use Illuminate\Console\Command;

/**
 * Harian untuk training yang berjalan:
 * 1. Cocokkan penerima dengan scope: karyawan baru / mutasi ikut mendapat (dan diberi notifikasi),
 *    yang keluar scope ditandai dikeluarkan. Tambahan manual tidak disentuh.
 * 2. Pengingat: batas selesai besok, atau sudah lewat batas (paling sering tiap 3 hari).
 */
class TrainingDaily extends Command
{
    protected $signature = 'training:daily {--no-remind : Hanya sinkron penerima}';
    protected $description = 'Sinkron penerima training dengan scope dan kirim pengingat batas';

    public function handle(TrainingService $service): int
    {
        $totals = ['added' => 0, 'removed' => 0, 'restored' => 0];
        Training::where('status', 'published')->each(function (Training $training) use ($service, &$totals) {
            try {
                foreach ($service->sync($training) as $k => $n) $totals[$k] += $n;
            } catch (\Throwable $e) {
                report($e);
                $this->warn("Gagal untuk {$training->code}: {$e->getMessage()}");
            }
        });
        $this->info("Penerima: ditambahkan {$totals['added']}, dikembalikan {$totals['restored']}, dikeluarkan {$totals['removed']}.");

        if (!$this->option('no-remind')) {
            $this->info('Pengingat dikirim ke ' . $service->remind() . ' penerima.');
        }

        return self::SUCCESS;
    }
}
