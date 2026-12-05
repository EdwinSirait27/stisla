<?php

namespace App\Http\Controllers;

use App\Models\AnnualLeaveSetting;
use App\Models\Company;
use App\Models\Departments;
use App\Models\Employee;
use App\Models\Leavebalance;
use App\Models\Leaverequest;
use App\Models\Leavetypes;
use App\Models\Stores;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Yajra\DataTables\DataTables;

/**
 * Daftar saldo & pengajuan cuti (menggantikan SummaryController).
 *
 * Cakupan data per permission (yang paling luas menang):
 *  - leave.list.view          → semua karyawan
 *  - leave.list.view.manager  → diri sendiri + bawahan langsung (employee_atasans)
 *  - leave.list.view.human    → diri sendiri
 *
 * Catatan saldo: balance_days = SISA. Saldo dipotong saat pengajuan dibuat (Pending)
 * dan dikembalikan saat ditolak (LeaverequestController), jadi
 * hak = sisa + pending + disetujui.
 */
class LeaveController extends Controller
{
    private const ACTIVE = ['Active', 'Pending', 'Mutation', 'On Leave'];

    /** 'all' | 'team' | 'self' | null (tidak berhak) */
    private function scope(): ?string
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();

        return match (true) {
            $user?->can('leave.list.view')         => 'all',
            $user?->can('leave.list.view.manager') => 'team',
            $user?->can('leave.list.view.human')   => 'self',
            default                                => null,
        };
    }

    /** ID karyawan yang boleh dilihat. null = semua. */
    private function allowedEmployeeIds(string $scope): ?array
    {
        if ($scope === 'all') {
            return null;
        }

        $me = auth()->user()->employee;
        if (!$me) {
            return [];
        }

        if ($scope === 'self') {
            return [$me->id];
        }

        return $me->bawahanList()->pluck('employees_tables.id')->push($me->id)->unique()->values()->all();
    }

    private function applyScope(Builder $query, string $scope, string $column = 'employees_tables.id'): Builder
    {
        $ids = $this->allowedEmployeeIds($scope);

        return $ids === null ? $query : $query->whereIn($column, $ids ?: ['00000000-0000-0000-0000-000000000000']);
    }

    /** ID karyawan disamarkan di URL (pola sama dengan halaman lain). */
    public static function hashId(string $id): string
    {
        return substr(hash('sha256', $id . env('APP_KEY')), 0, 8);
    }

    /** Boleh membuka halaman Saldo cuti per karyawan (permission ViewLeaveBalanceEmployee). */
    public static function canOpenEmployee(): bool
    {
        return (bool) auth()->user()?->can('ViewLeaveBalanceEmployee');
    }

    private function year(Request $request): int
    {
        $y = (int) $request->input('year', now()->year);

        return $y >= 2000 && $y <= 2100 ? $y : (int) now()->year;
    }

    // ── Halaman ───────────────────────────────────────────────────

    public function index(Request $request)
    {
        $scope = $this->scope();
        abort_if(!$scope, 403, 'Unauthorized');

        $year  = $this->year($request);
        $years = Leavebalance::query()->distinct()->orderByDesc('year')->pluck('year')->push((int) now()->year)->unique()->sortDesc()->values();
        $types = Leavetypes::where('is_active', true)->orderBy('name')->get(['id', 'name']);

        // Ringkasan dalam cakupan
        $balances = Leavebalance::query()->where('year', $year)
            ->whereHas('employees', fn($q) => $this->applyScope($q->whereIn('status', self::ACTIVE), $scope));
        $balanceIds = (clone $balances)->pluck('id');
        $reqs = Leaverequest::whereIn('leave_balance_id', $balanceIds);

        $remaining = (float) (clone $balances)->sum('balance_days');
        $pending   = (float) (clone $reqs)->where('status', 'Pending')->sum('total_days');
        $approved  = (float) (clone $reqs)->where('status', 'Approved')->sum('total_days');

        $employeesInScope = $this->applyScope(Employee::query()->whereIn('status', self::ACTIVE), $scope)->count();
        $withBalance = (clone $balances)->distinct('employee_id')->count('employee_id');

        $stats = [
            'employees'      => $employeesInScope,
            'without'        => max(0, $employeesInScope - $withBalance),
            'entitled'       => $remaining + $pending + $approved,
            'approved'       => $approved,
            'pending'        => $pending,
            'pending_count'  => (clone $reqs)->where('status', 'Pending')->count(),
            'remaining'      => $remaining,
            'upcoming'       => (clone $reqs)->where('status', 'Approved')->whereDate('start_date', '>=', today())->count(),
            'on_leave_today' => (clone $reqs)->where('status', 'Approved')->whereDate('start_date', '<=', today())->whereDate('end_date', '>=', today())->count(),
        ];

        // Saldo saya (kalau user punya data karyawan)
        $me = auth()->user()->employee;
        $myBalances = $me
            ? Leavebalance::with('leaves:id,name')->where('employee_id', $me->id)->where('year', $year)->get()
                ->map(function ($b) {
                    $p = (float) Leaverequest::where('leave_balance_id', $b->id)->where('status', 'Pending')->sum('total_days');
                    $a = (float) Leaverequest::where('leave_balance_id', $b->id)->where('status', 'Approved')->sum('total_days');
                    return ['type' => $b->leaves?->name ?? '-', 'remaining' => (float) $b->balance_days, 'pending' => $p, 'approved' => $a, 'entitled' => (float) $b->balance_days + $p + $a];
                })
            : collect();

        return view('pages.leave-list.leave-list', [
            'scope'       => $scope,
            'year'        => $year,
            'years'       => $years,
            'types'       => $types,
            'stats'       => $stats,
            'myBalances'  => $myBalances,
            'me'          => $me,
            'companies'   => $scope === 'all' ? Company::orderBy('name')->pluck('name') : collect(),
            'stores'      => $scope === 'all' ? Stores::orderBy('name')->pluck('name') : collect(),
            'departments' => $scope === 'all' ? Departments::orderBy('department_name')->pluck('department_name') : collect(),
        ]);
    }

    /** DataTables: saldo cuti per karyawan untuk satu tahun. */
    public function getBalances(Request $request)
    {
        $scope = $this->scope();
        abort_if(!$scope, 403, 'Unauthorized');
        $year = $this->year($request);

        // Agregat per karyawan: sisa (balance_days), pending & approved (dari pengajuan)
        $agg = Leavebalance::query()
            ->leftJoin('leave_requests as r', 'r.leave_balance_id', '=', 'leave_balances_tables.id')
            ->where('leave_balances_tables.year', $year)
            ->when($request->filled('leave_type'), fn($q) => $q->where('leave_balances_tables.leave_type_id', $request->leave_type))
            ->groupBy('leave_balances_tables.employee_id')
            ->selectRaw('leave_balances_tables.employee_id AS emp_id')
            ->selectRaw('COUNT(DISTINCT leave_balances_tables.id) AS types')
            ->selectRaw("COALESCE(SUM(CASE WHEN r.status = 'Pending' THEN r.total_days END), 0) AS pending_days")
            ->selectRaw("COALESCE(SUM(CASE WHEN r.status = 'Approved' THEN r.total_days END), 0) AS approved_days")
            ->selectRaw("SUM(CASE WHEN r.status = 'Pending' THEN 1 ELSE 0 END) AS pending_count")
            ->selectRaw("MIN(CASE WHEN r.status = 'Approved' AND r.start_date >= CURDATE() THEN r.start_date END) AS next_leave");
        $remaining = Leavebalance::query()->where('year', $year)
            ->when($request->filled('leave_type'), fn($q) => $q->where('leave_type_id', $request->leave_type))
            ->groupBy('employee_id')->selectRaw('employee_id AS emp_id, SUM(balance_days) AS remaining_days');

        $query = Employee::query()
            ->whereIn('employees_tables.status', self::ACTIVE)
            ->leftJoinSub($agg, 'a', 'a.emp_id', '=', 'employees_tables.id')
            ->leftJoinSub($remaining, 'rm', 'rm.emp_id', '=', 'employees_tables.id')
            ->leftJoin('company_tables as c', 'c.id', '=', 'employees_tables.company_id')
            ->leftJoin('employee_stores as es', fn($j) => $j->on('es.employee_id', '=', 'employees_tables.id')->where('es.is_primary', true))
            ->leftJoin('stores_tables as s', 's.id', '=', 'es.store_id')
            ->leftJoin('employee_departments as ed', fn($j) => $j->on('ed.employee_id', '=', 'employees_tables.id')->where('ed.is_primary', true))
            ->leftJoin('departments_tables as d', 'd.id', '=', 'ed.department_id')
            ->select([
                'employees_tables.id', 'employees_tables.employee_name', 'employees_tables.employee_pengenal',
                'employees_tables.status_employee', 'employees_tables.join_date',
                'c.name as company_name', 's.name as store_name', 'd.department_name',
                DB::raw('COALESCE(rm.remaining_days, 0) AS remaining_days'),
                DB::raw('COALESCE(a.pending_days, 0) AS pending_days'),
                DB::raw('COALESCE(a.approved_days, 0) AS approved_days'),
                DB::raw('COALESCE(a.pending_count, 0) AS pending_count'),
                DB::raw('COALESCE(a.types, 0) AS types'),
                'a.next_leave',
                DB::raw('(COALESCE(rm.remaining_days, 0) + COALESCE(a.pending_days, 0) + COALESCE(a.approved_days, 0)) AS entitled_days'),
            ]);
        $this->applyScope($query, $scope);

        $query->when($request->filled('company'), fn($q) => $q->where('c.name', $request->company));
        $query->when($request->filled('store'), fn($q) => $q->where('s.name', $request->store));
        $query->when($request->filled('department'), fn($q) => $q->where('d.department_name', $request->department));
        $query->when($request->filled('emp_type'), fn($q) => $q->where('employees_tables.status_employee', $request->emp_type));
        match ($request->input('flag')) {
            'none'    => $query->whereNull('a.emp_id'),
            'low'     => $query->whereNotNull('a.emp_id')->whereRaw('COALESCE(rm.remaining_days, 0) <= 2'),
            'pending' => $query->where('a.pending_count', '>', 0),
            default   => null,
        };

        $num = fn($v) => rtrim(rtrim(number_format((float) $v, 1, ',', '.'), '0'), ',');
        $canOpen = self::canOpenEmployee();

        return DataTables::of($query)
            ->addColumn('employee_cell', fn($e) => ($canOpen
                    ? '<a class="pr-cell-name lv-emp-link" href="' . e(route('leave.list.employee', self::hashId($e->id)) . '?year=' . $year) . '">' . e($e->employee_name) . '</a>'
                    : '<span class="pr-cell-name">' . e($e->employee_name) . '</span>')
                . '<span class="pr-cell-sub">' . e(collect([$e->employee_pengenal, $e->status_employee])->filter()->implode(', ')) . '</span>')
            ->addColumn('place', fn($e) => '<span class="pr-cell-name">' . e($e->store_name ?? '-') . '</span><span class="pr-cell-sub">' . e(collect([$e->department_name, $e->company_name])->filter()->implode(', ') ?: '-') . '</span>')
            ->addColumn('entitled_fmt', fn($e) => $e->types ? $num($e->entitled_days) : '<span class="status-badge is-draft">Belum ada saldo</span>')
            ->addColumn('approved_fmt', fn($e) => $e->types ? $num($e->approved_days) : '<span class="pr-muted">-</span>')
            ->addColumn('pending_fmt', fn($e) => (float) $e->pending_days > 0
                ? '<span class="status-badge is-pending">' . $num($e->pending_days) . ' hari</span>'
                : '<span class="pr-muted">-</span>')
            ->addColumn('remaining_fmt', function ($e) use ($num) {
                if (!$e->types) return '<span class="pr-muted">-</span>';
                $r = (float) $e->remaining_days;
                $pct = (float) $e->entitled_days > 0 ? round($r / (float) $e->entitled_days * 100) : 0;
                $cls = $r <= 0 ? 'is-empty' : ($r <= 2 ? 'is-low' : '');
                return '<span class="lv-left ' . $cls . '"><strong>' . $num($r) . '</strong> hari</span>'
                    . '<span class="lv-meter" aria-hidden="true"><span style="width:' . max(0, min(100, $pct)) . '%"></span></span>';
            })
            ->addColumn('next_fmt', fn($e) => $e->next_leave
                ? '<span class="pr-cell-name">' . e(Carbon::parse($e->next_leave)->locale('id')->translatedFormat('d M Y')) . '</span><span class="pr-cell-sub">' . e(Carbon::parse($e->next_leave)->locale('id')->diffForHumans()) . '</span>'
                : '<span class="pr-muted">-</span>')
            ->filterColumn('employee_cell', fn($q, $k) => $q->where(fn($w) => $w->where('employees_tables.employee_name', 'like', "%{$k}%")->orWhere('employees_tables.employee_pengenal', 'like', "%{$k}%")))
            ->filterColumn('place', fn($q, $k) => $q->where(fn($w) => $w->where('s.name', 'like', "%{$k}%")->orWhere('d.department_name', 'like', "%{$k}%")))
            ->orderColumn('employee_cell', 'employees_tables.employee_name $1')
            ->orderColumn('place', 's.name $1')
            ->orderColumn('entitled_fmt', 'entitled_days $1')
            ->orderColumn('approved_fmt', 'approved_days $1')
            ->orderColumn('pending_fmt', 'pending_days $1')
            ->orderColumn('remaining_fmt', 'remaining_days $1')
            ->orderColumn('next_fmt', 'a.next_leave $1')
            ->rawColumns(['employee_cell', 'place', 'entitled_fmt', 'approved_fmt', 'pending_fmt', 'remaining_fmt', 'next_fmt'])
            ->make(true);
    }

    /** DataTables: daftar pengajuan cuti dalam cakupan. */
    public function getRequests(Request $request)
    {
        $scope = $this->scope();
        abort_if(!$scope, 403, 'Unauthorized');
        $year = $this->year($request);

        $query = Leaverequest::query()
            ->join('leave_balances_tables as b', 'b.id', '=', 'leave_requests.leave_balance_id')
            ->join('employees_tables', 'employees_tables.id', '=', 'b.employee_id')
            ->leftJoin('leave_types_tables as t', 't.id', '=', 'b.leave_type_id')
            ->where('b.year', $year)
            ->select([
                'leave_requests.*', 'employees_tables.employee_name', 'employees_tables.employee_pengenal', 't.name as type_name',
            ]);
        $this->applyScope($query, $scope);

        $query->when($request->filled('status'), fn($q) => $q->where('leave_requests.status', $request->status));
        $query->when($request->filled('leave_type'), fn($q) => $q->where('b.leave_type_id', $request->leave_type));
        $query->when($request->input('when') === 'upcoming', fn($q) => $q->whereDate('leave_requests.end_date', '>=', today()));

        $d = fn($v) => Carbon::parse($v)->locale('id')->translatedFormat('d M Y');
        $statusCls = ['Approved' => 'is-approved', 'Pending' => 'is-pending', 'Rejected' => 'is-rejected'];
        $statusLbl = ['Approved' => 'Disetujui', 'Pending' => 'Menunggu', 'Rejected' => 'Ditolak'];

        return DataTables::of($query)
            ->addColumn('employee_cell', fn($r) => '<span class="pr-cell-name">' . e($r->employee_name) . '</span><span class="pr-cell-sub">' . e($r->employee_pengenal) . '</span>')
            ->addColumn('type_fmt', fn($r) => e($r->type_name ?? '-'))
            ->addColumn('date_fmt', function ($r) use ($d) {
                $same = Carbon::parse($r->start_date)->isSameDay(Carbon::parse($r->end_date));
                $now = today()->betweenIncluded(Carbon::parse($r->start_date), Carbon::parse($r->end_date)) && $r->status === 'Approved';
                return '<span class="pr-cell-name">' . e($same ? $d($r->start_date) : $d($r->start_date) . ' sampai ' . $d($r->end_date)) . '</span>'
                    . '<span class="pr-cell-sub">' . e(rtrim(rtrim(number_format((float) $r->total_days, 1, ',', ''), '0'), ',')) . ' hari' . ($now ? ', sedang cuti' : '') . '</span>';
            })
            ->addColumn('status_fmt', fn($r) => '<span class="status-badge ' . ($statusCls[$r->status] ?? 'is-draft') . '">' . e($statusLbl[$r->status] ?? $r->status) . '</span>')
            ->addColumn('reason_fmt', fn($r) => '<span class="lv-reason">' . e(\Illuminate\Support\Str::limit($r->employee_reason ?? '-', 120)) . '</span>'
                . ($r->approver_reason ? '<span class="pr-cell-sub">Atasan: ' . e(\Illuminate\Support\Str::limit($r->approver_reason, 100)) . '</span>' : ''))
            ->addColumn('created_fmt', fn($r) => '<span class="pr-cell-sub">' . e(Carbon::parse($r->created_at)->locale('id')->translatedFormat('d M Y')) . '</span>')
            ->filterColumn('employee_cell', fn($q, $k) => $q->where(fn($w) => $w->where('employees_tables.employee_name', 'like', "%{$k}%")->orWhere('employees_tables.employee_pengenal', 'like', "%{$k}%")))
            ->filterColumn('reason_fmt', fn($q, $k) => $q->where('leave_requests.employee_reason', 'like', "%{$k}%"))
            ->orderColumn('employee_cell', 'employees_tables.employee_name $1')
            ->orderColumn('type_fmt', 't.name $1')
            ->orderColumn('date_fmt', 'leave_requests.start_date $1')
            ->orderColumn('status_fmt', 'leave_requests.status $1')
            ->orderColumn('created_fmt', 'leave_requests.created_at $1')
            ->rawColumns(['employee_cell', 'date_fmt', 'status_fmt', 'reason_fmt', 'created_fmt'])
            ->make(true);
    }

    // ── Saldo cuti per karyawan ───────────────────────────────────

    /**
     * Rincian saldo cuti satu karyawan: semua jenis cuti di satu tahun, kenapa Annual Leave-nya sebanyak itu
     * (aturan AnnualLeaveSetting), dan mutasi saldo (dibuat, koreksi HR, diajukan, ditolak/dikembalikan).
     * Route: permission ViewLeaveBalanceEmployee. Karyawan yang boleh dibuka: cakupan leave.list.* (tanpa itu: diri sendiri).
     */
    public function employee(Request $request, string $hashedId)
    {
        $scope = $this->scope() ?? 'self';
        $allowed = $this->allowedEmployeeIds($scope);

        $id = collect($allowed ?? Employee::query()->pluck('id')->all())
            ->first(fn($eid) => hash_equals(self::hashId((string) $eid), $hashedId));
        abort_if(!$id, 404, 'Karyawan tidak ditemukan atau di luar cakupan Anda.');

        $emp = Employee::with(['grading:id,grading_name,grading_code', 'primaryStore:stores_tables.id,name', 'primaryDepartment:departments_tables.id,department_name',
                'primaryPosition', 'atasanList:employees_tables.id,employee_name'])
            ->findOrFail($id);

        $year  = $this->year($request);
        $years = Leavebalance::where('employee_id', $emp->id)->distinct()->pluck('year')
            ->push((int) now()->year)->push($year)->unique()->sortDesc()->values();

        $balances = Leavebalance::with('leaves:id,name,is_special,is_active')
            ->where('employee_id', $emp->id)->where('year', $year)->get();
        $requests = Leaverequest::with('approver:id,employee_name')
            ->whereIn('leave_balance_id', $balances->pluck('id'))
            ->orderByDesc('start_date')->get();
        $corrections = Activity::where('log_name', 'leave_balance')
            ->where('subject_type', Leavebalance::class)
            ->whereIn('subject_id', $balances->pluck('id'))
            ->with('causer.employee:id,employee_name')->orderBy('created_at')->get();

        $canEdit = (bool) auth()->user()?->can('ManageLeavesbalance');
        $rows = $balances->map(function (Leavebalance $b) use ($requests, $corrections, $canEdit) {
            $mine = $requests->where('leave_balance_id', $b->id);
            $pending  = (float) $mine->where('status', 'Pending')->sum('total_days');
            $approved = (float) $mine->where('status', 'Approved')->sum('total_days');
            $left     = (float) $b->balance_days;
            $entitled = $left + $pending + $approved;

            // Mutasi: saldo awal diturunkan dari sisa + terpakai - koreksi, supaya urutannya selalu berakhir di sisa sekarang
            $events = collect();
            $corr = $corrections->where('subject_id', $b->id);
            foreach ($corr as $c) {
                $old = (float) data_get($c->properties, 'old');
                $new = (float) data_get($c->properties, 'new');
                $by = $c->causer?->employee?->employee_name ?? $c->causer?->username;
                $events->push(['at' => $c->created_at, 'delta' => $new - $old, 'kind' => 'correction',
                    'text' => 'Dikoreksi' . ($by ? ' oleh ' . $by : '') . ': sisa ' . AnnualLeaveSetting::num($old) . ' menjadi ' . AnnualLeaveSetting::num($new) . ' hari']);
            }
            foreach ($mine as $r) {
                $range = Carbon::parse($r->start_date)->locale('id')->translatedFormat('j M') . (Carbon::parse($r->start_date)->isSameDay(Carbon::parse($r->end_date)) ? '' : ' sampai ' . Carbon::parse($r->end_date)->locale('id')->translatedFormat('j M'));
                $events->push(['at' => $r->created_at, 'delta' => -(float) $r->total_days, 'kind' => 'request', 'text' => "Diajukan untuk {$range}"]);
                if ($r->status === 'Rejected') {
                    $events->push(['at' => $r->updated_at, 'delta' => (float) $r->total_days, 'kind' => 'refund', 'text' => "Ditolak, saldo dikembalikan ({$range})"]);
                }
            }
            $start = $entitled - $events->where('kind', 'correction')->sum('delta');
            $events = $events->sortBy(fn($e) => $e['at']?->timestamp ?? 0)->values()
                ->prepend(['at' => $b->created_at, 'delta' => $start, 'kind' => 'created', 'text' => 'Saldo dibuat']);
            $run = 0;
            $events = $events->map(function ($e) use (&$run) { $run += $e['delta']; return $e + ['after' => $run]; });

            return [
                'id'        => $b->id,
                'type'      => $b->leaves?->name ?? '-',
                'is_annual' => $b->leave_type_id === AnnualLeaveSetting::LEAVE_TYPE_ID,
                'special'   => (bool) $b->leaves?->is_special,
                'active'    => (bool) ($b->leaves?->is_active ?? true),
                'created'   => $b->created_at,
                'entitled'  => $entitled,
                'start'     => $start,
                'approved'  => $approved,
                'pending'   => $pending,
                'left'      => $left,
                'events'    => $events,
                'corrected' => $corr->isNotEmpty(),
                'edit_url'  => $canEdit ? route('Leavesbalance.edit', self::hashId($b->id)) : null,
            ];
        })->sortByDesc('is_annual')->values();

        return view('pages.leave-list.employee', [
            'emp'      => $emp,
            'year'     => $year,
            'years'    => $years,
            'rows'     => $rows,
            'requests' => $requests,
            'typeOf'   => $balances->mapWithKeys(fn($b) => [$b->id => $b->leaves?->name ?? '-']),
            'annual'   => $this->annualExplain($emp, $rows->firstWhere('is_annual', true), $year),
            'isSelf'   => auth()->user()?->employee_id === $emp->id,
            'scope'    => $scope,
            'canEdit'  => $canEdit,
        ]);
    }

    /**
     * Langkah yang sama dengan leave:anniversary (AnnualLeaveSetting::eligibleQuery + daysFor) untuk satu karyawan,
     * memakai pengaturan yang berlaku sekarang.
     */
    private function annualExplain(Employee $emp, ?array $annual, int $year): array
    {
        $s = AnnualLeaveSetting::current();
        $status = $emp->status_employee ? strtoupper($emp->status_employee) : null;
        $rawJoin = $emp->getRawOriginal('join_date');
        $join = $rawJoin ? Carbon::parse($rawJoin)->startOfDay() : null;
        $eligibleOn = $join?->copy()->addMonthsNoOverflow((int) $s->min_tenure_months);
        $days = $s->daysFor($emp);
        $graded = in_array($emp->grading_id, $s->gradingIds(), true);
        $gradeName = $emp->grading?->grading_name;
        $statusLabel = AnnualLeaveSetting::STATUS_OPTIONS[$status] ?? ($emp->status_employee ?: 'kosong');

        $steps = [];
        $stop = false;
        $add = function (string $key, string $q, ?bool $ok, string $a) use (&$steps, &$stop) {
            $state = $stop ? 'skip' : ($ok === null ? 'info' : ($ok ? 'pass' : 'fail'));
            $steps[] = compact('key', 'q', 'a', 'state');
            if ($ok === false) $stop = true;
        };
        $add('active', 'Status karyawan Active?', $emp->status === 'Active' && !$emp->deleted_at,
            $emp->status === 'Active' ? 'Active.' : "Status sekarang {$emp->status}; hanya karyawan Active yang diberi.");
        $add('status', 'Status kepegawaian tidak dikecualikan?', !$status || !in_array($status, $s->excluded(), true),
            "Status kepegawaian: {$statusLabel}." . ($status && in_array($status, $s->excluded(), true) ? ' Status ini dicentang di Status tanpa jatah.' : ''));
        $add('tenure', 'Masa kerja minimal ' . $s->min_tenure_months . ' bulan?', $join ? $eligibleOn->lte(today()) : false,
            $join ? 'Bergabung ' . $join->locale('id')->translatedFormat('j F Y') . ', cukup pada ' . $eligibleOn->locale('id')->translatedFormat('j F Y') . '.' : 'Tanggal bergabung kosong; lengkapi di data karyawan.');
        $add('balance', "Sudah punya saldo Annual Leave {$year}?", null,
            $annual ? 'Sudah, dibuat ' . ($annual['created']?->locale('id')->translatedFormat('j F Y') ?? 'tanggal tidak tercatat') . '. Satu saldo per tahun, tidak dibuat ulang.' : 'Belum. Dibuat malam jam 23:10 setelah semua langkah di atas lolos.');
        $add('days', 'Berapa harinya?', null,
            ($graded ? "Grading {$gradeName} dicentang: " : ($gradeName ? "Grading {$gradeName} tidak dicentang: " : 'Belum punya grading: ')) . AnnualLeaveSetting::num($days) . ' hari menurut pengaturan sekarang.');

        // Proyeksi saldo berikutnya
        $eligibleNow = $emp->status === 'Active' && (!$status || !in_array($status, $s->excluded(), true)) && $join;
        $next = null;
        if ($eligibleNow) {
            $nextYear = (int) now()->year + ($annual && $year >= now()->year ? 1 : 0);
            $when = Carbon::create($nextYear, 1, 1);
            if ($eligibleOn->gt($when)) $when = $eligibleOn->copy();
            $next = ['year' => $when->year, 'date' => $when, 'days' => $days];
        }

        return [
            'steps'    => $steps,
            'days'     => $days,
            'next'     => $next,
            'mismatch' => $annual && abs($annual['start'] - $days) > 0.001 ? $annual['start'] : null,
            'setting'  => $s,
        ];
    }
}
