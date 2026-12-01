<?php

namespace App\Console\Commands;

use App\Models\Announcement;
use App\Models\AttendanceLog;
use App\Models\OvertimeAttendanceLog;
use App\Models\Overtimesubmissions;
use App\Models\Roster;
use App\Services\PushNotifier;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Notifikasi push terjadwal untuk aplikasi mobile (dijalankan tiap menit):
 *
 * Absensi (dari roster Work + shift; split shift per blok, shift malam lewat tengah malam ikut):
 * - reminder absen masuk  : BEFORE menit sebelum jam masuk, kalau belum absen masuk;
 * - reminder absen pulang : BEFORE menit sebelum jam pulang, kalau belum absen pulang;
 * - tidak absen masuk     : MISSED_CHECKIN_AFTER menit setelah jam masuk, kalau belum absen masuk;
 * - tidak absen pulang    : MISSED_CHECKOUT_AFTER menit setelah jam pulang, kalau belum absen pulang.
 * Karyawan exempt (tidak wajib absen) dilewati.
 *
 * Lembur (Overtimesubmissions Approved, start_time / end_time):
 * - reminder absen masuk lembur  : BEFORE menit sebelum start_time, kalau belum absen masuk lembur;
 * - reminder absen pulang lembur : BEFORE menit sebelum end_time, kalau belum absen pulang lembur;
 * - tidak absen masuk lembur     : MISSED_CHECKIN_AFTER menit setelah start_time, kalau belum absen masuk lembur;
 * - tidak absen pulang lembur    : MISSED_CHECKOUT_AFTER menit setelah end_time, kalau belum absen pulang lembur.
 * Belum check-in tidak menghentikan notifikasi pulang (absensi maupun lembur); pesannya menyebut belum absen masuk.
 *
 * Pengumuman: yang sudah terbit (publish_date <= hari ini), masih berlaku, dan belum pernah dikirim,
 * dikirim ke semua karyawan antara jam ANNOUNCE_FROM dan ANNOUNCE_UNTIL.
 *
 * Setiap notifikasi punya waktu jatuh tempo dan masih dikirim sampai WINDOW menit setelahnya (kalau
 * scheduler sempat terlambat). PushNotifier mencatat (karyawan, type, ref), jadi tidak ada yang terkirim dua kali.
 */
class SendAttendanceReminder extends Command
{
    protected $signature = 'attendance:send-reminder {--dry-run : Tampilkan notifikasi yang jatuh tempo tanpa mengirim}';
    protected $description = 'Notifikasi push mobile: reminder & tidak absen (roster dan lembur), pengumuman baru';

    public const BEFORE = 5;
    public const MISSED_CHECKIN_AFTER = 15;
    public const MISSED_CHECKOUT_AFTER = 30;
    private const WINDOW = 30;
    private const ANNOUNCE_FROM = 7;
    private const ANNOUNCE_UNTIL = 21;

    public function handle(PushNotifier $notifier): int
    {
        $now = now();
        $items = array_merge($this->attendanceItems($now), $this->overtimeItems($now));

        if ($this->option('dry-run')) {
            foreach ($items as $i) $this->line("[{$i['type']}] {$i['employee_id']} — {$i['title']}: {$i['body']}");
            $this->info(count($items) . ' notifikasi jatuh tempo (tidak dikirim).');
            return self::SUCCESS;
        }

        if ($items) {
            $r = $notifier->sendMany($items);
            $this->info("Reminder: {$r['sent']} terkirim, {$r['failed']} gagal, {$r['no_token']} tanpa token, {$r['skipped']} dilewati.");
        }

        $this->announcements($notifier, $now);

        return self::SUCCESS;
    }

    /** Jatuh tempo sekarang: $at <= now < $at + $window menit. */
    private function due(Carbon $now, Carbon $at, int $window = self::WINDOW): bool
    {
        return $now->gte($at) && $now->lt($at->copy()->addMinutes($window));
    }

    private function attendanceItems(Carbon $now): array
    {
        $dates = [$now->copy()->subDay()->toDateString(), $now->toDateString()];

        $rosters = Roster::whereIn('date', $dates)
            ->where('day_type', 'Work')
            ->whereNotNull('shift_id')
            ->with(['employee:id,employee_name,attendance_type,status', 'shift:id,shift_name,start_time,end_time,is_split,break_start,break_end'])
            ->get()
            ->filter(fn($r) => $r->employee && $r->shift && $r->employee->status === 'Active' && !$r->employee->isAttendanceExempt());
        if ($rosters->isEmpty()) return [];

        // Hitung jadwal dulu, ambil log absensi hanya untuk roster yang punya notifikasi jatuh tempo
        $due = [];
        foreach ($rosters as $roster) {
            $blocks = $this->blocks($roster);
            foreach ($blocks as $n => [$start, $end]) {
                $checks = [
                    'checkin_reminder'  => [$start->copy()->subMinutes(self::BEFORE), $start],
                    'checkout_reminder' => [$end->copy()->subMinutes(self::BEFORE), $end],
                    'checkin_missed'    => [$start->copy()->addMinutes(self::MISSED_CHECKIN_AFTER), null],
                    'checkout_missed'   => [$end->copy()->addMinutes(self::MISSED_CHECKOUT_AFTER), null],
                ];
                foreach ($checks as $kind => [$at, $until]) {
                    $window = $until ? (int) $at->diffInMinutes($until) : self::WINDOW;
                    if ($this->due($now, $at, $window)) {
                        $due[] = compact('roster', 'kind', 'start', 'end') + ['session' => $n + 1, 'split' => count($blocks) > 1];
                    }
                }
            }
        }
        if (!$due) return [];

        $logs = AttendanceLog::whereIn('employee_id', collect($due)->pluck('roster.employee_id')->unique()->values())
            ->whereIn('work_date', $dates)
            ->where('status', '!=', 'rejected')
            ->get(['employee_id', 'work_date', 'type', 'session'])
            ->groupBy(fn($l) => $l->employee_id . '|' . Carbon::parse($l->work_date)->toDateString() . '|' . (int) ($l->session ?: 1));

        $items = [];
        foreach ($due as $d) {
            $roster = $d['roster'];
            $workDate = $roster->date->toDateString();
            $own = $logs->get($roster->employee_id . '|' . $workDate . '|' . $d['session'], collect());
            $in = $own->contains('type', 'checkin');
            $out = $own->contains('type', 'checkout');

            // Checkout tetap diingatkan walau belum check-in: API menolak checkout tanpa check-in, jadi
            // pesannya meminta karyawan absen / menghubungi atasan, bukan sekadar "jangan lupa absen pulang".
            $skip = match ($d['kind']) {
                'checkin_reminder', 'checkin_missed'   => $in,
                'checkout_reminder', 'checkout_missed' => $out,
            };
            if ($skip) continue;

            $shift = $roster->shift->shift_name . ($d['split'] ? " blok {$d['session']}" : '');
            $startAt = $d['start']->format('H:i');
            $endAt = $d['end']->format('H:i');
            [$title, $body] = match (true) {
                $d['kind'] === 'checkin_reminder'  => ['Sebentar lagi jam masuk', "Shift {$shift} mulai pukul {$startAt}. Jangan lupa absen masuk."],
                $d['kind'] === 'checkin_missed'    => ['Anda tidak absen masuk', "Shift {$shift} mulai pukul {$startAt} dan belum ada absen masuk. Segera absen atau hubungi atasan Anda."],
                $d['kind'] === 'checkout_reminder' && $in => ['Sebentar lagi jam pulang', "Shift {$shift} selesai pukul {$endAt}. Jangan lupa absen pulang."],
                $d['kind'] === 'checkout_reminder' => ['Sebentar lagi jam pulang', "Shift {$shift} selesai pukul {$endAt}, tapi Anda belum absen masuk. Segera absen atau hubungi atasan Anda."],
                $in                                => ['Anda tidak absen pulang', "Shift {$shift} selesai pukul {$endAt} dan belum ada absen pulang. Segera absen pulang atau hubungi atasan Anda."],
                default                            => ['Anda tidak absen', "Shift {$shift} ({$startAt}–{$endAt}) tidak ada absen masuk maupun absen pulang. Hubungi atasan Anda."],
            };

            $items[] = [
                'employee_id' => $roster->employee_id,
                'type'  => 'attendance_' . $d['kind'],
                'ref'   => "{$roster->id}:{$d['session']}:" . $d['start']->format('Hi') . '-' . $d['end']->format('Hi'),
                'title' => $title,
                'body'  => $body,
                'data'  => ['work_date' => $workDate, 'session' => $d['session'],
                            'start_at' => $d['start']->toIso8601String(), 'end_at' => $d['end']->toIso8601String()],
            ];
        }

        return $items;
    }

    /**
     * Blok kerja roster sebagai waktu lengkap: [[start, end], ...]. Jam pulang yang lebih kecil dari jam
     * masuk berarti hari berikutnya (shift malam); blok 2 split shift tidak pernah sebelum blok 1 selesai.
     */
    private function blocks(Roster $roster): array
    {
        $base = $roster->date->toDateString();
        $result = [];
        $prevEnd = null;
        foreach ($roster->shift->blocks() as [$s, $e]) {
            if (!$s || !$e) continue;
            $start = Carbon::parse("{$base} {$s}");
            while ($prevEnd && $start->lt($prevEnd)) $start->addDay();
            $end = Carbon::parse($start->toDateString() . " {$e}");
            if ($end->lte($start)) $end->addDay();
            $result[] = [$start, $end];
            $prevEnd = $end;
        }
        return $result;
    }

    private function overtimeItems(Carbon $now): array
    {
        $overtimes = Overtimesubmissions::where('status', 'Approved')
            ->whereBetween('date', [$now->copy()->subDay()->toDateString(), $now->copy()->addDay()->toDateString()])
            ->whereNotNull('start_time')->whereNotNull('end_time')
            ->whereHas('balance', fn($q) => $q->where('status', '!=', 'cancelled'))
            ->get(['id', 'employee_id', 'date', 'end_date', 'start_time', 'end_time']);

        // Waktu dan batas kirim sama dengan absensi roster
        $due = [];
        foreach ($overtimes as $ot) {
            [$start, $end] = OvertimeAttendanceLog::overtimeWindow($ot);
            $checks = [
                'checkin_reminder'  => [$start->copy()->subMinutes(self::BEFORE), self::BEFORE],
                'checkout_reminder' => [$end->copy()->subMinutes(self::BEFORE), self::BEFORE],
                'checkin_missed'    => [$start->copy()->addMinutes(self::MISSED_CHECKIN_AFTER), self::WINDOW],
                'checkout_missed'   => [$end->copy()->addMinutes(self::MISSED_CHECKOUT_AFTER), self::WINDOW],
            ];
            foreach ($checks as $kind => [$at, $window]) {
                if ($this->due($now, $at, $window)) {
                    $due[] = compact('ot', 'kind', 'start', 'end');
                }
            }
        }
        if (!$due) return [];

        $logs = OvertimeAttendanceLog::whereIn('overtime_submission_id', collect($due)->pluck('ot.id')->unique()->values())
            ->get(['overtime_submission_id', 'type'])->groupBy('overtime_submission_id');

        $items = [];
        foreach ($due as $d) {
            $own = $logs->get($d['ot']->id, collect());
            $in = $own->contains('type', 'checkin');
            // Sama dengan absensi: notifikasi pulang lembur tetap dikirim walau belum check-in lembur
            $skip = str_starts_with($d['kind'], 'checkin') ? $in : $own->contains('type', 'checkout');
            if ($skip) continue;

            $startAt = $d['start']->format('H:i');
            $endAt = $d['end']->format('H:i');
            [$title, $body] = match (true) {
                $d['kind'] === 'checkin_reminder'  => ['Sebentar lagi lembur dimulai', "Lembur Anda mulai pukul {$startAt}. Jangan lupa absen masuk lembur."],
                $d['kind'] === 'checkin_missed'    => ['Anda tidak absen masuk lembur', "Lembur Anda mulai pukul {$startAt} dan belum ada absen masuk lembur. Segera absen atau hubungi atasan Anda."],
                $d['kind'] === 'checkout_reminder' && $in => ['Sebentar lagi lembur selesai', "Lembur Anda selesai pukul {$endAt}. Jangan lupa absen pulang lembur."],
                $d['kind'] === 'checkout_reminder' => ['Sebentar lagi lembur selesai', "Lembur Anda selesai pukul {$endAt}, tapi Anda belum absen masuk lembur. Segera absen atau hubungi atasan Anda."],
                $in                                => ['Anda tidak absen pulang lembur', "Lembur Anda selesai pukul {$endAt} dan belum ada absen pulang lembur. Segera absen pulang lembur atau hubungi atasan Anda."],
                default                            => ['Anda tidak absen lembur', "Lembur Anda ({$startAt}–{$endAt}) tidak ada absen masuk maupun absen pulang. Hubungi atasan Anda."],
            };

            $items[] = [
                'employee_id' => $d['ot']->employee_id,
                'type'  => "overtime_{$d['kind']}",
                'ref'   => $d['ot']->id . ':' . $d['start']->format('YmdHi') . '-' . $d['end']->format('YmdHi'),
                'title' => $title,
                'body'  => $body,
                'data'  => ['overtime_submission_id' => $d['ot']->id,
                            'start_at' => $d['start']->toIso8601String(), 'end_at' => $d['end']->toIso8601String()],
            ];
        }

        return $items;
    }

    private function announcements(PushNotifier $notifier, Carbon $now): void
    {
        if ($now->hour < self::ANNOUNCE_FROM || $now->hour > self::ANNOUNCE_UNTIL) return;

        $today = $now->toDateString();
        $pending = Announcement::whereNull('push_sent_at')
            ->whereNotNull('publish_date')->whereDate('publish_date', '<=', $today)
            ->where(fn($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $today))
            ->orderBy('publish_date')->orderBy('created_at')
            ->get(['id', 'title', 'content']);

        foreach ($pending as $a) {
            // Klaim dulu: proses lain yang berjalan bersamaan tidak ikut mengirim
            if (!Announcement::whereKey($a->id)->whereNull('push_sent_at')->update(['push_sent_at' => now()])) continue;

            $text = preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/li|\/h[1-6]|\/div)[^>]*>/i', ' ', (string) $a->content) ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '';
            $r = $notifier->send(null, 'announcement', 'announcement:' . $a->id,
                'Pengumuman: ' . ($a->title ?: 'Tanpa judul'),
                Str::limit(trim($text), 150) ?: 'Ketuk untuk membaca pengumuman.',
                ['id' => $a->id, 'announcement_id' => $a->id]);
            $this->info("Pengumuman {$a->id}: {$r['sent']} terkirim, {$r['no_token']} tanpa token, {$r['failed']} gagal.");
        }
    }
}
