<?php

namespace App\Jobs;

use App\Models\Roster;
use App\Models\Shifts;
use App\Services\PushNotifier;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Notifikasi push "jam shift berubah" saat jam master shift diubah (menu Shift).
 *
 * Mengubah jam shift tidak menyentuh baris roster, jadi NotifyRosterChanged tidak terpicu. Job ini
 * mengirim ke setiap karyawan yang punya jadwal kerja (day_type Work) dengan shift tersebut mulai
 * hari ini s/d MAX_DAYS ke depan, satu notifikasi per karyawan.
 *
 * Diringkas seperti notifikasi roster: beberapa kali simpan dalam DELAY menit jadi satu notifikasi,
 * berisi jam sebelum perubahan pertama dan jam terbaru. Kalau jamnya dikembalikan seperti semula
 * sebelum terkirim, tidak ada notifikasi. Yang dihitung hanya jam kerja (masuk, pulang, blok split
 * shift); nama shift dan jam istirahat tidak.
 */
class NotifyShiftChanged implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const DELAY_MINUTES = 2;
    public const MAX_DAYS = 62;
    /** Kolom yang menentukan jam kerja shift. */
    public const TIME_FIELDS = ['start_time', 'end_time', 'is_split', 'break_start', 'break_end'];

    public int $tries = 1;

    public function __construct(public string $shiftId) {}

    private static function key(string $shiftId): string
    {
        return "push:shift:{$shiftId}";
    }

    /** "08:00–17:00", atau "07:00–11:00 & 17:00–21:00" untuk split shift. */
    public static function hours(Shifts $shift): string
    {
        return collect($shift->blocks())
            ->map(fn($b) => substr((string) $b[0], 0, 5) . '–' . substr((string) $b[1], 0, 5))
            ->implode(' & ');
    }

    /** Dipanggil dari Shifts::updated. Tidak pernah menggagalkan penyimpanan shift. */
    public static function remember(Shifts $shift): void
    {
        try {
            $before = self::hours((new Shifts)->forceFill($shift->getOriginal()));
            if ($before === self::hours($shift)) return; // mis. "08:00" → "08:00:00"

            $key = self::key($shift->id);
            Cache::lock("{$key}:lock", 5)->block(3, function () use ($key, $before, $shift) {
                // Jam sebelum perubahan PERTAMA dalam rentang ringkasan
                Cache::add("{$key}:before", $before, now()->addHours(2));
                if (Cache::add("{$key}:queued", 1, now()->addHour())) {
                    static::dispatch($shift->id)->delay(now()->addMinutes(self::DELAY_MINUTES));
                }
            });
        } catch (\Throwable $e) {
            Log::warning('Notifikasi jam shift tidak dijadwalkan: ' . $e->getMessage(), ['shift_id' => $shift->id]);
        }
    }

    /** Jadwal kerja dengan shift ini, hari ini s/d MAX_DAYS ke depan: [employee_id => [tanggal, ...]]. */
    public static function affected(string $shiftId): array
    {
        return Roster::where('shift_id', $shiftId)
            ->where('day_type', 'Work')
            ->whereBetween('date', [today()->toDateString(), today()->addDays(self::MAX_DAYS)->toDateString()])
            ->whereNotNull('employee_id')
            ->orderBy('date')
            ->get(['employee_id', 'date'])
            ->groupBy('employee_id')
            ->map(fn($rows) => $rows->map(fn($r) => $r->date->toDateString())->values()->all())
            ->all();
    }

    public function handle(PushNotifier $notifier): void
    {
        $key = self::key($this->shiftId);
        $before = Cache::lock("{$key}:lock", 5)->block(5, function () use ($key) {
            $before = Cache::pull("{$key}:before");
            Cache::forget("{$key}:queued");
            return $before;
        });

        $shift = Shifts::find($this->shiftId);
        if (!$shift || !$before) return;
        $after = self::hours($shift);
        if ($before === $after) return; // dikembalikan ke jam semula sebelum terkirim

        $affected = self::affected($shift->id);
        if (!$affected) return;

        $stamp = now()->format('YmdHis');
        $notifier->sendMany(collect($affected)->map(function (array $dates, string $employeeId) use ($shift, $before, $after, $stamp) {
            [$title, $body] = self::message($shift->shift_name, $before, $after, $dates);
            return [
                'employee_id' => $employeeId,
                'type'        => 'roster_shift_changed',
                'ref'         => "shift:{$shift->id}:{$stamp}",
                'title'       => $title,
                'body'        => $body,
                'data'        => ['date_from' => $dates[0], 'date_to' => end($dates), 'shift_id' => $shift->id],
            ];
        })->values());
    }

    /** [judul, isi] untuk satu karyawan. $dates urut naik. */
    public static function message(string $shiftName, string $before, string $after, array $dates): array
    {
        $day = fn(string $d) => Carbon::parse($d)->locale('id')->translatedFormat('l, j F Y');
        $when = count($dates) === 1
            ? "Berlaku untuk jadwal Anda {$day($dates[0])}."
            : 'Berlaku untuk ' . count($dates) . " jadwal Anda mulai {$day($dates[0])}.";

        return ['Jam shift Anda berubah', "Shift {$shiftName} sekarang {$after} (sebelumnya {$before}). {$when}"];
    }
}
