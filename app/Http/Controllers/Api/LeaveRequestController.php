<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\LeaverequestController as WebLeave;
use App\Models\AnnualLeaveSetting;
use App\Models\Employee;
use App\Models\Leavebalance;
use App\Models\Leaverequest;
use App\Models\PublicHoliday;
use App\Models\ToilLeaveRequests;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Cuti dari aplikasi mobile: pengajuan (permission leave.request) dan approval (permission leave.approve).
 * Aturan bisnis tidak ditulis ulang: simpan, setujui, dan tolak lewat LeaverequestController web,
 * jadi syarat (status, gender, menikah, durasi, saldo, bentrok tanggal, TOIL) dan pengisian roster sama persis.
 * Endpoint di sini hanya menambah data yang dibutuhkan layar (pilihan saldo, perkiraan hari, daftar, detail).
 */
class LeaveRequestController extends Controller
{
    private const STATUS = ['Pending' => 'Menunggu', 'Approved' => 'Disetujui', 'Rejected' => 'Ditolak'];

    private function denied(string $what): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => "Akun Anda tidak punya akses {$what}.",
            'code'    => 'NO_LEAVE_ACCESS',
        ], 403);
    }

    private function web(): WebLeave
    {
        return app(WebLeave::class);
    }

    /** Ubah balasan web {title, text, icon} menjadi format mobile {success, message}. */
    private function relay(JsonResponse $res): JsonResponse
    {
        $body = $res->getData(true);
        $ok = $res->getStatusCode() < 300 && ($body['icon'] ?? 'success') === 'success';

        return response()->json([
            'success' => $ok,
            'title'   => $body['title'] ?? null,
            'message' => $body['text'] ?? ($ok ? 'Berhasil.' : 'Gagal diproses.'),
        ], $res->getStatusCode());
    }

    private static function num($v): float
    {
        return round((float) $v, 2);
    }

    // ── Pengajuan (leave.request) ─────────────────────────────────

    /** Bahan layar Cuti saya & form pengajuan: saldo tahun ini, aturan tiap jenis, atasan, dan pengajuan yang masih menunggu. */
    public function options(Request $request)
    {
        $user = $request->user();
        if (!$user->can('leave.request')) return $this->denied('pengajuan cuti');
        $emp = $user->employee;
        if (!$emp) {
            return response()->json(['success' => false, 'message' => 'Data karyawan tidak ditemukan.'], 404);
        }

        $year = (int) now()->year;
        $balances = Leavebalance::with('leaves')
            ->where('employee_id', $emp->id)->where('year', $year)->get();

        $ids = $balances->pluck('id');
        $used = Leaverequest::whereIn('leave_balance_id', $ids)->whereIn('status', ['Pending', 'Approved'])
            ->selectRaw('leave_balance_id, status, SUM(total_days) AS days')->groupBy('leave_balance_id', 'status')->get();

        $blocked = in_array(strtoupper((string) $emp->status_employee), ['DW', 'ON JOB TRAINING'], true);
        $items = $balances->map(function (Leavebalance $b) use ($used, $emp, $blocked) {
            $t = $b->leaves;
            $pending  = (float) ($used->where('leave_balance_id', $b->id)->firstWhere('status', 'Pending')->days ?? 0);
            $approved = (float) ($used->where('leave_balance_id', $b->id)->firstWhere('status', 'Approved')->days ?? 0);
            $special = (bool) ($t->is_special ?? false);

            // Alasan jenis cuti ini tidak bisa diajukan dari aplikasi (server web tetap memeriksa ulang)
            $reason = match (true) {
                !$t || !$t->is_active => 'Jenis cuti ini sudah tidak aktif.',
                (float) $b->balance_days <= 0 => 'Saldo habis.',
                $blocked && !($special && in_array(strtoupper((string) $emp->status_employee), array_map(fn($s) => strtoupper(trim($s)), explode(',', (string) $t->allowed_status)), true))
                    => 'Status ' . $emp->status_employee . ' tidak punya hak cuti ini.',
                $special && $t->require_attachment => 'Wajib melampirkan bukti: untuk sekarang ajukan lewat web HRX.',
                default => null,
            };

            return [
                'id'           => $b->id,
                'type'         => $t->name ?? 'Cuti',
                'is_annual'    => $b->leave_type_id === AnnualLeaveSetting::LEAVE_TYPE_ID,
                'is_special'   => $special,
                'remaining'    => self::num($b->balance_days),
                'pending'      => self::num($pending),
                'approved'     => self::num($approved),
                'entitled'     => self::num((float) $b->balance_days + $pending + $approved),
                'fixed_days'   => $special && $t->fixed_days ? (int) $t->fixed_days : null,
                'max_days'     => $special && !$t->fixed_days && $t->max_days ? (int) $t->max_days : null,
                'needs_attachment' => $special && (bool) $t->require_attachment,
                'can_request'  => $reason === null,
                'blocked_reason' => $reason,
            ];
        })->sortByDesc('is_annual')->values();

        $pending = Leaverequest::whereHas('leavebalance', fn($q) => $q->where('employee_id', $emp->id))
            ->where('status', 'Pending')->with('leavebalance.leaves:id,name')->first();

        // Sama dengan halaman Dashboard: annual belum ada karena masa kerja belum cukup
        $setting = AnnualLeaveSetting::current();
        $hasAnnual = $balances->contains(fn($b) => $b->leave_type_id === AnnualLeaveSetting::LEAVE_TYPE_ID);
        $rawJoin = $emp->getRawOriginal('join_date');
        $annualFrom = !$hasAnnual && $rawJoin ? Carbon::parse($rawJoin)->addMonthsNoOverflow((int) $setting->min_tenure_months) : null;

        return response()->json([
            'success' => true,
            'data'    => [
                'year'      => $year,
                'balances'  => $items,
                'approvers' => $emp->atasanList()->pluck('employee_name')->values(),
                'pending'   => $pending ? $this->present($pending) : null,
                'annual_note' => $hasAnnual ? null : ($annualFrom && $annualFrom->isFuture()
                    ? 'Annual Leave belum ada: masa kerja Anda belum ' . $setting->min_tenure_months . ' bulan. Saldo dibuat otomatis pada ' . $annualFrom->locale('id')->translatedFormat('j F Y') . '.'
                    : 'Annual Leave ' . $year . ' belum ada. Hubungi HR kalau seharusnya sudah ada.'),
                'rules'     => [
                    'reason_min' => 5,
                    'reason_max' => 500,
                    'one_pending' => true,
                ],
            ],
        ]);
    }

    /** Perkiraan jumlah hari yang memotong saldo: tanggal merah tidak dihitung, kecuali cuti berdurasi tetap. */
    public function estimate(Request $request)
    {
        $user = $request->user();
        if (!$user->can('leave.request')) return $this->denied('pengajuan cuti');
        $data = $request->validate([
            'leave_balance_id' => 'required|string',
            'start_date'       => 'required|date_format:Y-m-d',
            'end_date'         => 'required|date_format:Y-m-d|after_or_equal:start_date',
        ]);
        $balance = Leavebalance::with('leaves')->where('id', $data['leave_balance_id'])
            ->where('employee_id', $user->employee_id)->first();
        if (!$balance) {
            return response()->json(['success' => false, 'message' => 'Saldo cuti tidak ditemukan.'], 404);
        }
        $start = Carbon::parse($data['start_date']);
        $end = Carbon::parse($data['end_date']);
        if ($start->diffInDays($end) > 366) {
            return response()->json(['success' => false, 'message' => 'Rentang tanggal terlalu panjang.'], 422);
        }
        $fixed = ($balance->leaves->is_special ?? false) ? (int) ($balance->leaves->fixed_days ?? 0) : 0;
        if ($fixed) $end = $start->copy()->addDays($fixed - 1);

        $holidays = $fixed ? [] : PublicHoliday::datesForEmployee(Employee::find($user->employee_id), $start->toDateString(), $end->toDateString());
        $days = $start->diffInDays($end) + 1 - count($holidays);

        return response()->json([
            'success' => true,
            'data'    => [
                'start_date' => $start->toDateString(),
                'end_date'   => $end->toDateString(),
                'calendar_days' => $start->diffInDays($end) + 1,
                'days'       => $days,
                'holidays'   => collect($holidays)->map(fn($name, $date) => ['date' => $date, 'name' => $name])->values(),
                'remaining_after' => self::num((float) $balance->balance_days - $days),
            ],
        ]);
    }

    /** Pengajuan cuti saya di satu tahun (default tahun berjalan). */
    public function index(Request $request)
    {
        $user = $request->user();
        if (!$user->can('leave.request')) return $this->denied('pengajuan cuti');
        $year = (int) $request->input('year', now()->year);
        if ($year < 2000 || $year > 2100) $year = (int) now()->year;

        $items = Leaverequest::with(['leavebalance.leaves:id,name', 'approver:id,employee_name'])
            ->whereHas('leavebalance', fn($q) => $q->where('employee_id', $user->employee_id)->where('year', $year))
            ->orderByDesc('start_date')->limit(200)->get()
            ->map(fn($r) => $this->present($r))->values();

        return response()->json(['success' => true, 'data' => ['year' => $year, 'items' => $items]]);
    }

    /** Ajukan cuti; validasi & aturan sama persis dengan web (LeaverequestController@store). */
    public function store(Request $request)
    {
        if (!$request->user()->can('leave.request')) return $this->denied('pengajuan cuti');
        $res = $this->web()->store($request);

        return $res instanceof JsonResponse ? $this->relay($res) : $res;
    }

    // ── Approval (leave.approve) ──────────────────────────────────

    /** ID karyawan yang atasannya saya (sama dengan Leaverequest::approvers / canBeApprovedBy). */
    private function teamIds(Request $request)
    {
        return $request->user()->employee?->bawahanList()->pluck('employees_tables.id') ?? collect();
    }

    /** Pengajuan tim: status pending (default) atau history (sudah diproses, 90 hari terakhir). */
    public function approvals(Request $request)
    {
        $user = $request->user();
        if (!$user->can('leave.approve')) return $this->denied('approval cuti');
        $team = $this->teamIds($request);
        $status = $request->input('status', 'pending') === 'history' ? 'history' : 'pending';

        $base = Leaverequest::whereHas('leavebalance', fn($q) => $q->whereIn('employee_id', $team));
        $items = (clone $base)
            ->with(['leavebalance.leaves:id,name', 'leavebalance.employees:id,employee_name,employee_pengenal', 'approver:id,employee_name'])
            ->when($status === 'pending', fn($q) => $q->where('status', 'Pending')->orderBy('start_date'))
            ->when($status === 'history', fn($q) => $q->where('status', '!=', 'Pending')->where('updated_at', '>=', now()->subDays(90))->orderByDesc('updated_at'))
            ->limit(200)->get()
            ->map(fn($r) => $this->present($r, true))->values();

        return response()->json([
            'success' => true,
            'data'    => [
                'status'        => $status,
                'pending_count' => (clone $base)->where('status', 'Pending')->count(),
                'team_size'     => $team->count(),
                'items'         => $items,
            ],
        ]);
    }

    /** Detail untuk memutuskan: saldo sebelum/sesudah, rekan tim yang cuti di tanggal sama, bentrok TOIL, lampiran. */
    public function approval(Request $request, string $id)
    {
        $user = $request->user();
        if (!$user->can('leave.approve')) return $this->denied('approval cuti');
        $r = Leaverequest::with(['leavebalance.leaves', 'approver:id,employee_name'])->find($id);
        $empId = $r?->leavebalance?->employee_id;
        if (!$r || !$this->teamIds($request)->contains($empId)) {
            return response()->json(['success' => false, 'message' => 'Pengajuan tidak ditemukan atau bukan dari tim Anda.'], 404);
        }
        $emp = Employee::with(['primaryStore:stores_tables.id,name', 'primaryDepartment:departments_tables.id,department_name'])->find($empId);

        // Rekan satu atasan yang cuti (disetujui / menunggu) di tanggal yang beririsan
        $overlap = Leaverequest::with('leavebalance.employees:id,employee_name')
            ->where('id', '!=', $r->id)->whereIn('status', ['Pending', 'Approved'])
            ->whereHas('leavebalance', fn($q) => $q->whereIn('employee_id', $this->teamIds($request)))
            ->whereDate('start_date', '<=', $r->end_date)->whereDate('end_date', '>=', $r->start_date)
            ->get()
            ->map(fn($o) => [
                'employee_name' => $o->leavebalance?->employees?->employee_name ?? '-',
                'start_date' => Carbon::parse($o->start_date)->toDateString(),
                'end_date' => Carbon::parse($o->end_date)->toDateString(),
                'status' => $o->status,
            ])->values();

        $toil = ToilLeaveRequests::where('employee_id', $empId)->where('status', 'Approved')
            ->whereBetween('leave_date', [$r->start_date, $r->end_date])->exists();

        $attachment = null;
        if ($r->attachment) {
            try {
                $attachment = Storage::disk('s3')->temporaryUrl($r->attachment, now()->addMinutes(10));
            } catch (\Throwable) {
                $attachment = null;
            }
        }

        $item = $this->present($r, true);
        $balance = (float) $r->leavebalance->balance_days;

        return response()->json([
            'success' => true,
            'data'    => [
                'item'   => $item + [
                    'store'      => $emp?->primaryStore->first()?->name,
                    'department' => $emp?->primaryDepartment->first()?->department_name,
                    'status_employee' => $emp?->status_employee,
                ],
                // Saldo sudah dipotong saat diajukan: menolak mengembalikan total_days
                'balance' => [
                    'remaining_now'   => self::num($balance),
                    'if_rejected'     => self::num($balance + ($r->status === 'Pending' ? (float) $r->total_days : 0)),
                ],
                'overlap'         => $overlap,
                'toil_clash'      => $toil,
                'attachment_url'  => $attachment,
                'can_decide'      => $r->status === 'Pending',
            ],
        ]);
    }

    public function approve(Request $request, string $id)
    {
        return $this->decide($request, $id, 'approve');
    }

    public function reject(Request $request, string $id)
    {
        return $this->decide($request, $id, 'reject');
    }

    /** Setujui / tolak lewat web (canBeApprovedBy, status Pending, alasan wajib, bentrok TOIL, isi roster, kembalikan saldo). */
    private function decide(Request $request, string $id, string $action)
    {
        if (!$request->user()->can('leave.approve')) return $this->denied('approval cuti');
        $request->validate(['approver_reason' => 'required|string|min:3|max:500'], [
            'approver_reason.required' => $action === 'approve' ? 'Alasan persetujuan wajib diisi.' : 'Alasan penolakan wajib diisi.',
            'approver_reason.min'      => 'Alasan minimal 3 karakter.',
        ]);
        if (!Leaverequest::whereKey($id)->exists()) {
            return response()->json(['success' => false, 'message' => 'Pengajuan tidak ditemukan.'], 404);
        }
        $res = $action === 'approve' ? $this->web()->approve($request, $id) : $this->web()->reject($request, $id);

        return $res instanceof JsonResponse ? $this->relay($res) : $res;
    }

    // ── Bentuk data ───────────────────────────────────────────────

    private function present(Leaverequest $r, bool $withEmployee = false): array
    {
        $b = $r->leavebalance;
        $start = Carbon::parse($r->start_date);
        $end = Carbon::parse($r->end_date);

        return array_filter([
            'id'              => $r->id,
            'type'            => $b?->leaves?->name ?? 'Cuti',
            'start_date'      => $start->toDateString(),
            'end_date'        => $end->toDateString(),
            'calendar_days'   => $start->diffInDays($end) + 1,
            'total_days'      => self::num($r->total_days),
            'status'          => $r->status,
            'status_label'    => self::STATUS[$r->status] ?? $r->status,
            'reason'          => $r->employee_reason,
            'approver_name'   => $r->approver?->employee_name,
            'approver_reason' => $r->approver_reason,
            'has_attachment'  => (bool) $r->attachment,
            'created_at'      => $r->created_at?->toIso8601String(),
            'decided_at'      => $r->status !== 'Pending' ? $r->updated_at?->toIso8601String() : null,
            'employee_name'   => $withEmployee ? ($b?->employees?->employee_name ?? Employee::whereKey($b?->employee_id)->value('employee_name')) : null,
            'employee_pengenal' => $withEmployee ? ($b?->employees?->employee_pengenal ?? null) : null,
            'balance_remaining' => $withEmployee ? self::num($b?->balance_days) : null,
        ], fn($v) => $v !== null);
    }
}
