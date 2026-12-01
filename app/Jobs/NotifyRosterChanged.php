<?php

namespace App\Jobs;

use App\Models\Roster;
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
 * Notifikasi push "roster diatur / diubah" untuk satu karyawan.
 *
 * Roster disimpan per hari dari banyak tempat (grid roster, auto roster, import, cuti, TOIL), sering
 * puluhan baris sekaligus. Setiap simpan hanya mencatat tanggalnya (Roster::booted → remember());
 * notifikasi dikirim sekali, DELAY menit setelah simpan pertama, berisi ringkasan semua tanggal yang
 * berubah dalam rentang itu. Isi diambil ulang dari database saat dikirim, jadi selalu jadwal terbaru.
 * Hanya tanggal hari ini s/d MAX_DAYS ke depan; mengubah roster yang sudah lewat tidak dikirim.
 */
class NotifyRosterChanged implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const DELAY_MINUTES = 2;
    private const MAX_DAYS = 62;

    public int $tries = 1;

    public function __construct(public string $employeeId) {}

    private static function key(string $employeeId): string
    {
        return "push:roster:{$employeeId}";
    }

    private static int $muted = 0;

    /**
     * Jalankan $fn tanpa notifikasi roster. Dipakai sinkron libur nasional: perubahan roster karena PH
     * sudah diberitahukan lewat notifikasi libur nasional (PublicHolidayNotifier), jadi tidak dobel.
     */
    public static function quietly(callable $fn): mixed
    {
        self::$muted++;
        try {
            return $fn();
        } finally {
            self::$muted--;
        }
    }

    /** Catat tanggal roster yang berubah; tidak pernah menggagalkan penyimpanan roster. */
    public static function remember(?string $employeeId, $date): void
    {
        if (!$employeeId || !$date || self::$muted > 0) return;

        try {
            $day = Carbon::parse($date)->startOfDay();
            if ($day->lt(today()) || $day->gt(today()->addDays(self::MAX_DAYS))) return;

            $key = self::key($employeeId);
            Cache::lock("{$key}:lock", 5)->block(3, function () use ($key, $day, $employeeId) {
                $dates = Cache::get("{$key}:dates", []);
                $dates[$day->toDateString()] = true;
                Cache::put("{$key}:dates", $dates, now()->addHours(2));

                if (Cache::add("{$key}:queued", 1, now()->addHour())) {
                    static::dispatch($employeeId)->delay(now()->addMinutes(self::DELAY_MINUTES));
                }
            });
        } catch (\Throwable $e) {
            Log::warning('Notifikasi roster tidak dijadwalkan: ' . $e->getMessage(), ['employee_id' => $employeeId]);
        }
    }

    public function handle(PushNotifier $notifier): void
    {
        $key = self::key($this->employeeId);
        $dates = Cache::lock("{$key}:lock", 5)->block(5, function () use ($key) {
            $dates = array_keys(Cache::pull("{$key}:dates", []));
            Cache::forget("{$key}:queued");
            return $dates;
        });
        if (!$dates) return;

        $rosters = Roster::with('shift:id,shift_name,start_time,end_time,is_split,break_start,break_end')
            ->where('employee_id', $this->employeeId)
            ->whereIn('date', $dates)
            ->orderBy('date')
            ->get();
        if ($rosters->isEmpty()) return;

        [$title, $body] = self::message($rosters);
        $from = $rosters->first()->date->toDateString();
        $to = $rosters->last()->date->toDateString();

        $notifier->send([$this->employeeId], 'roster', 'roster:' . now()->format('YmdHis') . ':' . substr(md5(implode(',', $dates)), 0, 8),
            $title, $body, ['date_from' => $from, 'date_to' => $to]);
    }

    /** [judul, isi] dari roster yang berubah (urut tanggal). */
    public static function message($rosters): array
    {
        $describe = function (Roster $r): string {
            if ($r->day_type === 'Work' && $r->shift) {
                $blocks = collect($r->shift->blocks())->map(fn($b) => substr((string) $b[0], 0, 5) . '–' . substr((string) $b[1], 0, 5))->implode(' & ');
                return "{$r->shift->shift_name} {$blocks}";
            }
            return match ($r->day_type) {
                'Work'           => 'Kerja (shift belum diatur)',
                'Off'            => 'Libur',
                'TOIL Off'       => 'Libur TOIL',
                'Public Holiday', 'Holiday' => 'Libur nasional',
                'Leave'          => 'Cuti',
                default          => (string) $r->day_type,
            };
        };
        $date = fn(Roster $r, string $format) => $r->date->locale('id')->translatedFormat($format);

        if ($rosters->count() === 1) {
            $r = $rosters->first();
            return ['Roster Anda diperbarui', "{$date($r, 'l, j F Y')}: {$describe($r)}."];
        }
        if ($rosters->count() <= 3) {
            return ['Roster Anda diperbarui', $rosters->map(fn($r) => "{$date($r, 'D j M')}: {$describe($r)}")->implode('; ') . '.'];
        }

        $work = $rosters->where('day_type', 'Work')->count();
        $other = $rosters->count() - $work;
        $first = $rosters->first();
        $last = $rosters->last();
        $range = $date($first, 'j M') . ' – ' . $date($last, 'j M Y');
        $parts = array_filter([$work ? "{$work} hari kerja" : null, $other ? "{$other} hari libur/cuti" : null]);

        return ['Roster Anda diperbarui', "Roster {$range} sudah diatur (" . implode(', ', $parts) . '). Buka aplikasi untuk melihat jadwal lengkap.'];
    }
}
