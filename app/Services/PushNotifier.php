<?php

namespace App\Services;

use App\Jobs\SendPushNotification;
use App\Models\Employee;
use App\Models\PushNotificationLog;
use App\Models\PushToken;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

/**
 * Notifikasi push ke aplikasi mobile lewat Expo Push API.
 *
 * - Penerima: karyawan Active yang akunnya punya permission mobile.attendance (sama dengan syarat
 *   EnsureMobileAccess) dan punya push token aktif.
 * - Sekali kirim per (karyawan, type, ref): baris push_notification_logs dibuat dulu dengan kunci unik,
 *   jadi scheduler tiap menit atau event yang terpicu dua kali tidak membuat notifikasi ganda.
 * - Karyawan tanpa token tetap dicatat (status no_token) supaya tidak dicoba ulang terus.
 * - Token yang ditolak Expo (DeviceNotRegistered) dinonaktifkan.
 *
 * Payload data untuk aplikasi (hooks/usePushNotification.ts di hrx-attendance-app):
 * - type : kategori layar yang dibuka: attendance | overtime | roster | announcement (+ id);
 * - kind : jenis notifikasi lengkap (sama dengan push_notification_logs.type), ref, notification_id.
 * channelId Android: "default" (ada di semua build aplikasi), atau attendance / announcements kalau
 * services.expo.channels aktif. Channel yang belum dibuat aplikasi bisa membuat notifikasi tidak tampil,
 * jadi aktifkan setelah semua karyawan memakai build aplikasi yang membuat channel tersebut.
 */
class PushNotifier
{
    private const EXPO_URL = 'https://exp.host/--/api/v2/push/send';
    private const CHUNK = 100;

    /** Kirim lewat queue setelah transaksi selesai (untuk dipanggil dari request web / API). */
    public static function queue(?iterable $employeeIds, string $type, string $ref, string $title, string $body, array $data = []): void
    {
        $ids = $employeeIds === null ? null : collect($employeeIds)->filter()->unique()->values()->all();
        if ($ids === []) return;

        SendPushNotification::dispatch($ids, $type, $ref, $title, $body, $data)->afterCommit();
    }

    /**
     * Kirim satu notifikasi yang sama ke banyak karyawan sekarang.
     * $employeeIds null = semua karyawan yang memenuhi syarat (pengumuman).
     * Hasil: jumlah [recipients, sent, failed, no_token, skipped (sudah pernah dikirim / tidak memenuhi syarat)].
     */
    public function send(?iterable $employeeIds, string $type, string $ref, string $title, string $body, array $data = []): array
    {
        $users = $this->eligibleUsers($employeeIds === null ? null : collect($employeeIds));
        $requested = $employeeIds === null ? $users->count() : collect($employeeIds)->filter()->unique()->count();

        $result = $this->deliver($users->map(fn($u) => [
            'user_id' => $u->id, 'employee_id' => $u->employee_id,
            'type' => $type, 'ref' => $ref, 'title' => $title, 'body' => $body, 'data' => $data,
        ]));
        $result['skipped'] += max(0, $requested - $users->count());

        return $result;
    }

    /**
     * Kirim banyak notifikasi berbeda sekaligus (reminder terjadwal).
     * $items: [['employee_id', 'type', 'ref', 'title', 'body', 'data' => []], ...]
     */
    public function sendMany(iterable $items): array
    {
        $items = collect($items);
        $users = $this->eligibleUsers($items->pluck('employee_id'))->keyBy('employee_id');

        $result = $this->deliver($items->filter(fn($i) => $users->has($i['employee_id']))
            ->map(fn($i) => $i + ['user_id' => $users[$i['employee_id']]->id, 'data' => []])->values());
        $result['skipped'] += $items->count() - $items->filter(fn($i) => $users->has($i['employee_id']))->count();

        return $result;
    }

    /** Klaim (employee, type, ref), ambil token, kirim ke Expo, catat hasilnya. */
    private function deliver(Collection $items): array
    {
        $result = ['recipients' => 0, 'sent' => 0, 'failed' => 0, 'no_token' => 0, 'skipped' => 0];
        if ($items->isEmpty()) return $result;

        $items = $items->map(fn($i) => array_merge($i, [
            'title' => Str::limit($this->oneLine((string) $i['title']), 120, '…'),
            'body'  => Str::limit($this->oneLine((string) $i['body']), 400, '…'),
            'ref'   => Str::limit((string) $i['ref'], 120, ''),
            'data'  => $i['data'] ?? [],
        ]));

        // 1. Klaim. Kunci unik (employee_id, type, ref): yang sudah ada = sudah pernah dikirim → dilewati.
        $now = now();
        $claims = $items->mapWithKeys(fn($i) => [Uuid::uuid7()->toString() => $i]);
        foreach ($claims->chunk(500) as $chunk) {
            DB::table('push_notification_logs')->insertOrIgnore($chunk->map(fn($i, $id) => [
                'id' => $id, 'employee_id' => $i['employee_id'], 'type' => $i['type'], 'ref' => $i['ref'],
                'title' => $i['title'], 'body' => $i['body'], 'data' => json_encode($i['data']),
                'status' => 'queued', 'created_at' => $now, 'updated_at' => $now,
            ])->values()->all());
        }
        $mine = collect();
        foreach ($claims->keys()->chunk(1000) as $ids) {
            $mine = $mine->merge(PushNotificationLog::whereIn('id', $ids->all())->pluck('id'));
        }
        $mine = $mine->flip();
        $claims = $claims->filter(fn($i, $id) => $mine->has($id));
        $result['skipped'] = $items->count() - $claims->count();
        $result['recipients'] = $claims->count();
        if ($claims->isEmpty()) return $result;

        // 2. Token aktif per user
        $tokens = PushToken::whereIn('user_id', $claims->pluck('user_id')->unique()->values())->where('is_active', true)
            ->get(['id', 'user_id', 'token'])->groupBy('user_id');

        $messages = [];
        $noToken = [];
        foreach ($claims as $logId => $i) {
            $own = $tokens->get($i['user_id'], collect());
            if ($own->isEmpty()) {
                $noToken[] = $logId;
                continue;
            }
            foreach ($own as $t) {
                $messages[] = [
                    'log_id' => $logId, 'token_id' => $t->id,
                    'payload' => $this->payload($t->token, $i, $logId),
                ];
            }
        }
        if ($noToken) {
            PushNotificationLog::whereIn('id', $noToken)->update(['status' => 'no_token', 'token_count' => 0]);
            $result['no_token'] = count($noToken);
        }

        // 3. Kirim per 100 pesan; satu log dianggap terkirim kalau minimal satu device menerima
        $ok = [];
        $errors = [];
        foreach (array_chunk($messages, self::CHUNK) as $chunk) {
            try {
                $request = Http::timeout(15)->acceptJson();
                if ($token = config('services.expo.access_token')) $request = $request->withToken($token);
                $response = $request->post(self::EXPO_URL, array_column($chunk, 'payload'));

                if (!$response->successful()) {
                    foreach ($chunk as $m) $errors[$m['log_id']] = 'HTTP ' . $response->status();
                    Log::warning('Expo push gagal', ['status' => $response->status(), 'body' => Str::limit($response->body(), 500)]);
                    continue;
                }

                $tickets = $response->json('data') ?? [];
                foreach ($chunk as $n => $m) {
                    $ticket = $tickets[$n] ?? null;
                    if (($ticket['status'] ?? null) === 'ok') {
                        $ok[$m['log_id']] = true;
                        continue;
                    }
                    $errors[$m['log_id']] = $ticket['message'] ?? 'Tidak ada tiket dari Expo';
                    if (($ticket['details']['error'] ?? null) === 'DeviceNotRegistered') {
                        PushToken::whereKey($m['token_id'])->update(['is_active' => false]);
                    }
                }
            } catch (\Throwable $e) {
                foreach ($chunk as $m) $errors[$m['log_id']] = $e->getMessage();
                Log::error('Expo push error: ' . $e->getMessage());
            }
        }

        $sentIds = [];
        foreach (collect($messages)->countBy('log_id') as $logId => $count) {
            if (isset($ok[$logId])) {
                $sentIds[$count][] = $logId;
                $result['sent']++;
                continue;
            }
            PushNotificationLog::whereKey($logId)->update([
                'status' => 'failed', 'token_count' => $count,
                'error' => Str::limit((string) ($errors[$logId] ?? ''), 500, ''),
            ]);
            $result['failed']++;
        }
        foreach ($sentIds as $count => $ids) {
            foreach (array_chunk($ids, 1000) as $part) {
                PushNotificationLog::whereIn('id', $part)->update(['status' => 'sent', 'token_count' => $count, 'sent_at' => now()]);
            }
        }

        return $result;
    }

    /** Kategori layar di aplikasi untuk satu jenis notifikasi. */
    public static function category(string $type): string
    {
        return match (true) {
            str_starts_with($type, 'attendance_') => 'attendance',
            str_starts_with($type, 'overtime_')   => 'overtime',
            str_starts_with($type, 'roster_')     => 'roster', // mis. roster_shift_changed
            str_starts_with($type, 'holiday_')    => 'holiday', // libur nasional → layar Hari Libur
            default                               => $type, // roster, announcement, ...
        };
    }

    private function payload(string $token, array $i, string $logId): array
    {
        $category = self::category($i['type']);
        $payload = [
            'to' => $token, 'sound' => 'default', 'priority' => 'high',
            'title' => $i['title'], 'body' => $i['body'],
            'data' => array_merge($i['data'], [
                'type' => $category, 'kind' => $i['type'], 'ref' => $i['ref'], 'notification_id' => $logId,
            ]),
        ];
        // Selalu pakai channel buatan aplikasi (bergetar, prioritas MAX). Tanpa channelId Android
        // memakai channel cadangan Expo dengan getar bawaan HP. "default" dibuat semua build aplikasi
        // sebelum token push didaftarkan, jadi aman untuk HP mana pun yang punya token.
        $payload['channelId'] = config('services.expo.channels')
            ? ($category === 'announcement' ? 'announcements' : 'attendance')
            : 'default';
        return $payload;
    }

    /** User yang boleh memakai aplikasi mobile: karyawan Active + permission mobile.attendance. */
    private function eligibleUsers(?Collection $employeeIds): Collection
    {
        if ($employeeIds !== null && $employeeIds->isEmpty()) return collect();

        $activeEmployees = Employee::where('status', 'Active')
            ->when($employeeIds !== null, fn($q) => $q->whereIn('id', $employeeIds->unique()->values()))
            ->select('id');

        return User::permission('mobile.attendance')
            ->whereIn('employee_id', $activeEmployees)
            ->get(['id', 'employee_id'])
            ->unique('employee_id')->values();
    }

    private function oneLine(string $text): string
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $text)) ?? '');
    }
}
