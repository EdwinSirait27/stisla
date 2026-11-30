<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\VerifiesMobileAttendance;
use App\Http\Controllers\Controller;
use App\Models\AttendanceLocationEvent;
use App\Models\AttendanceLog;
use App\Models\AttendancePoint;
use App\Models\Employee;
use App\Models\Stores;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

/**
 * Pelacakan lokasi selama jam kerja (antara check-in dan check-out) untuk karyawan:
 * - store_bound       : radius store tempat check-in;
 * - location_flexible : radius titik absen (Attendance Mobile Setting) tempat check-in.
 *
 * Aplikasi mengirim posisi dari pelacakan latar belakang. Setiap kali posisi keluar dari radius lokasi
 * check-in, satu AttendanceLocationEvent dibuka dan respons berisi new_exit = true. Aplikasi lalu
 * menampilkan notifikasi lokal "Anda meninggalkan lokasi kerja"; diketuk → form alasan (event_id).
 * Notifikasi sengaja dibuat di HP, bukan push dari server: HP yang mengirim posisi itulah yang perlu
 * diberi tahu, langsung tanpa menunggu queue / Expo, dan tidak muncul dua kali.
 * Event ditutup saat posisi kembali ke radius atau saat check-out; kalau alasan belum diisi, tersimpan
 * "Tanpa keterangan" (reason_source = auto).
 *
 * Respons memakai kunci "store" untuk lokasi yang dipakai (store atau titik absen); "kind" membedakannya.
 *
 * Mencegah salah deteksi di tepi radius: keluar dihitung kalau jarak > radius + toleransi akurasi GPS
 * (min 25 m, maks 100 m); kembali dihitung kalau jarak <= radius. Posisi dengan akurasi > 150 m diabaikan.
 */
class AttendanceTrackingController extends Controller
{
    use VerifiesMobileAttendance;

    private const MAX_ACCURACY = 150;
    private const MIN_BUFFER = 25;
    private const MAX_BUFFER = 100;
    /** Check-in yang belum check-out dianggap masih berjalan paling lama sekian jam. */
    private const OPEN_SESSION_HOURS = 20;

    /** Check-in yang sedang berjalan (belum ada check-out untuk tanggal & sesi yang sama). */
    private function openCheckin(Employee $employee): ?AttendanceLog
    {
        return AttendanceLog::where('employee_id', $employee->id)
            ->where('type', 'checkin')
            ->where('logged_at', '>=', now()->subHours(self::OPEN_SESSION_HOURS))
            ->whereNotExists(fn($q) => $q->selectRaw(1)->from('attendance_logs as co')
                ->whereColumn('co.employee_id', 'attendance_logs.employee_id')
                ->whereColumn('co.work_date', 'attendance_logs.work_date')
                ->whereColumn('co.session', 'attendance_logs.session')
                ->where('co.type', 'checkout'))
            ->latest('logged_at')
            ->first();
    }

    /** attendance_type yang dilacak radiusnya selama jam kerja. */
    public const TRACKED_TYPES = [Employee::ATTENDANCE_STORE_BOUND, Employee::ATTENDANCE_LOCATION_FLEXIBLE];

    /**
     * [checkin, lokasi, alasan tidak dilacak]. Lokasi = store (store_bound) atau titik absen
     * (location_flexible) tempat check-in: ['kind','id','name','latitude','longitude','radius'].
     */
    private function context(Employee $employee): array
    {
        $type = $employee->attendance_type ?: Employee::ATTENDANCE_STORE_BOUND;
        if (!in_array($type, self::TRACKED_TYPES, true)) {
            return [null, null, 'NOT_STORE_BOUND']; // kode lama dipertahankan untuk aplikasi versi lama
        }
        $checkin = $this->openCheckin($employee);
        if (!$checkin) {
            return [null, null, 'NOT_CHECKED_IN'];
        }

        $site = null;
        if ($type === Employee::ATTENDANCE_LOCATION_FLEXIBLE) {
            $point = $checkin->attendance_point_id ? AttendancePoint::find($checkin->attendance_point_id) : null;
            if ($point && $point->latitude !== null && $point->longitude !== null && $point->radius) {
                $site = ['kind' => 'attendance_point', 'id' => $point->id, 'name' => $point->name,
                    'latitude' => (float) $point->latitude, 'longitude' => (float) $point->longitude, 'radius' => (int) $point->radius];
            }
        } else {
            $store = $checkin->store_id ? Stores::find($checkin->store_id) : null;
            if ($store && $store->latitude !== null && $store->longitude !== null && $store->geofence_radius) {
                $site = ['kind' => 'store', 'id' => $store->id, 'name' => $store->name,
                    'latitude' => (float) $store->latitude, 'longitude' => (float) $store->longitude, 'radius' => (int) $store->geofence_radius];
            }
        }

        return $site ? [$checkin, $site, null] : [$checkin, null, 'STORE_LOCATION_MISSING'];
    }

    private function state(Employee $employee, ?bool $newExit = null): array
    {
        [$checkin, $store, $why] = $this->context($employee);

        $events = $checkin
            ? AttendanceLocationEvent::where('attendance_log_id', $checkin->id)->orderBy('left_at')->get()
            : collect();
        $open = $events->firstWhere('ended_at', null);

        return [
            'tracking_required' => $why === null,
            'not_tracked_reason' => $why,
            'work_date'  => $checkin ? Carbon::parse($checkin->work_date)->toDateString() : null,
            'session'    => $checkin ? (int) $checkin->session : null,
            'checkin_at' => $checkin?->logged_at,
            'store'      => $store,
            'is_outside' => (bool) $open,
            'open_event' => $open?->toApi(),
            'events'     => $events->map->toApi()->values(),
            'new_exit'   => (bool) $newExit,
        ];
    }

    /** GET /mobile/attendance/tracking: apakah pelacakan perlu berjalan, titik & radius store, event hari ini. */
    public function show(Request $request)
    {
        $employee = $request->user()->employee;
        if (!$employee) {
            return response()->json(['success' => false, 'message' => 'Data karyawan tidak ditemukan'], 404);
        }

        return response()->json(['success' => true, 'data' => $this->state($employee)]);
    }

    /**
     * POST /mobile/attendance/tracking/location
     * Body: locations[] {latitude, longitude, accuracy?, timestamp (ms)?, is_mock?}, device_id.
     * Aplikasi bisa mengirim beberapa posisi sekaligus (pelacakan latar belakang mengirim per batch).
     */
    public function location(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'locations'               => 'required|array|min:1|max:50',
            'locations.*.latitude'    => 'required|numeric|between:-90,90',
            'locations.*.longitude'   => 'required|numeric|between:-180,180',
            'locations.*.accuracy'    => 'nullable|numeric|min:0',
            'locations.*.timestamp'   => 'nullable|numeric|min:0',
            'locations.*.is_mock'     => 'nullable|in:0,1,true,false',
            'device_id'               => 'nullable|string|max:255',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Data lokasi tidak valid', 'errors' => $validator->errors()], 422);
        }

        $employee = $request->user()->employee;
        if (!$employee) {
            return response()->json(['success' => false, 'message' => 'Data karyawan tidak ditemukan'], 404);
        }

        [$checkin, $store] = $this->context($employee);
        if (!$store) {
            return response()->json(['success' => true, 'data' => $this->state($employee, false)]);
        }

        $lock = Cache::lock('attendance-tracking:' . $employee->id, 10);
        if (!$lock->block(5)) {
            return response()->json(['success' => false, 'message' => 'Lokasi sebelumnya masih diproses', 'code' => 'IN_PROGRESS'], 429);
        }

        $newExit = false;
        try {
            $radius = (float) $store['radius'];
            $open = AttendanceLocationEvent::where('attendance_log_id', $checkin->id)->whereNull('ended_at')->first();
            $points = collect($request->input('locations'))
                ->map(function ($p) use ($checkin) {
                    // Waktu dari HP, dibatasi: tidak sebelum check-in dan tidak di masa depan
                    $at = isset($p['timestamp']) ? Carbon::createFromTimestampMs((int) $p['timestamp']) : now();
                    if ($at->gt(now()->addMinute())) $at = now();
                    if ($at->lt($checkin->logged_at)) $at = $checkin->logged_at->copy();
                    return $p + ['at' => $at];
                })
                ->sortBy(fn($p) => $p['at']->getTimestampMs());

            foreach ($points as $p) {
                $accuracy = isset($p['accuracy']) ? (float) $p['accuracy'] : null;
                if ($accuracy !== null && $accuracy > self::MAX_ACCURACY) continue;

                $lat = (float) $p['latitude'];
                $lng = (float) $p['longitude'];
                $distance = (float) $this->calculateDistance($lat, $lng, $store['latitude'], $store['longitude']);
                $mock = filter_var($p['is_mock'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $buffer = min(self::MAX_BUFFER, max(self::MIN_BUFFER, $accuracy ?? self::MIN_BUFFER));

                if (!$open && $distance > $radius + $buffer) {
                    $open = AttendanceLocationEvent::create([
                        'employee_id' => $employee->id, 'attendance_log_id' => $checkin->id,
                        'store_id' => $store['kind'] === 'store' ? $store['id'] : null,
                        'attendance_point_id' => $store['kind'] === 'attendance_point' ? $store['id'] : null,
                        'work_date' => $checkin->work_date, 'session' => $checkin->session,
                        'left_at' => $p['at'], 'left_latitude' => $lat, 'left_longitude' => $lng,
                        'left_distance' => round($distance, 2), 'left_accuracy' => $accuracy, 'max_distance' => round($distance, 2),
                        'is_mock_location' => $mock, 'device_id' => $request->input('device_id'),
                    ]);
                    $newExit = true;
                } elseif ($open && $distance <= $radius) {
                    $open->close('return', $p['at'], $lat, $lng, round($distance, 2));
                    $open = null;
                } elseif ($open) {
                    $changes = [];
                    if ($distance > (float) $open->max_distance) $changes['max_distance'] = round($distance, 2);
                    if ($mock && !$open->is_mock_location) $changes['is_mock_location'] = true;
                    if ($changes) $open->update($changes);
                }
            }
        } finally {
            $lock->release();
        }

        return response()->json(['success' => true, 'data' => $this->state($employee, $newExit)]);
    }

    /** POST /mobile/attendance/tracking/events/{id}/reason: alasan meninggalkan lokasi kerja. */
    public function reason(Request $request, string $id)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|min:3|max:500',
        ], [
            'reason.required' => 'Tulis alasan Anda meninggalkan lokasi kerja.',
            'reason.min'      => 'Alasan terlalu singkat.',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $employee = $request->user()->employee;
        $event = $employee ? AttendanceLocationEvent::where('employee_id', $employee->id)->find($id) : null;
        if (!$event) {
            return response()->json(['success' => false, 'message' => 'Catatan tidak ditemukan'], 404);
        }
        if ($event->reason !== null) {
            return response()->json([
                'success' => false,
                'code'    => 'REASON_CLOSED',
                'message' => $event->reason_source === 'auto'
                    ? 'Alasan tidak bisa diisi lagi: sudah tercatat "Tanpa keterangan" karena Anda sudah kembali ke lokasi kerja atau absen pulang.'
                    : 'Alasan sudah diisi.',
            ], 422);
        }

        $event->update([
            'reason'        => trim(strip_tags($request->input('reason'))),
            'reason_source' => 'employee',
            'reason_at'     => now(),
        ]);

        return response()->json(['success' => true, 'message' => 'Alasan tersimpan', 'data' => $event->fresh()->toApi()]);
    }

    /** Dipanggil saat check-out: tutup event yang masih terbuka untuk check-in ini. */
    public static function closeOnCheckout(AttendanceLog $checkin, $at): void
    {
        AttendanceLocationEvent::where('attendance_log_id', $checkin->id)->whereNull('ended_at')->get()
            ->each(fn($e) => $e->close('checkout', $at));
    }
}
