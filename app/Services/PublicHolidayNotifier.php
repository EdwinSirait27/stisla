<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\PublicHoliday;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Notifikasi push saat libur nasional (tabel ph) ditambah, diubah, dihapus, atau diimpor.
 *
 * Penerima mengikuti aturan yang sama dengan PublicHoliday::datesForEmployee dan API libur mobile:
 * tipe PH sesuai agama (Hindu → 'Hindu' + 'All', selain Hindu → 'Non Hindu' + 'All'), karyawan DW
 * tidak mendapat PH, dan PH hari Minggu hangus untuk store statis.
 *
 * Cara pakai (tambah / edit / hapus): $n = PublicHolidayNotifier::before([$tanggalLama, $tanggalBaru]);
 * ...simpan & sinkron roster...; $n->send();
 * Import (hanya menambah baris): PublicHolidayNotifier::afterInsert($tanggal, $kunciBaru)->send();
 * Libur yang berlaku untuk tiap karyawan dibandingkan sebelum dan sesudah perubahan, jadi hanya
 * karyawan yang liburnya benar-benar bertambah, batal, atau berganti keterangan yang diberi tahu
 * (mis. menambah PH 'Non Hindu' di tanggal yang sudah ada PH 'All' tidak mengirim apa-apa).
 * Beberapa tanggal sekaligus (import) diringkas jadi satu notifikasi per karyawan.
 * Hanya tanggal hari ini ke depan.
 */
class PublicHolidayNotifier
{
    private array $dates = [];
    private array $before = [];

    /** Catat libur yang berlaku untuk $dates SEBELUM perubahan (untuk edit: tanggal lama dan baru). */
    public static function before(iterable $dates): self
    {
        $n = new self();
        $n->dates = self::upcoming($dates);
        $n->before = $n->safeSnapshot();

        return $n;
    }

    /**
     * Setelah import: baris baru sudah tersimpan, jadi kondisi "sebelum" dihitung tanpa baris itu.
     * $newKeys: ["Y-m-d|Tipe", ...] untuk baris yang ditambahkan import.
     */
    public static function afterInsert(iterable $dates, array $newKeys): self
    {
        $n = new self();
        $n->dates = self::upcoming($dates);
        $n->before = $n->safeSnapshot(array_flip($newKeys));

        return $n;
    }

    private static function upcoming(iterable $dates): array
    {
        $today = today()->toDateString();

        return collect($dates)->filter()->map(fn($d) => Carbon::parse($d)->toDateString())
            ->filter(fn($d) => $d >= $today)->unique()->sort()->values()->all();
    }

    private function safeSnapshot(array $exclude = []): array
    {
        try {
            return $this->snapshot($exclude);
        } catch (\Throwable $e) {
            Log::warning('Snapshot libur nasional gagal: ' . $e->getMessage());
            $this->dates = []; // tanpa kondisi awal yang benar, lebih baik tidak mengirim apa-apa
            return [];
        }
    }

    /** Bandingkan dengan kondisi sekarang lalu antrekan notifikasinya. Tidak pernah menggagalkan simpan PH. */
    public function send(): void
    {
        try {
            if (!$this->dates) return;

            $after = $this->snapshot();
            $changes = [];
            foreach ($this->dates as $date) {
                $old = $this->before[$date] ?? [];
                $now = $after[$date] ?? [];
                foreach ($now as $employeeId => $remark) {
                    if (!array_key_exists($employeeId, $old) || $old[$employeeId] !== $remark) {
                        $changes[$employeeId]['added'][$date] = $remark;
                    }
                }
                foreach ($old as $employeeId => $remark) {
                    if (!array_key_exists($employeeId, $now)) {
                        $changes[$employeeId]['removed'][$date] = $remark;
                    }
                }
            }
            if (!$changes) return;

            // Karyawan dengan isi notifikasi yang sama dikirim sebagai satu kelompok
            $groups = [];
            foreach ($changes as $employeeId => $c) {
                [$title, $body] = self::message($c['added'] ?? [], $c['removed'] ?? []);
                $groups[$title . "\n" . $body]['ids'][] = $employeeId;
                $groups[$title . "\n" . $body]['msg'] = [$title, $body];
                $groups[$title . "\n" . $body]['dates'] = array_keys(($c['added'] ?? []) + ($c['removed'] ?? []));
            }
            $stamp = now()->format('YmdHis');
            foreach ($groups as $key => $g) {
                $dates = $g['dates'];
                sort($dates);
                PushNotifier::queue($g['ids'], 'holiday_changed', "ph:{$stamp}:" . substr(md5($key), 0, 12),
                    $g['msg'][0], $g['msg'][1], ['date_from' => $dates[0], 'date_to' => end($dates)]);
            }
        } catch (\Throwable $e) {
            Log::warning('Notifikasi libur nasional tidak dikirim: ' . $e->getMessage());
        }
    }

    /**
     * Libur yang berlaku per tanggal: [tanggal => [employee_id => keterangan]].
     * Sama dengan PublicHoliday::datesForEmployee, dihitung sekaligus untuk semua karyawan Active.
     */
    private function snapshot(array $exclude = []): array
    {
        if (!$this->dates) return [];

        $holidays = PublicHoliday::whereIn(DB::raw('DATE(date)'), $this->dates)->get(['date', 'type', 'remark'])
            ->reject(fn($ph) => isset($exclude[$ph->date->toDateString() . '|' . $ph->type]))
            ->groupBy(fn($ph) => $ph->date->toDateString());
        if ($holidays->isEmpty()) return [];

        $employees = Employee::where('status', 'Active')
            ->get(['id', 'religion', 'status_employee'])
            // Status tanpa PH diatur di PH Setting
            ->filter(fn($e) => \App\Models\PhSetting::eligible($e->status_employee));
        $staticStore = DB::table('employee_stores')->where('is_primary', true)
            ->whereIn('store_id', \App\Models\PhSetting::sundayVoidStoreIds())->pluck('employee_id')->flip();

        $result = [];
        foreach ($holidays as $date => $rows) {
            $isSunday = Carbon::parse($date)->isSunday();
            foreach ($employees as $e) {
                if ($isSunday && $staticStore->has($e->id)) continue;
                // PH khusus agamanya didahulukan, baru 'All': menambah PH 'All' di tanggal yang sudah punya
                // PH Hindu tidak dianggap "keterangan berubah" bagi karyawan Hindu
                $own = $e->religion === 'Hindu' ? 'Hindu' : 'Non Hindu';
                $ph = $rows->first(fn($r) => $r->type === $own) ?? $rows->first(fn($r) => $r->type === 'All');
                if ($ph) $result[$date][$e->id] = (string) $ph->remark;
            }
        }

        return $result;
    }

    /** [judul, isi] untuk satu karyawan. $added / $removed: [tanggal => keterangan]. */
    public static function message(array $added, array $removed): array
    {
        ksort($added);
        ksort($removed);
        $long = fn(string $d) => Carbon::parse($d)->locale('id')->translatedFormat('l, j F Y');
        $short = fn(string $d) => Carbon::parse($d)->locale('id')->translatedFormat('D j M');
        $list = fn(array $items) => collect($items)->map(fn($r, $d) => "{$short($d)} {$r}")->implode('; ');

        if ($added && !$removed) {
            if (count($added) === 1) {
                $d = array_key_first($added);
                return ["Libur nasional: {$added[$d]}", "{$long($d)} adalah hari libur nasional untuk Anda."];
            }
            return [count($added) . ' hari libur nasional untuk Anda', $list($added) . '.'];
        }
        if ($removed && !$added) {
            if (count($removed) === 1) {
                $d = array_key_first($removed);
                return ['Libur nasional dibatalkan', "{$removed[$d]} ({$long($d)}) tidak lagi menjadi hari libur untuk Anda. Cek roster untuk jadwal hari itu."];
            }
            return [count($removed) . ' hari libur nasional dibatalkan', $list($removed) . ' tidak lagi menjadi hari libur untuk Anda. Cek roster untuk jadwal hari itu.'];
        }

        return ['Hari libur nasional berubah', 'Libur: ' . $list($added) . '. Tidak lagi libur: ' . $list($removed) . '. Cek roster untuk jadwal Anda.'];
    }
}
