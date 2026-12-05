<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\OvertimesubmissionsController;
use App\Models\Overtimesubmissions;
use App\Models\ToilSetting;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Assignment lembur dari aplikasi mobile (permission `assignment`), versi mobile dari
 * halaman web TOIL → Assignment. Aturan bisnis (periode payroll, batas jam, bawahan yang boleh
 * diberi lembur, DW wajib Cash, bentrok tanggal, payroll sudah di-generate, push notifikasi)
 * tidak ditulis ulang: semuanya lewat OvertimesubmissionsController supaya web & mobile sama.
 */
class OvertimeAssignmentController extends Controller
{
    private function web(): OvertimesubmissionsController
    {
        return app(OvertimesubmissionsController::class);
    }

    private function denied()
    {
        return response()->json([
            'success' => false,
            'message' => 'Akun Anda tidak punya akses assignment lembur.',
            'code'    => 'NO_ASSIGNMENT_ACCESS',
        ], 403);
    }

    /** Bahan form: periode berjalan, batas jam, dan karyawan yang boleh diberi lembur. */
    public function options(Request $request)
    {
        $user = $request->user();
        if (!$user->can('assignment')) return $this->denied();
        $manager = $user->employee;
        if (!$manager) {
            return response()->json(['success' => false, 'message' => 'Data karyawan tidak ditemukan.'], 404);
        }

        $canSelf = $user->can('assignmentSelf');
        [$minDate, $maxDate] = $this->web()->currentPeriodRange();
        $ts = ToilSetting::current();

        $employees = $this->web()->assignableEmployeesQuery($manager, $canSelf)
            ->select('id', 'employee_name', 'employee_pengenal', 'status_employee')
            ->with(['store' => fn($q) => $q->select('stores_tables.id', 'stores_tables.name')->wherePivot('is_primary', true)])
            ->when(!$canSelf, fn($q) => $q->where('id', '!=', $manager->id))
            ->orderBy('employee_name')
            ->get()
            ->map(fn($e) => [
                'id'              => $e->id,
                'employee_name'   => $e->employee_name,
                'employee_pengenal' => $e->employee_pengenal,
                'status_employee' => $e->status_employee,
                'store'           => $e->store->first()?->name,
                'is_self'         => $e->id === $manager->id,
                // DW tidak boleh libur TOIL, lemburnya harus Cash
                'can_toil'        => $e->status_employee !== 'DW',
            ])
            ->values();

        return response()->json([
            'success' => true,
            'data'    => [
                'period'    => ['start' => $minDate->toDateString(), 'end' => $maxDate->toDateString()],
                'hours'     => ['min' => (float) $ts->min_overtime_hours, 'max' => (float) $ts->max_overtime_hours],
                'can_self'  => $canSelf,
                'employees' => $employees,
            ],
        ]);
    }

    /** Assignment yang saya buat atau milik bawahan saya, di rentang tanggal (default: periode berjalan). */
    public function index(Request $request)
    {
        $user = $request->user();
        if (!$user->can('assignment')) return $this->denied();
        $manager = $user->employee;
        if (!$manager) {
            return response()->json(['success' => true, 'data' => ['period' => null, 'items' => []]]);
        }

        $request->validate([
            'start_date' => 'nullable|date',
            'end_date'   => 'nullable|date|after_or_equal:start_date',
            'status'     => 'nullable|in:active,cancelled,all',
        ]);

        [$minDate, $maxDate] = $this->web()->currentPeriodRange();
        $start = $request->filled('start_date') ? Carbon::parse($request->start_date) : $minDate;
        $end   = $request->filled('end_date') ? Carbon::parse($request->end_date) : $maxDate;
        if ($start->diffInDays($end) > 92) {
            return response()->json(['success' => false, 'message' => 'Rentang tanggal maksimal 3 bulan.'], 422);
        }

        $bawahanIds = $manager->bawahanList()->pluck('employees_tables.id');
        $status = $request->input('status', 'all');

        $items = Overtimesubmissions::with(['employees:id,employee_name,employee_pengenal,status_employee', 'approver:id,employee_name', 'balance'])
            ->where(fn($q) => $q->where('approver_id', $manager->id)->orWhereIn('employee_id', $bawahanIds))
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->when($status === 'active', fn($q) => $q->whereIn('status', ['Approved', 'Approved HR']))
            ->when($status === 'cancelled', fn($q) => $q->where('status', 'Rejected'))
            ->orderByDesc('date')
            ->orderBy('start_time')
            ->limit(300)
            ->get()
            ->map(fn($row) => $this->present($row, $manager, $minDate, $maxDate))
            ->values();

        return response()->json([
            'success' => true,
            'data'    => [
                'period' => ['start' => $start->toDateString(), 'end' => $end->toDateString()],
                'items'  => $items,
            ],
        ]);
    }

    /**
     * Bentuk satu assignment untuk aplikasi. can_edit / can_cancel mengikuti aturan web
     * (OvertimesubmissionsController@update / @destroy), supaya tombol hanya tampil kalau bisa dipakai;
     * server tetap memeriksa ulang saat disimpan.
     */
    private function present(Overtimesubmissions $row, $manager, Carbon $minDate, Carbon $maxDate): array
    {
        $date   = Carbon::parse($row->date);
        $used   = $row->balance ? (float) $row->balance->used_hours : 0;
        $active = $row->status === 'Approved';
        $inPeriod = $date->betweenIncluded($minDate->copy()->startOfDay(), $maxDate->copy()->endOfDay());

        $locked = match (true) {
            $row->status === 'Approved HR' => 'Sudah diproses ke payroll, tidak bisa diubah atau dibatalkan.',
            $row->status !== 'Approved'    => 'Assignment ini sudah dibatalkan.',
            !$inPeriod                     => 'Lembur dari periode yang sudah lewat tidak bisa diubah.',
            default                        => null,
        };

        return [
            'id'                => $row->id,
            'employee_name'     => $row->employees->employee_name ?? '-',
            'employee_pengenal' => $row->employees->employee_pengenal ?? null,
            'employee_status'   => $row->employees->status_employee ?? null,
            'date'              => $date->toDateString(),
            'start_time'        => $row->start_time ? Carbon::parse($row->start_time)->format('H:i') : null,
            'end_time'          => $row->end_time ? Carbon::parse($row->end_time)->format('H:i') : null,
            'total_hours'       => (float) $row->total_hours,
            'compensation_type' => $row->compensation_type,
            // Approved = aktif, Approved HR = sudah diproses payroll, Rejected = dibatalkan
            'status'            => $row->status,
            'reason'            => $row->reason,
            'approver_name'     => $row->approver->employee_name ?? null,
            'created_by_me'     => $row->approver_id === $manager->id,
            'used_hours'        => $used,
            'can_edit'          => $active && $inPeriod,
            // Tanggal menentukan masa berlaku saldo, jadi dikunci kalau saldo sudah terpakai
            'can_change_date'   => $active && $inPeriod && $used <= 0,
            'can_cancel'        => $active && $used <= 0,
            'locked_reason'     => $locked ?? ($used > 0 ? "Saldo sudah dipakai {$used} jam: tidak bisa dibatalkan, tanggal tidak bisa diubah, dan jam tidak boleh kurang dari {$used}." : null),
        ];
    }

    /** Assignment yang boleh saya kelola: saya pembuatnya, atau karyawannya bawahan saya (sama dengan canManage di web). */
    private function findManageable(Request $request, string $id)
    {
        $manager = $request->user()->employee;
        if (!$manager) return null;
        $bawahanIds = $manager->bawahanList()->pluck('employees_tables.id');

        return Overtimesubmissions::with(['employees:id,employee_name,employee_pengenal,status_employee', 'approver:id,employee_name', 'balance'])
            ->where('id', $id)
            ->where(fn($q) => $q->where('approver_id', $manager->id)->orWhereIn('employee_id', $bawahanIds))
            ->first();
    }

    public function show(Request $request, string $id)
    {
        if (!$request->user()->can('assignment')) return $this->denied();
        $row = $this->findManageable($request, $id);
        if (!$row) {
            return response()->json(['success' => false, 'message' => 'Assignment tidak ditemukan atau bukan milik tim Anda.'], 404);
        }
        [$minDate, $maxDate] = $this->web()->currentPeriodRange();
        $ts = ToilSetting::current();

        return response()->json([
            'success' => true,
            'data'    => [
                'item'   => $this->present($row, $request->user()->employee, $minDate, $maxDate),
                'period' => ['start' => $minDate->toDateString(), 'end' => $maxDate->toDateString()],
                'hours'  => ['min' => (float) $ts->min_overtime_hours, 'max' => (float) $ts->max_overtime_hours],
            ],
        ]);
    }

    /** Ubah tanggal, jam, atau alasan; aturan sama dengan web (OvertimesubmissionsController@update). */
    public function update(Request $request, string $id)
    {
        if (!$request->user()->can('assignment')) return $this->denied();
        if (!$this->findManageable($request, $id)) {
            return response()->json(['success' => false, 'message' => 'Assignment tidak ditemukan atau bukan milik tim Anda.'], 404);
        }

        // Hanya kolom yang boleh diubah dari aplikasi; total jam dihitung ulang server dari jamnya
        $request->replace(array_filter(
            $request->only(['date', 'start_time', 'end_time', 'reason']),
            fn($v) => $v !== null && $v !== ''
        ));
        if ($error = $this->hoursRangeError($request)) return $error;

        return $this->web()->update($request, $id);
    }

    /** Batalkan; ditolak kalau sudah diproses payroll atau saldonya sudah dipakai (OvertimesubmissionsController@destroy). */
    public function cancel(Request $request, string $id)
    {
        if (!$request->user()->can('assignment')) return $this->denied();
        if (!$this->findManageable($request, $id)) {
            return response()->json(['success' => false, 'message' => 'Assignment tidak ditemukan atau bukan milik tim Anda.'], 404);
        }

        return $this->web()->destroy($id);
    }

    /** Pesan batas jam per hari dalam Bahasa Indonesia, sebelum diteruskan ke validasi web. */
    private function hoursRangeError(Request $request)
    {
        $time = '/^([01]\d|2[0-3]):[0-5]\d$/';
        if (!preg_match($time, (string) $request->start_time) || !preg_match($time, (string) $request->end_time)) {
            return null;
        }
        $hours = $this->web()->calculateHours($request->start_time, $request->end_time);
        $ts  = ToilSetting::current();
        $min = ToilSetting::num($ts->min_overtime_hours);
        $max = ToilSetting::num($ts->max_overtime_hours);
        if ($hours < $ts->min_overtime_hours || $hours > $ts->max_overtime_hours) {
            return response()->json([
                'success' => false,
                'message' => "Lembur harus {$min} sampai {$max} jam per hari (sekarang {$hours} jam).",
                'errors'  => ['end_time' => ["Lembur harus {$min} sampai {$max} jam per hari."]],
            ], 422);
        }
        $request->merge(['total_hours' => $hours]);
        return null;
    }

    /** Buat assignment; validasi & aturan sama persis dengan web (OvertimesubmissionsController@store). */
    public function store(Request $request)
    {
        if (!$request->user()->can('assignment')) return $this->denied();

        // Total jam selalu dihitung ulang server dari jam mulai/selesai; aplikasi tidak perlu mengirimnya
        if ($error = $this->hoursRangeError($request)) return $error;
        if (!$request->filled('end_date') && $request->filled('date')) {
            $request->merge(['end_date' => $request->date]);
        }

        return $this->web()->store($request);
    }
}
