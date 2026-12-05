<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use App\Jobs\GeneratePayrollIntroLetterJob;
use App\Jobs\GenerateSuratPengantarKaryawan;
use App\Jobs\GeneratePaklaringJob;
use App\Jobs\SendWhatsappReminder3Month;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // $schedule->command('inspire')->hourly();
        // Catatan sesi web yang sudah habis, dan token aplikasi mobile yang sudah kedaluwarsa
        $schedule->command('sessions:cleanup')->hourly();
        $schedule->command('sanctum:prune-expired --hours=24')->dailyAt('03:15');
        // Token mobile yang tidak dipakai 30 hari dihapus, push token-nya dimatikan
        $schedule->command('mobile:prune-tokens')->hourly()->withoutOverlapping();
        $schedule->command('payrolls:delete-old')->daily();
        $schedule->command('leave:anniversary')->dailyAt('23:10');
        $schedule->command('reminder:probation')->dailyAt('08:00');
        $schedule->job(new SendWhatsappReminder3Month)->dailyAt('08:00');
        $schedule->command('reminder:probation')->dailyAt('08:00');
        $schedule->job(new GeneratePayrollIntroLetterJob)
            ->everyFiveMinutes()
            ->name('generate-payroll-intro-letter')
            ->withoutOverlapping();
        $schedule->job(new GenerateSuratPengantarKaryawan)
            ->everyFiveMinutes()
            ->name('generate-pengantar-karyawan-intro-letter')
            ->withoutOverlapping();
        $schedule->job(new GeneratePaklaringJob)
            ->everyFiveMinutes()
            ->name('generate-paklaring')
            ->withoutOverlapping();
        $schedule->command('sync:primary-position')
            ->everyFiveMinutes();
        $schedule->command('sync:primary-department')
            ->everyFiveMinutes();
        $schedule->command('sync:primary-store')
            ->everyFiveMinutes();
        // Notifikasi push mobile: reminder absen / lembur 5 menit sebelumnya, tidak absen, pengumuman baru
        $schedule->command('attendance:send-reminder')
            ->everyMinute()
            ->timezone('Asia/Makassar')
            ->withoutOverlapping(5);
        $schedule->command('model:prune', ['--model' => [\App\Models\PushNotificationLog::class]])
            ->dailyAt('03:30')
            ->timezone('Asia/Makassar');
        $schedule->command('contracts:expire')
            ->dailyAt('00:10')
            ->timezone('Asia/Makassar')
            ->withoutOverlapping();
        $schedule->command('sk:apply-effective')
            ->dailyAt('00:15')
            ->timezone('Asia/Makassar')
            ->withoutOverlapping();
        $schedule->command('documents:expire-surat-tugas')
            ->everyFiveMinutes()
            ->timezone('Asia/Makassar')
            ->withoutOverlapping();
        $schedule->command('toil:expire-balances')
            ->dailyAt('00:10')
            ->timezone('Asia/Makassar')
            ->withoutOverlapping();
        // Karyawan baru / mutasi ikut menerima SOP yang scope-nya mencakup mereka
        $schedule->command('sop:sync-distributions')
            ->dailyAt('01:30')
            ->timezone('Asia/Makassar')
            ->withoutOverlapping();
        // Training: karyawan baru / mutasi ikut mendapat training, lalu pengingat batas (pagi hari)
        $schedule->command('training:daily')
            ->dailyAt('07:30')
            ->timezone('Asia/Makassar')
            ->withoutOverlapping();
    }
    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__ . '/Commands');
        require base_path('routes/console.php');
    }
    protected $commands = [
        \App\Console\Commands\SendPayrollEmails::class,
        \App\Console\Commands\DeleteOldPayrolls::class,
        \App\Console\Commands\GiveAnnualLeave::class,
    ];
}
