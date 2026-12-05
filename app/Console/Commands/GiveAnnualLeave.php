<?php

namespace App\Console\Commands;

use App\Models\AnnualLeaveSetting;
use App\Models\Leavebalance;
use Illuminate\Console\Command;

/**
 * Memberi saldo Annual Leave tahun berjalan, sekali per karyawan per tahun kalender (dijadwalkan
 * harian 23:10 di Kernel, jadi karyawan yang masa kerjanya baru cukup di tengah tahun ikut diberi
 * malam itu juga). Jatah, masa kerja minimal, dan status yang dikecualikan diatur di halaman
 * Pengaturan Annual Leave (AnnualLeaveSetting). Saldo yang sudah ada tidak pernah diubah.
 */
class GiveAnnualLeave extends Command
{
    protected $signature = 'leave:anniversary {--dry-run : Tampilkan siapa yang akan diberi tanpa menyimpan}';
    protected $description = 'Beri saldo Annual Leave tahun berjalan sesuai Pengaturan Annual Leave';

    public function handle(): int
    {
        $setting = AnnualLeaveSetting::current();
        $year    = now()->year;
        $dry     = (bool) $this->option('dry-run');

        $this->info(sprintf(
            'Annual Leave %d: %s hari (%s hari untuk %d grading terpilih), masa kerja minimal %d bulan, dikecualikan: %s%s',
            $year,
            AnnualLeaveSetting::num($setting->regular_days),
            AnnualLeaveSetting::num($setting->grading_days),
            count($setting->gradingIds()),
            $setting->min_tenure_months,
            $setting->excluded() ? implode(', ', $setting->excluded()) : 'tidak ada',
            $dry ? ' [dry run]' : ''
        ));

        $given = 0;
        $skipped = 0;

        $setting->eligibleQuery()
            ->select('id', 'employee_name', 'grading_id')
            ->whereNotExists(fn($q) => $q->from('leave_balances_tables')
                ->whereColumn('leave_balances_tables.employee_id', 'employees_tables.id')
                ->where('leave_balances_tables.leave_type_id', AnnualLeaveSetting::LEAVE_TYPE_ID)
                ->where('leave_balances_tables.year', $year))
            ->orderBy('id')
            ->chunkById(200, function ($employees) use ($setting, $year, $dry, &$given, &$skipped) {
                foreach ($employees as $emp) {
                    $days = $setting->daysFor($emp);
                    if ($dry) {
                        $this->line("  akan diberi {$days} hari: {$emp->employee_name}");
                        $given++;
                        continue;
                    }

                    // firstOrCreate: aman kalau command jalan dua kali bersamaan
                    $balance = Leavebalance::firstOrCreate(
                        ['employee_id' => $emp->id, 'leave_type_id' => AnnualLeaveSetting::LEAVE_TYPE_ID, 'year' => $year],
                        ['balance_days' => $days]
                    );
                    $balance->wasRecentlyCreated ? $given++ : $skipped++;
                }
            });

        $this->info(($dry ? 'Akan diberi: ' : 'Diberi: ') . $given . ($skipped ? ", sudah ada: {$skipped}" : '') . '.');

        return self::SUCCESS;
    }
}
