<?php

namespace App\Http\Controllers;

use App\Models\Banks;
use App\Models\Company;
use App\Models\Departments;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Grading;
use App\Models\Payrolls;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use App\Models\User;
use App\Exports\EmployeesExport;
use App\Exports\EmployeesExportall;
use Yajra\DataTables\DataTables;
use App\Models\Stores;
use Illuminate\Support\Facades\Hash;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Rules\NoXSSInput;
use Carbon\Carbon;
use App\Models\Documents;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use App\Mail\WelcomeEmployeeMail;
use App\Models\Groups;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;

class EmployeeController extends Controller
{
    private function isSPVOnly(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();
        return $user->hasPermissionTo('ManageEmployeeSPVManager')
            && !$user->hasPermissionTo('ManageEmployee');
    }

    public function indexall()
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (!$user->hasPermissionTo('ManageEmployee')) {
            abort(403);
        }
        $countactives = Employee::where('status', 'Active')->count();
        $countpendings = Employee::where('status', 'Pending')->count();
        $countresigns = Employee::where('status', 'Resign')->count();
        $gradings = Grading::pluck('grading_name', 'id');
        $atasans = Employee::pluck('employee_name', 'id');
        $groups = Groups::pluck('remark', 'id');
        $companies = Company::pluck('name', 'id');
        $employeestatuses = Employee::getStatusEmployeeOptions();
        $bloodtypes = Employee::getBloodTypeOptions();
        $statuses = Employee::getStatusOptions();
        $banks = Banks::pluck('name', 'id');
        $genders = Employee::getGenderOptions();
        $marriages = Employee::getMarriageOptions();
        $religions = Employee::getReligionOptions();
        $lasteducations = Employee::getLastEducationOptions();
        $stores = Stores::get();
        $departments = Departments::get();
        return view('pages.Employeeall.Employeeall', compact('atasans', 'bloodtypes', 'marriages', 'genders', 'lasteducations', 'religions', 'banks', 'departments', 'companies', 'stores', 'employeestatuses', 'statuses', 'countactives', 'countpendings', 'countresigns', 'groups', 'gradings'));
    }

    // public function index()
    public function index()
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();

        // ViewEmployee: hanya bisa akses route, tidak ada data tambahan
        if (
            $user->hasPermissionTo('ViewEmployee')
            && !$user->hasPermissionTo('ManageEmployee')
            && !$user->hasPermissionTo('ManageEmployeeSPVManager')
        ) {
            return view('pages.Employee.Employee');
        }

        // Data umum untuk semua permission
        $countactives     = Employee::where('status', 'Active')->count();
        $countpendings    = Employee::where('status', 'Pending')->count();
        $companies        = Company::pluck('name', 'id');
        $employeestatuses = Employee::getStatusEmployeeOptions();
        $statuses         = Employee::getStatusOptions();

        // SPV Only
        if (
            $user->hasPermissionTo('ManageEmployeeSPVManager')
            && !$user->hasPermissionTo('ManageEmployee')
        ) {
            $stores      = $user->employee->store()->orderBy('stores_tables.name')->get();
            $departments = $user->employee->department()->get();

            return view('pages.Employee.Employee', compact(
                'countactives',
                'countpendings',
                'companies',
                'stores',
                'departments',
                'employeestatuses',
                'statuses'
            ));
        }

        // ManageEmployee: semua data
        $stores       = Stores::orderBy('name')->get();
        $departments  = Departments::get();
        $countresigns = Employee::where('status', 'Resign')->count();
        $gradings     = Grading::pluck('grading_name', 'id');
        $groups       = Groups::pluck('remark', 'id');

        return view('pages.Employee.Employee', compact(
            'countactives',
            'countpendings',
            'countresigns',
            'companies',
            'stores',
            'departments',
            'employeestatuses',
            'statuses',
            'gradings',
            'groups'
        ));
    }

    /**
     * Data bagan organisasi (JSON). Atasan setiap karyawan ditentukan dari SELURUH karyawan aktif, baru
     * kemudian disaring per lokasi / departemen, supaya filter tidak mengubah siapa atasan siapa.
     *
     * Atasan (sama urutannya dengan Employee::atasanStruktur, tetapi dihitung di memori tanpa query per karyawan):
     *   1. manual   : dari employee_atasans (atasan utama dulu), hanya atasan yang masih aktif.
     *   2. inferred : belum diatur, ditebak: grading satu tingkat di atasnya yang terdekat di lokasi + departemen
     *                 utama yang sama, lalu departemen yang sama, lalu siapa saja. Ditandai supaya HR melengkapinya.
     */
    public function getBagan(Request $request)
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (!$user->hasPermissionTo('ManageEmployee')) {
            abort(403);
        }
        $request->validate(['store_id' => 'nullable|string|max:64', 'department_id' => 'nullable|string|max:64']);
        $storeId = $request->store_id && $request->store_id !== 'all' ? $request->store_id : null;
        $departmentId = $request->department_id && $request->department_id !== 'all' ? $request->department_id : null;

        try {
            $all = Employee::with([
                'grading:id,grading_name,level', 'company:id,name', 'position:id,name', 'store:id,name',
                'department:id,department_name', 'atasanList:id,employee_name', 'users:id,employee_id',
            ])
                ->whereIn('status', ['Active', 'Pending'])
                ->whereNull('deleted_at')
                ->whereHas('grading')
                ->get(['id', 'employee_name', 'employee_pengenal', 'status', 'photos', 'company_id', 'grading_id', 'join_date']);

            $byId = $all->keyBy('id');
            $primary = fn($items) => $items->first(fn($i) => $i->pivot?->is_primary) ?? $items->first();
            $info = $all->mapWithKeys(fn($e) => [$e->id => [
                'level' => (int) $e->grading->level,
                'store' => $primary($e->store)?->id,
                'dept'  => $primary($e->department)?->id,
            ]]);
            // Kandidat atasan: grading tertinggi lebih dulu dicari dari yang terdekat (level terbesar yang masih di atas)
            $ranked = $all->sortBy([fn($a, $b) => $info[$b->id]['level'] <=> $info[$a->id]['level'], fn($a, $b) => strcmp($a->employee_name, $b->employee_name)])->values();

            $superior = [];
            foreach ($all as $e) {
                $manual = $e->atasanList->sortByDesc(fn($a) => (int) $a->pivot->is_primary)
                    ->first(fn($a) => $a->id !== $e->id && $byId->has($a->id));
                if ($manual) {
                    $superior[$e->id] = [$manual->id, 'manual'];
                    continue;
                }
                $me = $info[$e->id];
                $above = $ranked->filter(fn($c) => $info[$c->id]['level'] < $me['level']);
                $found = $above->first(fn($c) => $me['store'] && $me['dept'] && $info[$c->id]['store'] === $me['store'] && $info[$c->id]['dept'] === $me['dept'])
                    ?? $above->first(fn($c) => $me['dept'] && $info[$c->id]['dept'] === $me['dept'])
                    ?? $above->first();
                $superior[$e->id] = $found ? [$found->id, 'inferred'] : [null, null];
            }

            $nodes = $all
                ->when($storeId, fn($c) => $c->filter(fn($e) => $e->store->contains('id', $storeId)))
                ->when($departmentId, fn($c) => $c->filter(fn($e) => $e->department->contains('id', $departmentId)))
                ->map(function ($e) use ($superior, $byId, $primary) {
                    [$atasanId, $source] = $superior[$e->id];
                    $userId = $e->users?->id;
                    return [
                        'id'            => $e->id,
                        'name'          => $e->employee_name,
                        'nip'           => $e->employee_pengenal,
                        'status'        => $e->status,
                        'company_name'  => $e->company?->name,
                        'position'      => $primary($e->position)?->name ?? '-',
                        'grading'       => $e->grading?->grading_name ?? '-',
                        'grading_level' => (int) ($e->grading?->level ?? 0),
                        'department'    => $primary($e->department)?->department_name,
                        'store'         => $primary($e->store)?->name,
                        'join_date'     => ($raw = $e->getRawOriginal('join_date')) ? substr((string) $raw, 0, 10) : null,
                        'photo'         => $e->photos ? route('useremployee.photo', ['filename' => basename($e->photos)]) : null,
                        'atasan_id'     => $atasanId,
                        'atasan_name'   => $atasanId ? $byId[$atasanId]->employee_name : null,
                        'atasan_source' => $source,
                        'url'           => $userId ? route('Employee.show', substr(hash('sha256', $userId . env('APP_KEY')), 0, 8)) : null,
                        'all_positions'   => $e->position->pluck('name')->join(', '),
                        'all_stores'      => $e->store->pluck('name')->join(', '),
                        'all_departments' => $e->department->pluck('department_name')->join(', '),
                    ];
                })->values();

            return response()->json(['nodes' => $nodes, 'total_active' => $all->count()]);
        } catch (\Throwable $e) {
            Log::error('Bagan organisasi gagal dimuat', ['error' => $e->getMessage(), 'line' => $e->getLine()]);
            return response()->json(['error' => 'Bagan tidak bisa dimuat. Coba lagi, atau hubungi admin kalau masih gagal.'], 500);
        }
    }
    public function getActivities(Request $request)
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (!$user->hasPermissionTo('ManageEmployee')) {
            abort(403);
        }
        if ($request->ajax()) {
            $query = Activity::where('log_name', 'employee')
                ->with(['causer.employee'])
                ->latest();

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('description', function ($row) {
                    return $row->description ?? '-';
                })
                ->addColumn('causer', function ($row) {
                    return $row->causer?->employee?->employee_name ?? $row->causer?->name ?? 'system';
                })
                ->addColumn('created_at', function ($row) {
                    return $row->created_at->format('d M Y H:i');
                })
                ->addColumn('changes', function ($row) {
                    return json_encode($row->properties['attributes'] ?? []);
                })

                // 🔍 Tambahkan bagian filter untuk search
                ->filter(function ($instance) use ($request) {
                    if ($request->has('search') && $request->get('search')['value'] != '') {
                        $search = $request->get('search')['value'];

                        $instance->where(function ($q) use ($search) {
                            $q->where('description', 'like', "%{$search}%")
                                ->orWhereHas('causer.employee', function ($q2) use ($search) {
                                    $q2->where('employee_name', 'like', "%{$search}%");
                                })
                                ->orWhereHas('causer.employee', function ($q3) use ($search) {
                                    $q3->where('employee_name', 'like', "%{$search}%");
                                });
                        });
                    }
                })
                ->rawColumns(['description'])
                ->make(true);
        }
    }
    public function getEmployeesall(Request $request)
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (!$user->hasPermissionTo('ManageEmployee')) {
            abort(403);
        }
        $query = User::query()
            ->with([
                'employee',
                'employee.position',
                'employee.department',
                'employee.grading',
                'employee.group',
                'employee.store',
                'employee.bank',
                'employee.company'
            ])
            ->leftJoin('employees_tables', 'users.employee_id', '=', 'employees_tables.id')
            ->leftJoin('grading', 'grading.id', '=', 'employees_tables.grading_id')
            ->leftJoin('groups_tables', 'groups_tables.id', '=', 'employees_tables.group_id')
            ->leftJoin('company_tables', 'company_tables.id', '=', 'employees_tables.company_id')
            ->leftJoin('banks_tables', 'banks_tables.id', '=', 'employees_tables.banks_id')

            ->leftJoin('employee_stores', function ($join) {
                $join->on('employee_stores.employee_id', '=', 'employees_tables.id')
                    ->where('employee_stores.is_primary', true);
            })
            ->leftJoin('stores_tables', 'stores_tables.id', '=', 'employee_stores.store_id')
            ->leftJoin('employee_positions', function ($join) {
                $join->on('employee_positions.employee_id', '=', 'employees_tables.id')
                    ->where('employee_positions.is_primary', true);
            })
            ->leftJoin('position_tables', 'position_tables.id', '=', 'employee_positions.position_id')

            // ← Join pivot + tabel departments untuk primary department
            ->leftJoin('employee_departments', function ($join) {
                $join->on('employee_departments.employee_id', '=', 'employees_tables.id')
                    ->where('employee_departments.is_primary', true);
            })
            ->leftJoin('departments_tables', 'departments_tables.id', '=', 'employee_departments.department_id')

            ->select([
                'users.*',
                'employees_tables.employee_name',
                'employees_tables.employee_pengenal',
                'employees_tables.bank_account_number',
                'employees_tables.join_date',
                'employees_tables.end_date',
                'employees_tables.created_at',
                'employees_tables.marriage',
                'employees_tables.child',
                'employees_tables.blood_type',
                'employees_tables.telp_number',
                'employees_tables.nik',
                'employees_tables.kk_number',
                'employees_tables.gender',
                'employees_tables.date_of_birth',
                'employees_tables.place_of_birth',
                'employees_tables.biological_mother_name',
                'employees_tables.religion',
                'employees_tables.current_address',
                'employees_tables.id_card_address',
                'employees_tables.last_education',
                'employees_tables.institution',
                'employees_tables.npwp',
                'employees_tables.bpjs_kes',
                'employees_tables.bpjs_ket',
                'employees_tables.email',
                'employees_tables.company_email',
                'employees_tables.emergency_contact_name',
                'employees_tables.pin',
                'employees_tables.can_approve',
                'employees_tables.pending_email',
                'employees_tables.pending_telp_number',
                'employees_tables.status_employee',
                'employees_tables.status',
                'employees_tables.join_date',
                'groups_tables.remark as remark',
                'departments_tables.department_name',
                'stores_tables.name as store_name',
                'position_tables.name as position_name',
                'banks_tables.name as bank_name',
                'grading.grading_name',
                'company_tables.name as name_company',
            ]);
        $query->when(
            $request->filled('filter_company'),
            fn($q) =>
            $q->where('company_tables.name', $request->filter_company)
        );
        $query->when(
            $request->filled('filter_department'),
            fn($q) =>
            $q->where('departments_tables.department_name', $request->filter_department)
        );
        $query->when(
            $request->filled('filter_group'),
            fn($q) =>
            $q->where('groups_tables.remark', $request->filter_group)
        );
        $query->when(
            $request->filled('filter_grading'),
            fn($q) =>
            $q->where('grading.grading_name', $request->filter_grading)
        );
        $query->when(
            $request->filled('filter_store'),
            fn($q) =>
            $q->where('stores_tables.name', $request->filter_store)
        );
        $query->when(
            $request->filled('filter_emp_status'),
            fn($q) =>
            $q->where('employees_tables.status_employee', $request->filter_emp_status)
        );
        $query->when(
            $request->filled('filter_status'),
            fn($q) =>
            $q->where('employees_tables.status', $request->filter_status)
        );
        $query->when(
            $request->filled('filter_religion'),
            fn($q) =>
            $q->where('employees_tables.religion', $request->filter_religion)
        );
        $query->when(
            $request->filled('filter_marriage'),
            fn($q) =>
            $q->where('employees_tables.marriage', $request->filter_marriage)
        );
        $query->when(
            $request->filled('filter_blood_type'),
            fn($q) =>
            $q->where('employees_tables.blood_type', $request->filter_blood_type)
        );
        $query->when(
            $request->filled('filter_last_education'),
            fn($q) =>
            $q->where('employees_tables.last_education', $request->filter_last_education)
        );
        $query->when(
            $request->filled('filter_gender'),
            fn($q) =>
            $q->where('employees_tables.gender', $request->filter_gender)
        );
        $query->when(
            $request->filled('filter_bank'),
            fn($q) =>
            $q->where('banks_tables.name', $request->filter_bank)
        );
        $query->when(
            $request->filled('filter_join_date_from'),
            fn($q) =>
            $q->where('employees_tables.join_date', '>=', Carbon::parse($request->filter_join_date_from)->startOfDay())
        );
        $query->when(
            $request->filled('filter_join_date_to'),
            fn($q) =>
            $q->where('employees_tables.join_date', '<=', Carbon::parse($request->filter_join_date_to)->endOfDay())
        );

        $query->when(
            $request->filled('filter_end_date_from'),
            fn($q) =>
            $q->where('employees_tables.end_date', '>=', Carbon::parse($request->filter_end_date_from)->startOfDay())
        );
        $query->when(
            $request->filled('filter_end_date_to'),
            fn($q) =>
            $q->where('employees_tables.end_date', '<=', Carbon::parse($request->filter_end_date_to)->endOfDay())
        );

        $query->when($request->filled('filter_los'), function ($q) use ($request) {
            $los = $request->filter_los;

            if ($los === 'under3months') {
                // Khusus kurang dari 3 bulan, operator berbeda
                $q->where('employees_tables.join_date', '>=', Carbon::now()->subMonths(3));
            } else {
                $date = match ($los) {
                    '1year'  => Carbon::now()->subYear(),
                    '3years' => Carbon::now()->subYears(3),
                    '5years' => Carbon::now()->subYears(5),
                    default  => null,
                };
                if ($date) {
                    $q->where('employees_tables.join_date', '<=', $date);
                }
            }
        });
        return DataTables::of($query)
            ->addColumn('length_of_service', function ($e) {
                if (!$e->join_date) return 'Empty';
                $diff = Carbon::parse($e->join_date)->diff(Carbon::now());
                return sprintf('%d year %d month %d days', $diff->y, $diff->m, $diff->d);
            })

            ->addColumn('action', function ($e) {
                $id_hashed = substr(hash('sha256', $e->id . env('APP_KEY')), 0, 8);
                return '
    <a href="' . route('Employee.edit', $id_hashed) . '" class="mx-2">
        <i class="fas fa-user-edit text-secondary"></i>
    </a>
    <a href="' . route('Employee.show', $id_hashed) . '" class="mx-2">
        <i class="fas fa-eye text-secondary"></i>
    </a>';
            })
            // Daftarkan kolom yang bisa di-search
            ->filterColumn('employee_name', fn($q, $k) => $q->where('employees_tables.employee_name', 'like', "%$k%"))
            ->filterColumn('employee_pengenal', fn($q, $k) => $q->where('employees_tables.employee_pengenal', 'like', "%$k%"))
            ->filterColumn('bank_account_number', fn($q, $k) => $q->where('employees_tables.bank_account_number', 'like', "%$k%"))
            ->filterColumn('join_date', fn($q, $k) => $q->where('employees_tables.join_date', 'like', "%$k%"))
            ->filterColumn('end_date', fn($q, $k) => $q->where('employees_tables.end_date', 'like', "%$k%"))
            ->filterColumn('marriage', fn($q, $k) => $q->where('employees_tables.marriage', 'like', "%$k%"))
            ->filterColumn('child', fn($q, $k) => $q->where('employees_tables.child', 'like', "%$k%"))
            ->filterColumn('blood_type', fn($q, $k) => $q->where('employees_tables.blood_type', 'like', "%$k%"))
            ->filterColumn('telp_number', fn($q, $k) => $q->where('employees_tables.telp_number', 'like', "%$k%"))
            ->filterColumn('nik', fn($q, $k) => $q->where('employees_tables.nik', 'like', "%$k%"))
            ->filterColumn('kk_number', fn($q, $k) => $q->where('employees_tables.kk_number', 'like', "%$k%"))
            ->filterColumn('gender', fn($q, $k) => $q->where('employees_tables.gender', 'like', "%$k%"))
            ->filterColumn('biological_mother_name', fn($q, $k) => $q->where('employees_tables.biological_mother_name', 'like', "%$k%"))
            ->filterColumn('can_approve', fn($q, $k) => $q->where('employees_tables.can_approve', 'like', "%$k%"))
            ->filterColumn('date_of_birth', fn($q, $k) => $q->where('employees_tables.date_of_birth', 'like', "%$k%"))
            ->filterColumn('place_of_birth', fn($q, $k) => $q->where('employees_tables.place_of_birth', 'like', "%$k%"))
            // ->filterColumn('biological_mother_name', fn($q, $k) => $q->where('employees_tables.biological_mother_name', 'like', "%$k%"))
            ->filterColumn('religion', fn($q, $k) => $q->where('employees_tables.religion', 'like', "%$k%"))
            ->filterColumn('current_address', fn($q, $k) => $q->where('employees_tables.current_address', 'like', "%$k%"))
            ->filterColumn('id_card_address', fn($q, $k) => $q->where('employees_tables.id_card_address', 'like', "%$k%"))
            ->filterColumn('last_education', fn($q, $k) => $q->where('employees_tables.last_education', 'like', "%$k%"))
            ->filterColumn('institution', fn($q, $k) => $q->where('employees_tables.institution', 'like', "%$k%"))
            ->filterColumn('npwp', fn($q, $k) => $q->where('employees_tables.npwp', 'like', "%$k%"))
            ->filterColumn('bpjs_kes', fn($q, $k) => $q->where('employees_tables.bpjs_kes', 'like', "%$k%"))
            ->filterColumn('bpjs_ket', fn($q, $k) => $q->where('employees_tables.bpjs_ket', 'like', "%$k%"))
            ->filterColumn('email', fn($q, $k) => $q->where('employees_tables.email', 'like', "%$k%"))
            ->filterColumn('company_email', fn($q, $k) => $q->where('employees_tables.company_email', 'like', "%$k%"))
            ->filterColumn('emergency_contact_name', fn($q, $k) => $q->where('employees_tables.emergency_contact_name', 'like', "%$k%"))
            ->filterColumn('pin', fn($q, $k) => $q->where('employees_tables.pin', 'like', "%$k%"))
            // ->filterColumn('can_approve', fn($q, $k) => $q->where('employees_tables.can_approve', 'like', "%$k%"))
            ->filterColumn('pending_email', fn($q, $k) => $q->where('employees_tables.pending_email', 'like', "%$k%"))
            ->filterColumn('pending_telp_number', fn($q, $k) => $q->where('employees_tables.pending_telp_number', 'like', "%$k%"))
            ->filterColumn('position_name', fn($q, $k) => $q->where('position_tables.name', 'like', "%$k%"))
            ->filterColumn('bank_name', fn($q, $k) => $q->where('banks_tables.name', 'like', "%$k%"))
            ->filterColumn('remark', fn($q, $k) => $q->where('groups_tables.remark', 'like', "%$k%"))
            ->filterColumn('department_name', fn($q, $k) => $q->where('departments_tables.department_name', 'like', "%$k%"))
            ->filterColumn('store_name', fn($q, $k) => $q->where('stores_tables.name', 'like', "%$k%"))
            ->filterColumn('name_company', fn($q, $k) => $q->where('company_tables.name', 'like', "%$k%"))
            ->filterColumn('grading_name', fn($q, $k) => $q->where('grading.grading_name', 'like', "%$k%"))
            ->filterColumn('status_employee', fn($q, $k) => $q->where('employees_tables.status_employee', 'like', "%$k%"))
            ->filterColumn('status', fn($q, $k) => $q->where('employees_tables.status', 'like', "%$k%"))
            ->editColumn('created_at', function ($e) {
                return optional($e->created_at)
                    ->timezone('Asia/Makassar')
                    ->translatedFormat('d F Y H:i');
            })

            ->editColumn('join_date', function ($e) {
                return $e->join_date
                    ? Carbon::parse($e->join_date)
                    ->timezone('Asia/Makassar')
                    ->translatedFormat('d F Y')
                    : '-';
            })
            ->editColumn('end_date', function ($e) {
                return $e->end_date
                    ? Carbon::parse($e->end_date)
                    ->timezone('Asia/Makassar')
                    ->translatedFormat('d F Y')
                    : '-';
            })
            ->rawColumns(['action'])
            ->make(true);
    }

    public function exportEmployeesall(Request $request)
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (!$user->hasPermissionTo('ManageEmployee')) {
            abort(403);
        }
        $filters = [
            'filter_company'    => $request->query('filter_company'),
            'filter_department' => $request->query('filter_department'),
            'filter_group'      => $request->query('filter_group'),
            'filter_grading'    => $request->query('filter_grading'),
            'filter_store'      => $request->query('filter_store'),
            'filter_emp_status' => $request->query('filter_emp_status'),
            'filter_blood_type' => $request->query('filter_blood_type'),
            'filter_status'     => $request->query('filter_status'),
            'filter_los'        => $request->query('filter_los'),
            'filter_bank'        => $request->query('filter_bank'),
            'filter_gender'        => $request->query('filter_gender'),
            'filter_marriage'        => $request->query('filter_marriage'),
            'filter_religion'        => $request->query('filter_religion'),
            'filter_last_education'        => $request->query('filter_last_education'),
            'filter_join_date_from' => $request->filter_join_date_from, // ← tambahkan
            'filter_join_date_to'   => $request->filter_join_date_to,   // ← tambahkan
            'filter_end_date_from'  => $request->filter_end_date_from,  // ← tambahkan
            'filter_end_date_to'    => $request->filter_end_date_to,    // ← tambahkan
        ];
        // dd($filters); // cek dulu, hapus setelah confirmed

        $fileName = 'employeesall_' . Carbon::now()->format('Ymd_His');

        if ($request->query('type') === 'csv') {
            return Excel::download(new EmployeesExportall($filters), $fileName . '.csv', \Maatwebsite\Excel\Excel::CSV);
        }

        return Excel::download(new EmployeesExportall($filters), $fileName . '.xlsx');
    }

    /**
     * Batasi query ke karyawan yang boleh dilihat user. Kolom employees_tables.id harus ada di query.
     * Dipakai daftar (getEmployees) dan detail (show) supaya aturannya selalu sama:
     * - ManageEmployee           : semua karyawan
     * - ManageEmployeeSPVManager : karyawan di store + departemen yang sama, ditambah bawahan langsung
     * - ViewEmployee             : rekan di store & departemen utama yang sama
     * Mengembalikan false kalau user tidak punya cakupan sama sekali (hasilnya kosong).
     */
    private function applyEmployeeScope($query, User $user, bool $canManage, bool $canSpvManager, bool $canView): bool
    {
        if ($canManage) {
            return true;
        }

        $employee = $user->employee;
        if (!$employee) {
            return false;
        }

        if ($canSpvManager) {
            $storeIds      = $employee->store()->pluck('stores_tables.id')->toArray();
            $departmentIds = $employee->department()->pluck('departments_tables.id')->toArray();

            // Bawahan l_loangsung dari pivot employee_atasans
            $bawahanIds = $employee->bawahanList()->pluck('employees_tables.id')->toArray();

            if (empty($storeIds) || empty($departmentIds)) {
                // Tidak punya store/department: hanya bawahan langsung
                if (empty($bawahanIds)) {
                    return false;
                }
                $query->whereIn('employees_tables.id', $bawahanIds);
                return true;
            }

            $query->where(function ($q) use ($storeIds, $departmentIds, $bawahanIds) {
                // Kondisi 1: karyawan di store + department yang sama
                $q->where(function ($q1) use ($storeIds, $departmentIds) {
                    $q1->whereExists(function ($sq) use ($storeIds) {
                        $sq->select(DB::raw(1))
                            ->from('employee_stores')
                            ->whereColumn('employee_stores.employee_id', 'employees_tables.id')
                            ->whereIn('employee_stores.store_id', $storeIds);
                    })
                        ->whereExists(function ($sq) use ($departmentIds) {
                            $sq->select(DB::raw(1))
                                ->from('employee_departments')
                                ->whereColumn('employee_departments.employee_id', 'employees_tables.id')
                                ->whereIn('employee_departments.department_id', $departmentIds);
                        });
                });

                // Kondisi 2: bawahan langsung via pivot (beda company/store/department sekalipun)
                if (!empty($bawahanIds)) {
                    $q->orWhereIn('employees_tables.id', $bawahanIds);
                }
            });
            return true;
        }

        if ($canView) {
            $storeId      = $employee->primaryStore()->first()?->id;
            $departmentId = $employee->primaryDepartment()->first()?->id;

            if (!$storeId || !$departmentId) {
                return false;
            }

            $query->whereExists(function ($q) use ($storeId) {
                $q->select(DB::raw(1))
                    ->from('employee_stores')
                    ->whereColumn('employee_stores.employee_id', 'employees_tables.id')
                    ->where('employee_stores.store_id', $storeId)
                    ->where('employee_stores.is_primary', true);
            })
                ->whereExists(function ($q) use ($departmentId) {
                    $q->select(DB::raw(1))
                        ->from('employee_departments')
                        ->whereColumn('employee_departments.employee_id', 'employees_tables.id')
                        ->where('employee_departments.department_id', $departmentId)
                        ->where('employee_departments.is_primary', true);
                });
            return true;
        }

        return false;
    }

    public function getEmployees(Request $request)
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();

        $canManage     = $user->hasPermissionTo('ManageEmployee');
        $canSpvManager = $user->hasPermissionTo('ManageEmployeeSPVManager');
        $canView       = $user->hasPermissionTo('ViewEmployee');

        if (!$canManage && !$canSpvManager && !$canView) {
            abort(403);
        }

        // ← with berbeda berdasarkan permission
        if ($canManage) {
            $withRelations = [
                'employee',
                'employee.position'   => fn($q) => $q->wherePivot('is_primary', true),
                'employee.department' => fn($q) => $q->wherePivot('is_primary', true),
                'employee.grading',
                'employee.group',
                'employee.documents.companydocumentconfigs.documenttypes',
                'employee.store'      => fn($q) => $q->wherePivot('is_primary', true),
                'employee.company'
            ];
        } elseif ($canSpvManager) {
            $withRelations = [
                'employee'            => fn($q) => $q->select('id', 'employee_name', 'employee_pengenal', 'status', 'company_id'),
                'employee.position'   => fn($q) => $q->wherePivot('is_primary', true)->select('position_tables.id', 'position_tables.name'),
                'employee.department' => fn($q) => $q->wherePivot('is_primary', true)->select('departments_tables.id', 'departments_tables.department_name'),
                'employee.store'      => fn($q) => $q->select('stores_tables.id', 'stores_tables.name'),
                'employee.company'    => fn($q) => $q->select('id', 'name'),
            ];
        } else {
            // ViewEmployee — primary saja
            $withRelations = [
                'employee'            => fn($q) => $q->select('id', 'employee_name', 'employee_pengenal', 'status', 'company_id'),
                'employee.position'   => fn($q) => $q->wherePivot('is_primary', true)->select('position_tables.id', 'position_tables.name'),
                'employee.department' => fn($q) => $q->wherePivot('is_primary', true)->select('departments_tables.id', 'departments_tables.department_name'),
                'employee.store'      => fn($q) => $q->wherePivot('is_primary', true)->select('stores_tables.id', 'stores_tables.name'),
                'employee.company'    => fn($q) => $q->select('id', 'name'),
            ];
        }

        $query = User::query()
            ->with($withRelations)
            ->leftJoin('employees_tables', 'users.employee_id', '=', 'employees_tables.id')
            ->leftJoin('grading', 'grading.id', '=', 'employees_tables.grading_id')
            ->leftJoin('groups_tables', 'groups_tables.id', '=', 'employees_tables.group_id')
            ->leftJoin('company_tables', 'company_tables.id', '=', 'employees_tables.company_id')
            ->leftJoin('employee_stores', function ($join) {
                $join->on('employee_stores.employee_id', '=', 'employees_tables.id')
                    ->where('employee_stores.is_primary', true);
            })
            ->leftJoin('stores_tables', 'stores_tables.id', '=', 'employee_stores.store_id')
            ->leftJoin('employee_positions', function ($join) {
                $join->on('employee_positions.employee_id', '=', 'employees_tables.id')
                    ->where('employee_positions.is_primary', true);
            })
            ->leftJoin('position_tables', 'position_tables.id', '=', 'employee_positions.position_id')
            ->leftJoin('employee_departments', function ($join) {
                $join->on('employee_departments.employee_id', '=', 'employees_tables.id')
                    ->where('employee_departments.is_primary', true);
            })
            ->leftJoin('departments_tables', 'departments_tables.id', '=', 'employee_departments.department_id');

        if ($canManage) {
            $query->select([
                'users.*',
                'employees_tables.employee_name',
                'employees_tables.employee_pengenal',
                'employees_tables.status_employee',
                'employees_tables.status',
                'employees_tables.join_date',
                'position_tables.name as position_name',
                'groups_tables.remark as remark',
                'stores_tables.name as store_name',
                'departments_tables.department_name',
                'grading.grading_name',
                'company_tables.name as name_company',
            ]);
        } else {
            $query->select([
                'users.id',
                'users.employee_id',
                'employees_tables.employee_name',
                'employees_tables.employee_pengenal',
                'employees_tables.status',
                'position_tables.name as position_name',
                'stores_tables.name as store_name',
                'departments_tables.department_name',
                'company_tables.name as name_company',
            ]);
        }

        // Cakupan karyawan yang boleh dilihat; aturan yang sama dipakai di show()
        if (!$this->applyEmployeeScope($query, $user, $canManage, $canSpvManager, $canView)) {
            return DataTables::of(collect())->make(true);
        }

        if ($canManage) {
            $query->when($request->filled('filter_group'), fn($q) => $q->where('groups_tables.remark', $request->filter_group));
            $query->when($request->filled('filter_grading'), fn($q) => $q->where('grading.grading_name', $request->filter_grading));
            $query->when($request->filled('filter_emp_status'), fn($q) => $q->where('employees_tables.status_employee', $request->filter_emp_status));
            $query->when($request->filled('filter_los'), function ($q) use ($request) {
                $los = $request->filter_los;
                if ($los === 'under3months') {
                    $q->where('employees_tables.join_date', '>=', Carbon::now()->subMonths(3));
                } else {
                    $date = match ($los) {
                        '1year'  => Carbon::now()->subYear(),
                        '3years' => Carbon::now()->subYears(3),
                        '5years' => Carbon::now()->subYears(5),
                        default  => null,
                    };
                    if ($date) $q->where('employees_tables.join_date', '<=', $date);
                }
            });
        }

        $query->when($request->filled('filter_company'), fn($q) => $q->where('company_tables.name', $request->filter_company));
        $query->when($request->filled('filter_department'), fn($q) => $q->where('departments_tables.department_name', $request->filter_department));
        $query->when($request->filled('filter_store'), fn($q) => $q->where('stores_tables.name', $request->filter_store));
        $query->when($request->filled('filter_status'), fn($q) => $q->where('employees_tables.status', $request->filter_status));

        $dt = DataTables::of($query);

        if (!$canManage) {
            $sensitiveFields = [
                'nik',
                'kk_number',
                'telp_number',
                'email',
                'bank_account_number',
                'bpjs_kes',
                'bpjs_ket',
                'npwp',
                'pin',
                'date_of_birth',
                'place_of_birth',
                'biological_mother_name',
                'current_address',
                'id_card_address',
                'marriage',
                'child',
                'gender',
                'religion',
                'last_education',
                'institution',
                'kk_photos',
                'ktp_photos',
                'signature',
                'join_date',
                'end_date',
                'can_approve',
                'grading_id',
                'banks_id',
                'structure_id',
                'group_id',
                'level_id',
                'is_manager',
                'is_manager_store',
                'photos',
                'remaining',
                'approved',
                'pending',
                'total',
                'position_id',
                'store_id',
                'department_id',
            ];

            $dt->addColumn('employee', function ($row) use ($sensitiveFields) {
                if (!$row->employee) return null;
                return $row->employee->makeHidden($sensitiveFields);
            });
        }

        if ($canManage) {
            $dt->addColumn('length_of_service', function ($e) {
                if (!$e->join_date) return 'Empty';
                $diff = Carbon::parse($e->join_date)->diff(Carbon::now());
                return sprintf('%d year %d month %d days', $diff->y, $diff->m, $diff->d);
            });
        }

        $dt->addColumn('action', function ($e) use ($canManage) {
            $id_hashed = substr(hash('sha256', $e->id . env('APP_KEY')), 0, 8);
            $actions   = '<a href="' . route('Employee.show', $id_hashed) . '" class="mx-2">
            <i class="fas fa-eye text-secondary"></i>
        </a>';
            if ($canManage) {
                $actions .= '<a href="' . route('Employee.edit', $id_hashed) . '" class="mx-2">
                <i class="fas fa-user-edit text-secondary"></i>
            </a>';
            }
            return $actions;
        });

        $dt->filterColumn('employee_name', function ($q, $k) {
            $keywords = array_filter(explode(' ', trim($k)));
            $q->where(function ($sub) use ($keywords) {
                foreach ($keywords as $word) {
                    $sub->where('employees_tables.employee_name', 'like', "%{$word}%");
                }
            });
        })
            ->filterColumn('employee_pengenal', fn($q, $k) => $q->where('employees_tables.employee_pengenal', 'like', "%$k%"))
            ->filterColumn('position_name', fn($q, $k) => $q->where('position_tables.name', 'like', "%$k%"))
            ->filterColumn('department_name', fn($q, $k) => $q->where('departments_tables.department_name', 'like', "%$k%"))
            ->filterColumn('store_name', fn($q, $k) => $q->where('stores_tables.name', 'like', "%$k%"))
            ->filterColumn('name_company', fn($q, $k) => $q->where('company_tables.name', 'like', "%$k%"))
            ->filterColumn('status', fn($q, $k) => $q->where('employees_tables.status', 'like', "%$k%"));

        if ($canManage) {
            $dt->filterColumn('remark', fn($q, $k) => $q->where('groups_tables.remark', 'like', "%$k%"))
                ->filterColumn('grading_name', fn($q, $k) => $q->where('grading.grading_name', 'like', "%$k%"))
                ->filterColumn('status_employee', fn($q, $k) => $q->where('employees_tables.status_employee', 'like', "%$k%"));
        }

        return $dt->rawColumns(['action'])->make(true);
    }
    public function exportEmployees(Request $request)
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (!$user->hasPermissionTo('ManageEmployee')) {
            abort(403);
        }
        // ✅ Ambil manual dari query string
        $filters = [
            'filter_company'    => $request->query('filter_company'),
            'filter_department' => $request->query('filter_department'),
            'filter_group'      => $request->query('filter_group'),
            'filter_grading'    => $request->query('filter_grading'),
            'filter_store'      => $request->query('filter_store'),
            'filter_emp_status' => $request->query('filter_emp_status'),
            'filter_status'     => $request->query('filter_status'),
            'filter_los'        => $request->query('filter_los'),
        ];

        // dd($filters); // cek dulu, hapus setelah confirmed

        $fileName = 'employees_' . Carbon::now()->format('Ymd_His');

        if ($request->query('type') === 'csv') {
            return Excel::download(new EmployeesExport($filters), $fileName . '.csv', \Maatwebsite\Excel\Excel::CSV);
        }

        return Excel::download(new EmployeesExport($filters), $fileName . '.xlsx');
    }


    /** Cari user dari hashed id. Hanya kolom id yang dibaca untuk mencocokkan hash, relasi dimuat untuk satu baris saja. */
    private function findUserByHash(string $hashedId, array $with = []): ?User
    {
        $id = User::query()->pluck('id')->first(
            fn($uid) => substr(hash('sha256', $uid . env('APP_KEY')), 0, 8) === $hashedId
        );

        return $id ? User::with($with)->find($id) : null;
    }

    public function edit($hashedId)
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (!$user->hasPermissionTo('ManageEmployee')) {
            abort(403);
        }
        $employee = $this->findUserByHash($hashedId, ['Employee', 'Employee.store', 'Employee.department', 'Employee.position', 'Employee.bank', 'Employee.grading', 'Employee.group', 'Employee.company', 'Employee.atasanList', 'Employee.bawahanList']);
        if (!$employee) {
            abort(404, 'Employee not found.');
        }
        $allStores = Stores::get();
        $allPositions = Position::get();
        $allDepartments = Departments::get();

        // $allEmployees = Employee::where('status', 'Active')
        //     ->whereHas(
        //         'grading',
        //         fn($q) =>
        //         $q->where('level', '<', $employee->Employee->grading?->level)
        //     )
        //     ->get();
        $gradingLevel = $employee->Employee?->grading?->level;

        $allEmployees = Employee::where('status', 'Active')
            ->when($gradingLevel, function ($query) use ($gradingLevel) {
                $query->whereHas('grading', function ($q) use ($gradingLevel) {
                    $q->where('level', '<', $gradingLevel);
                });
            })
            ->get();
        $selectedStores = $employee->Employee->store->pluck('id')->toArray();
        $selectedDepartments = $employee->Employee->department->pluck('id')->toArray();
        $selectedPositions = $employee->Employee->position->pluck('id')->toArray();
        $selectedAtasans = $employee->Employee->atasanList->pluck('id')->toArray();
        $primaryStoreId = $employee->Employee->store()
            ->wherePivot('is_primary', true)
            ->first()?->id;
        $primaryPositionId = $employee->Employee->position()
            ->wherePivot('is_primary', true)
            ->first()?->id;
        $primaryDepartmentId = $employee->Employee->department()
            ->wherePivot('is_primary', true)
            ->first()?->id;
        $primaryEmployeeId = $employee->Employee->atasanList()
            ->wherePivot('is_primary', true)
            ->first()?->id;
        $companys = Company::get();
        $gradings = Grading::get();
        $groups = Groups::get();
        $employees = Employee::where('status', 'Active')->pluck('employee_name', 'id');
        $status_employee = ['PKWT', 'DW', 'PKWTT', 'On Job Training'];
        $child = ['0', '1', '2', '3', '4', '5'];
        $marriage = ['Yes', 'No'];
        $bloodtypes = Employee::getBloodTypeOptions();
        $attendancetypes = Employee::getAttendanceTypeOptions();

        $gender = ['Male', 'Female', 'MD'];
        $status = ['Pending', 'On Leave', 'Mutation', 'Active', 'Resign'];
        $banks = Banks::get();
        $religion = ['Buddha', 'Catholic Christian', 'Christian', 'Confucian', 'Hindu', 'Islam'];
        $last_education = ['Elementary School', 'Junior High School', 'Senior High School', 'Diploma I', 'Diploma II', 'Diploma III', 'Diploma IV', 'Bachelor Degree', 'Masters degree', 'Vocational School', 'Lord'];
        return view('pages.Employee.edit', [
            'attendancetypes' => $attendancetypes,
            'allEmployees' => $allEmployees,
            'selectedAtasans' => $selectedAtasans,
            'primaryEmployeeId' => $primaryEmployeeId,
            'employee' => $employee,
            'status_employee' => $status_employee,
            'child' => $child,
            'employees' => $employees,
            'bloodtypes' => $bloodtypes,
            'companys' => $companys,
            'marriage' => $marriage,
            'status' => $status,
            'gender' => $gender,
            'gradings' => $gradings,
            'groups' => $groups,
            'banks' => $banks,
            'religion' => $religion,
            'last_education' => $last_education,
            'allStores' => $allStores,
            'allPositions' => $allPositions,
            'allDepartments' => $allDepartments,
            'selectedStores' => $selectedStores,
            'selectedDepartments' => $selectedDepartments,
            'selectedPositions' => $selectedPositions,
            'primaryStoreId' => $primaryStoreId,
            'primaryDepartmentId' => $primaryDepartmentId,
            'primaryPositionId' => $primaryPositionId,
            'hashedId' => $hashedId,
        ]);
    }
    public function show($hashedId)
    {
        /** @var \App\Models\User|null $viewer */
        $viewer = auth()->user();

        $employee = $this->findUserByHash($hashedId, [
            'Employee', 'Employee.store', 'Employee.department', 'Employee.position', 'Employee.bank',
            'Employee.grading', 'Employee.group', 'Employee.company',
            'Employee.atasanList' => fn($q) => $q->with(['position' => fn($p) => $p->wherePivot('is_primary', true)]),
            'Employee.bawahanList' => fn($q) => $q->whereIn('employees_tables.status', ['Active', 'Pending', 'Mutation', 'On Leave'])
                ->orderBy('employee_name')
                ->with(['position' => fn($p) => $p->wherePivot('is_primary', true)]),
        ]);

        if (!$employee || !$employee->Employee) {
            abort(404, 'Employee not found.');
        }

        $emp = $employee->Employee;

        // Detail hanya untuk karyawan dalam cakupan viewer, sama dengan daftar di getEmployees.
        // Tanpa ini, pemegang ViewEmployee / ManageEmployeeSPVManager bisa membuka detail karyawan
        // mana pun lewat link /Employee/show/{hash}, walau karyawan itu tidak ada di daftarnya.
        $inScope = Employee::where('employees_tables.id', $emp->id);
        if (!$this->applyEmployeeScope(
            $inScope,
            $viewer,
            $viewer->hasPermissionTo('ManageEmployee'),
            $viewer->hasPermissionTo('ManageEmployeeSPVManager'),
            $viewer->hasPermissionTo('ViewEmployee'),
        ) || !$inScope->exists()) {
            abort(404, 'Employee not found.');
        }

        $documents = $viewer->hasPermissionTo('ManageEmployee')
            ? Documents::with(['companydocumentconfigs.documenttypes', 'companydocumentconfigs.company'])
                ->where('employee_id', $emp->id)
                // Berita acara punya menu sendiri, bukan surat untuk karyawan ini
                ->whereDoesntHave('companydocumentconfigs.documenttypes', fn($q) => $q->where('requires_approval', true))
                ->get()
            : collect();

        // Gaji sengaja tidak dimuat di profil karyawan (data sensitif); lihat di modul Employee Salary.

        $activities = $viewer->hasPermissionTo('ManageEmployee')
            ? Activity::where('subject_type', Employee::class)->where('subject_id', $emp->id)
                ->with('causer.employee')->latest()->limit(8)->get()
            : collect();

        return view('pages.Employee.show', [
            'employee'        => $employee,
            'documents'       => $documents,
            'activities'      => $activities,
            'hashedId'        => $hashedId,
        ]);
    }

    public function create()
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (!$user->hasPermissionTo('ManageEmployee')) {
            abort(403);
        }
        $employees = Employee::where('status', 'Active')
            ->pluck('employee_name', 'id');
        $atasans = Employee::where('status', 'Active')
            ->pluck('employee_name', 'id');
        $stores = Stores::pluck('name', 'id')->all();
        $positions = Position::pluck('name', 'id')->all();
        $gradings = Grading::pluck('grading_name', 'id')->all();
        $departments = Departments::pluck('department_name', 'id')->all();
        $companys = Company::pluck('name', 'id')->all();
        $banks = Banks::pluck('name', 'id')->all();
        $status_employee = ['PKWT', 'DW', 'PKWTT', 'On Job Training'];
        $employeestatuses = Employee::getStatusEmployeeOptions();
        $attendancetypes = Employee::getAttendanceTypeOptions();
        $status_child = ['0', '1', '2', '3', '4', '5'];
        $status_marriage = ['Yes', 'No'];
        $status_gender = ['Male', 'Female', 'MD'];
        $status = ['Active', 'Pending', 'On Leave', 'Mutation', 'Resign'];
        $bloodtypes = Employee::getBloodTypeOptions();
        $status_religion = ['Buddha', 'Catholic Christian', 'Christian', 'Confucian', 'Hindu', 'Islam'];
        $status_last_education = ['Elementary School', 'Junior High School', 'Senior High School', 'Diploma I', 'Diploma II', 'Diploma III', 'Diploma IV', 'Bachelor Degree', 'Masters degree', 'Vocational School', 'Lord'];
        return view('pages.Employee.create', compact('attendancetypes', 'atasans', 'employeestatuses', 'gradings', 'employees', 'bloodtypes', 'companys', 'stores', 'banks', 'status_marriage', 'positions', 'departments', 'status_employee', 'status_child', 'status_gender', 'status_religion', 'status_last_education', 'status'));
    }
    public function store(Request $request)
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (!$user->hasPermissionTo('ManageEmployee')) {
            abort(403);
        }
        $validatedData = $request->validate([
            'password' => ['nullable', 'string', 'min:7', 'max:30', new NoXSSInput()],
            'username' => [
                'nullable',
                'string',
                'max:30',
                'min:12',
                'regex:/^[a-zA-Z0-9_-]+$/',
                'unique:users,username',
                new NoXSSInput()
            ],
            'photos' => [
                'nullable',
                'mimes:jpg,jpeg,png,webp',
                'max:' . \App\Services\UploadStorage::PHOTO_MAX_KB
            ],
            // Foto wajah acuan absen & lembur di aplikasi (verifikasi DeepFace); dikompres saat disimpan
            'attendance_photos' => [
                'nullable',
                'mimes:jpg,jpeg,png,webp',
                'max:' . \App\Services\UploadStorage::PHOTO_MAX_KB
            ],
            'kk_photos' => [
                'nullable',
                'mimes:jpg,jpeg,png,webp',
                'max:' . \App\Services\UploadStorage::PHOTO_MAX_KB
            ],
            'ktp_photos' => [
                'nullable',
                'mimes:jpg,jpeg,png,webp',
                'max:' . \App\Services\UploadStorage::PHOTO_MAX_KB
            ],
            'signature_file' => [
                'nullable',
                'mimes:jpg,jpeg,png,webp',
                'max:512'
            ],
            'is_manager' => [
                'nullable',
                'boolean',
                new NoXSSInput()
            ],
            'join_date' => ['required', 'date_format:Y-m-d', new NoXSSInput()],
            'date_of_birth' => ['required', 'date_format:Y-m-d', new NoXSSInput()],
            'employee_name' => ['required', 'string', 'max:255', 'unique:employees_tables,employee_name', new NoXSSInput()],
            'bpjs_kes' => ['required', 'string', 'max:255', new NoXSSInput()],
            'bpjs_ket' => ['required', 'string', 'max:255', new NoXSSInput()],
            'email' => ['required', 'string', 'max:255',  'not_regex:/[\r\n]/', new NoXSSInput()],
            'company_email' => ['nullable', 'string', 'max:255',  'not_regex:/[\r\n]/', new NoXSSInput()],
            'emergency_contact_name' => ['required', 'string', 'max:255', new NoXSSInput()],
            'marriage' => ['required', 'string', 'max:255', new NoXSSInput()],
            'child' => ['required', 'string', 'max:255', new NoXSSInput()],
            'blood_type' => ['nullable', 'string', 'max:255', new NoXSSInput()],
            'attendance_type' => ['nullable', Rule::in(array_keys(Employee::getAttendanceTypeOptions()))],
            'gender' => ['required', 'string', 'max:255', new NoXSSInput()],
            'telp_number' => ['required', 'numeric', 'digits_between:10,13', 'unique:employees_tables,telp_number', new NoXSSInput()],
            'status_employee' => ['required', 'string', 'max:255', new NoXSSInput()],
            'nik' => ['required', 'max:20', 'unique:employees_tables,nik', new NoXSSInput()],
            'kk_number' => ['nullable', 'max:20', new NoXSSInput()],
            'bank_account_number' => ['required', 'max:20', new NoXSSInput()],
            'employee_pengenal' => ['nullable', 'string', 'max:30', 'unique:employees_tables,employee_pengenal', new NoXSSInput()],
            'pin' => ['nullable', 'string', 'max:50', 'unique:employees_tables,pin', new NoXSSInput()],
            'last_education' => ['required', 'string', 'max:255', new NoXSSInput()],
            'religion' => ['required', 'string', new NoXSSInput()],
            'place_of_birth' => ['required', 'string', 'max:255', new NoXSSInput()],
            'biological_mother_name' => ['required', 'string', 'max:255', new NoXSSInput()],
            'current_address' => ['required', 'string', 'max:255', new NoXSSInput()],
            'id_card_address' => ['required', 'string', 'max:255', new NoXSSInput()],
            'institution' => ['required', 'string', 'max:255', new NoXSSInput()],
            'npwp' => ['required', 'string', 'max:50', new NoXSSInput()],
            'grading_id' => ['required', 'exists:grading,id', new NoXSSInput()],
            'position_id' => ['required', 'exists:position_tables,id', new NoXSSInput()],
            'store_id' => ['required', 'exists:stores_tables,id', new NoXSSInput()],
            'department_id' => ['required', 'exists:departments_tables,id', new NoXSSInput()],
            'atasan_id' => ['nullable', 'exists:employees_tables,id', new NoXSSInput()],
            'company_id' => ['required', 'exists:company_tables,id', new NoXSSInput()],
            'banks_id' => ['required', 'exists:banks_tables,id', new NoXSSInput()],
            'can_approve'       => 'nullable|boolean',

        ], [
            'password.min' => 'The password must be at least 7 characters.',
            'password.max' => 'The password may not be greater than 30 characters.',
            'username.min' => 'The username must be at least 12 characters.',
            'username.max' => 'The username may not be greater than 30 characters.',
            'username.regex' => 'The username may only contain letters, numbers, underscores, and dashes.',
            'username.unique' => 'This username is already taken.',
            'join_date.required' => 'The join date is required.',
            'join_date.date_format' => 'The join date must be in the format YYYY-MM-DD.',
            'date_of_birth.required' => 'The date of birth is required.',
            'date_of_birth.date_format' => 'The date of birth must be in the format YYYY-MM-DD.',
            'employee_name.required' => 'The employee name is required.',
            'employee_name.max' => 'The employee name may not be greater than 255 characters.',
            'bpjs_kes.required' => 'The BPJS Kesehatan field is required.',
            'bpjs_kes.max' => 'The BPJS Kesehatan may not be greater than 255 characters.',
            'bpjs_ket.required' => 'The BPJS Ketenagakerjaan field is required.',
            'bpjs_ket.max' => 'The BPJS Ketenagakerjaan may not be greater than 255 characters.',
            'email.required' => 'The email is required.',
            'email.max' => 'The email may not be greater than 255 characters.',
            'emergency_contact_name.required' => 'The emergency contact name is required.',
            'marriage.required' => 'The marriage status is required.',
            'child.required' => 'The child information is required.',
            'gender.required' => 'The gender is required.',
            'telp_number.required' => 'The phone number is required.',
            'telp_number.numeric' => 'The phone number must be numeric.',
            'status_employee.required' => 'The employee status is required.',
            'nik.required' => 'The NIK is required.',
            'nik.max' => 'The NIK may not be greater than 20 characters.',
            'kk_number.max' => 'The kk_number may not be greater than 20 characters.',
            'bank_account_number.required' => 'The bank account number is required.',
            'bank_account_number.max' => 'The bank account number may not be greater than 20 characters.',
            'employee_pengenal.max' => 'The employee ID may not be greater than 30 characters.',
            'employee_pengenal.unique' => 'This employee ID is already taken.',
            'last_education.required' => 'The last education field is required.',
            'last_education.max' => 'The last education may not be greater than 255 characters.',
            'religion.required' => 'The religion field is required.',
            'place_of_birth.required' => 'The place of birth is required.',
            'biological_mother_name.required' => 'The biological mother\'s name is required.',
            'current_address.required' => 'The current address is required.',
            'id_card_address.required' => 'The ID card address is required.',
            'institution.required' => 'The institution is required.',
            'npwp.required' => 'The NPWP is required.',
            'npwp.max' => 'The NPWP may not be greater than 50 characters.',
            'company_id.exists' => 'The selected company is invalid.',
            'company_id.required' => 'The Company is required.',
            'banks_id.exists' => 'The selected banks is invalid.',
            'banks_id.required' => 'The banks is required.',
            'grading_id.required' => 'The Grading is required.',
        ]);
        /*
    |--------------------------------------------------------------------------
    | HELPER: Upload file ke S3 dengan aman
    |--------------------------------------------------------------------------
    */
        // Kompres & bersihkan lewat UploadStorage; ekstensi dari isi file. Tanda tangan tetap PNG transparan.
        $uploadToS3 = function ($file, string $safeName, string $suffix, string $folder) {
            $field = ['photos' => 'photos', 'attendance' => 'attendance_photos', 'kk' => 'kk_photos', 'ktp' => 'ktp_photos', 'signature' => 'signature_file'][$suffix] ?? 'photos';
            return app(\App\Services\UploadStorage::class)->put(
                $file, $folder, $safeName . '-' . $suffix, \App\Services\UploadStorage::IMAGES, 's3', $suffix === 'signature', $field
            );
        };

        $safeName      = Str::slug($request->employee_name);
        $photoPath     = null;
        $kkPhotoPath   = null;
        $ktpPhotoPath  = null;
        $signaturePath = null;
        /*
    |--------------------------------------------------------------------------
    | PHOTO
    |--------------------------------------------------------------------------
    */
        if ($request->hasFile('photos')) {
            $photoPath = $uploadToS3(
                $request->file('photos'),
                $safeName,
                'photos',
                'employees-photos'
            );
        }

        // Foto absensi (acuan verifikasi wajah absen & lembur di aplikasi mobile)
        $attendancePhotoPath = null;
        if ($request->hasFile('attendance_photos')) {
            $attendancePhotoPath = $uploadToS3(
                $request->file('attendance_photos'),
                $safeName,
                'attendance',
                'employees-attendance-photos'
            );
        }

        /*
    |--------------------------------------------------------------------------
    | KK PHOTO
    |--------------------------------------------------------------------------
    */
        if ($request->hasFile('kk_photos')) {
            $kkPhotoPath = $uploadToS3(
                $request->file('kk_photos'),
                $safeName,
                'kk',
                'employees-kk-photos'
            );
        }

        /*
    |--------------------------------------------------------------------------
    | KTP PHOTO
    |--------------------------------------------------------------------------
    */
        if ($request->hasFile('ktp_photos')) {
            $ktpPhotoPath = $uploadToS3(
                $request->file('ktp_photos'),
                $safeName,
                'ktp',
                'employees-ktp-photos'
            );
        }

        /*
    |--------------------------------------------------------------------------
    | SIGNATURE FILE
    |--------------------------------------------------------------------------
    */
        if ($request->hasFile('signature_file')) {
            $signaturePath = $uploadToS3(
                $request->file('signature_file'),
                $safeName,
                'signature',
                'employees-signatures-photos'
            );
        }

        try {
            DB::beginTransaction();
            $lastEmployee = Employee::orderBy('employee_pengenal', 'desc')->first();
            $currentYearMonth = date('Ym');
            if ($lastEmployee) {
                $lastId = $lastEmployee->employee_pengenal;
                $lastSequence = (int) substr($lastId, -5);
                $lastYearMonth = substr($lastId, 0, 6);
                if ($lastYearMonth === $currentYearMonth) {
                    $sequence = $lastSequence + 1;
                } else {
                    $sequence = $lastSequence + 1;
                }
            } else {
                $sequence = 1;
            }
            $employeeId = $currentYearMonth . str_pad($sequence, 5, '0', STR_PAD_LEFT);
            $employees = Employee::create([
                'photos'                  => $photoPath,
                'attendance_photos'       => $attendancePhotoPath,
                'attendance_photos_updated_at' => $attendancePhotoPath ? now() : null,
                'kk_photos'               => $kkPhotoPath,
                'ktp_photos'              => $ktpPhotoPath,
                'signature'               => $signaturePath,
                'employee_pengenal' => $employeeId,
                'employee_name' => $validatedData['employee_name'] ?? '',
                'nik' => $validatedData['nik'] ?? '',
                'kk_number' => $validatedData['kk_number'] ?? '',
                'bank_account_number' => $validatedData['bank_account_number'] ?? '',
                'company_id' => $validatedData['company_id'] ?? '',
                'banks_id' => $validatedData['banks_id'] ?? '',
                'grading_id' => $validatedData['grading_id'] ?? '',
                'status_employee' => $validatedData['status_employee'] ?? '',
                'join_date' => $validatedData['join_date'] ?? '',
                'blood_type' => $validatedData['blood_type'] ?? null,
                'attendance_type' => $validatedData['attendance_type'] ?? Employee::ATTENDANCE_STORE_BOUND,
                'marriage' => $validatedData['marriage'] ?? '',
                'child' => $validatedData['child'] ?? '',
                'telp_number' => $validatedData['telp_number'] ?? '',
                'gender' => $validatedData['gender'] ?? '',
                'date_of_birth' => $validatedData['date_of_birth'] ?? '',
                'is_manager' => $validatedData['is_manager'] ?? 0,
                'bpjs_kes' => $validatedData['bpjs_kes'] ?? '',
                'bpjs_ket' => $validatedData['bpjs_ket'] ?? '',
                'email' => $validatedData['email'] ?? '',
                'can_approve' => $validatedData['can_approve'] ?? false,
                'company_email' => $validatedData['company_email'] ?? '',
                'emergency_contact_name' => $validatedData['emergency_contact_name'] ?? '',
                'status' => $validatedData['status'] ?? 'Pending',
                'religion' => $validatedData['religion'] ?? '',
                'last_education' => $validatedData['last_education'] ?? '',
                'place_of_birth' => $validatedData['place_of_birth'] ?? '',
                'biological_mother_name' => $validatedData['biological_mother_name'] ?? '',
                'current_address' => $validatedData['current_address'] ?? '',
                'id_card_address' => $validatedData['id_card_address'] ?? '',
                'institution' => $validatedData['institution'] ?? '',
                'npwp' => $validatedData['npwp'] ?? '',
                'pin' => $validatedData['pin'] ?? null,
                // kolom denormalisasi "utama" ikut diisi (lihat command SyncPrimary*ToEmployee)
                'store_id' => $validatedData['store_id'],
                'position_id' => $validatedData['position_id'],
                'department_id' => $validatedData['department_id'],
            ]);

            $employees->store()->attach($validatedData['store_id'], ['is_primary' => true]);
            $employees->position()->attach($validatedData['position_id'], ['is_primary' => true]);
            $employees->department()->attach($validatedData['department_id'], ['is_primary' => true]);
            if (!empty($validatedData['atasan_id'])) {
                $employees->atasanList()->attach($validatedData['atasan_id'], ['is_primary' => true]);
            }

            // ← Log pivot saat create
            activity('employee')
                ->performedOn($employees)
                ->causedBy(auth()->user())
                ->withProperties([
                    'attributes' => [
                        'store'      => $employees->store()->wherePivot('is_primary', true)->first()?->name ?? '-',
                        'position'   => $employees->position()->wherePivot('is_primary', true)->first()?->name ?? '-',
                        'department' => $employees->department()->wherePivot('is_primary', true)->first()?->department_name ?? '-',
                        'atasanList' => $employees->atasanList()->wherePivot('is_primary', true)->first()?->employee_name ?? '-',
                    ],
                ])
                ->log('Employee pivot data ' . $employees->employee_name . ' has been created.');


            $user = User::create([
                'username' => $employeeId,
                'password' => Hash::make($employeeId),
                'employee_id' => $employees->id,
            ]);

            $user->assignRole('Human');
            $user->update(['active_role_hrx' => 'Human', 'all_roles_hrx' => ['Human']]);

            DB::commit();

            // Email selamat datang dikirim setelah data tersimpan: kalau email gagal, karyawan tetap tercatat.
            try {
                if ($employees->email) {
                    Mail::to($employees->email)->send(new WelcomeEmployeeMail($employees));
                }
            } catch (\Throwable $mailError) {
                Log::warning('Welcome email gagal dikirim', ['employee_id' => $employees->id, 'error' => $mailError->getMessage()]);
                return redirect()->route('pages.Employee')->with('success', "Karyawan {$employees->employee_name} ({$employeeId}) tersimpan, tapi email selamat datang gagal dikirim.");
            }

            return redirect()->route('pages.Employee')->with('success', "Karyawan {$employees->employee_name} tersimpan dengan NIP {$employeeId}. Username dan password awal = NIP.");
        } catch (\Exception $e) {
            DB::rollBack();


            foreach ([$photoPath, $kkPhotoPath, $ktpPhotoPath, $signaturePath] as $path) {
                if ($path && Storage::disk('s3')->exists($path)) {
                    Storage::disk('s3')->delete($path);
                }
            }
            return redirect()->back()
                ->withErrors(['error' => 'Error while creating data: ' . $e->getMessage()])
                ->withInput();
        }
    }

    public function update(Request $request, $hashedId)
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();
        if (!$user->hasPermissionTo('ManageEmployee')) {
            abort(403);
        }
        $user = $this->findUserByHash($hashedId, ['Employee']);

        if (!$user) {
            return redirect()->route('pages.Employee')->with('error', 'ID tidak valid.');
        }
        // dd($request->all());
        $validatedData = $request->validate([
            'photos'                  => ['nullable', 'mimes:jpg,jpeg,png,webp', 'max:' . \App\Services\UploadStorage::PHOTO_MAX_KB],
            'attendance_photos'       => ['nullable', 'mimes:jpg,jpeg,png,webp', 'max:' . \App\Services\UploadStorage::PHOTO_MAX_KB],
            'kk_photos'               => ['nullable', 'mimes:jpg,jpeg,png,webp', 'max:' . \App\Services\UploadStorage::PHOTO_MAX_KB],
            'ktp_photos'              => ['nullable', 'mimes:jpg,jpeg,png,webp', 'max:' . \App\Services\UploadStorage::PHOTO_MAX_KB],
            'signature_file'          => ['nullable', 'mimes:jpg,jpeg,png,webp', 'max:512'],
            'join_date'               => ['required', 'date_format:Y-m-d', new NoXSSInput()],
            'end_date'                => ['nullable', 'date_format:Y-m-d', new NoXSSInput()],
            'date_of_birth'           => ['required', 'date_format:Y-m-d', new NoXSSInput()],
            'employee_name'           => ['required', 'string', 'max:255', Rule::unique('employees_tables', 'employee_name')->ignore($user->Employee->id), new NoXSSInput()],
            'grading_id'              => ['nullable', 'exists:grading,id', new NoXSSInput()],
            'group_id'                => ['nullable', 'exists:groups_tables,id', new NoXSSInput()],
            'bpjs_kes'                => ['required', 'string', 'max:255'],
            'blood_type'              => ['nullable', 'string', 'max:255'],
            'attendance_type'         => ['nullable', Rule::in(array_keys(Employee::getAttendanceTypeOptions()))],
            'bpjs_ket'                => ['required', 'string', 'max:255'],
            'email'                   => ['required', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'company_email'           => ['nullable', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'emergency_contact_name'  => ['required', 'string', 'max:255', new NoXSSInput()],
            'marriage'                => ['required', 'string', 'max:255', new NoXSSInput()],
            'notes'                   => ['nullable', 'string', 'max:255', new NoXSSInput()],
            'child'                   => ['required', 'string', 'max:255', new NoXSSInput()],
            'gender'                  => ['required', 'string', 'max:255', new NoXSSInput()],
            'telp_number'             => ['required', 'numeric', 'digits_between:10,13', Rule::unique('employees_tables', 'telp_number')->ignore($user->Employee->id), new NoXSSInput()],
            'status_employee'         => ['required', 'string', 'max:255', new NoXSSInput()],
            'nik'                     => ['required', 'max:20', Rule::unique('employees_tables', 'nik')->ignore($user->Employee->id), new NoXSSInput()],
            'kk_number'                     => ['nullable', 'max:20', new NoXSSInput()],
            'bank_account_number'     => ['required', 'max:20', new NoXSSInput()],
            'last_education'          => ['required', 'string', 'max:255', new NoXSSInput()],
            'religion'                => ['required', 'string', new NoXSSInput()],
            'status'                  => ['required', 'string', new NoXSSInput()],
            'place_of_birth'          => ['required', 'string', 'max:255', new NoXSSInput()],
            'biological_mother_name'  => ['required', 'string', 'max:255', new NoXSSInput()],
            'current_address'         => ['required', 'string', 'max:255', new NoXSSInput()],
            'id_card_address'         => ['required', 'string', 'max:255', new NoXSSInput()],
            'institution'             => ['required', 'string', 'max:255', new NoXSSInput()],
            'npwp'                    => ['required', 'string', 'max:50'],
            'can_approve'       => 'nullable|boolean',
            'pin'                     => ['required', 'string', 'max:50', Rule::unique('employees_tables', 'pin')->ignore($user->Employee->id), new NoXSSInput()],
            'company_id'              => ['nullable', 'exists:company_tables,id', new NoXSSInput()],
            'banks_id'                => ['required', 'exists:banks_tables,id', new NoXSSInput()],
            'stores'   => ['nullable', 'array'],
            'stores.*' => ['exists:stores_tables,id', new NoXSSInput()],
            'atasans'   => ['nullable', 'array'],
            'atasans.*' => ['exists:employees_tables,id', new NoXSSInput()],
            'positions'   => ['nullable', 'array'],
            'positions.*' => ['exists:position_tables,id', new NoXSSInput()],
            'departments'   => ['nullable', 'array'],
            'departments.*' => ['exists:departments_tables,id', new NoXSSInput()],
            'can_approve'        => ['nullable', 'boolean'],
            'primary_store'      => ['nullable', 'exists:stores_tables,id'],
            'primary_position'   => ['nullable', 'exists:position_tables,id'],
            'primary_department' => ['nullable', 'exists:departments_tables,id'],
            'primary_atasan'     => ['nullable', 'exists:employees_tables,id'],
        ]);
        // Checkbox yang tidak dicentang tidak terkirim: anggap false, bukan "tidak berubah"
        $validatedData['can_approve'] = $request->boolean('can_approve');
        // Kolom NOT NULL: tipe absen kosong berarti tidak diubah
        if (empty($validatedData['attendance_type'])) unset($validatedData['attendance_type']);
        $primaryPick = [
            'stores'      => $validatedData['primary_store'] ?? null,
            'positions'   => $validatedData['primary_position'] ?? null,
            'departments' => $validatedData['primary_department'] ?? null,
            'atasans'     => $validatedData['primary_atasan'] ?? null,
        ];
        unset($validatedData['primary_store'], $validatedData['primary_position'], $validatedData['primary_department'], $validatedData['primary_atasan']);

        // Kompres & bersihkan lewat UploadStorage; ekstensi dari isi file. Tanda tangan tetap PNG transparan.
        $uploadToS3 = function ($file, string $safeName, string $suffix, string $folder) {
            $field = ['photos' => 'photos', 'attendance' => 'attendance_photos', 'kk' => 'kk_photos', 'ktp' => 'ktp_photos', 'signature' => 'signature_file'][$suffix] ?? 'photos';
            return app(\App\Services\UploadStorage::class)->put(
                $file, $folder, $safeName . '-' . $suffix, \App\Services\UploadStorage::IMAGES, 's3', $suffix === 'signature', $field
            );
        };

        $safeName = Str::slug($request->employee_name);
        $employee = $user->Employee;

        $oldPaths = [
            'photos'    => $employee->photos,
            'attendance_photos' => $employee->attendance_photos,
            'kk_photos' => $employee->kk_photos,
            'ktp_photos' => $employee->ktp_photos,
            'signature' => $employee->signature,
        ];

        $newPaths = [];

        if ($request->hasFile('photos')) {
            $newPaths['photos'] = $uploadToS3($request->file('photos'), $safeName, 'photos', 'employees-photos');
            $validatedData['photos'] = $newPaths['photos'];
        }
        if ($request->hasFile('attendance_photos')) {
            $newPaths['attendance_photos'] = $uploadToS3($request->file('attendance_photos'), $safeName, 'attendance', 'employees-attendance-photos');
            $validatedData['attendance_photos'] = $newPaths['attendance_photos'];
            $validatedData['attendance_photos_updated_at'] = now();
        }
        if ($request->hasFile('kk_photos')) {
            $newPaths['kk_photos'] = $uploadToS3($request->file('kk_photos'), $safeName, 'kk', 'employees-kk-photos');
            $validatedData['kk_photos'] = $newPaths['kk_photos'];
        }
        if ($request->hasFile('ktp_photos')) {
            $newPaths['ktp_photos'] = $uploadToS3($request->file('ktp_photos'), $safeName, 'ktp', 'employees-ktp-photos');
            $validatedData['ktp_photos'] = $newPaths['ktp_photos'];
        }
        if ($request->hasFile('signature_file')) {
            $newPaths['signature'] = $uploadToS3($request->file('signature_file'), $safeName, 'signature', 'employees-signatures-photos');
            $validatedData['signature'] = $newPaths['signature'];
        }

        try {

            DB::transaction(function () use ($user, &$validatedData, $oldPaths, $newPaths, $primaryPick) {
                $employee = $user->Employee()->lockForUpdate()->first();

                $oldStore      = $employee->store()->pluck('name')->sort()->values()->toArray();
                $oldPosition   = $employee->position()->pluck('name')->sort()->values()->toArray();
                $oldDepartment = $employee->department()->pluck('department_name')->sort()->values()->toArray();
                $oldAtasan     = $employee->atasanList()->pluck('employee_name')->sort()->values()->toArray();

                // ── Sync store ──
                if (!empty($validatedData['stores'])) {
                    $currentPrimary = $employee->store()->wherePivot('is_primary', true)->first();
                    // Utama: pilihan di form → utama lama kalau masih ada → item pertama
                    $primaryId = $primaryPick['stores'] && in_array($primaryPick['stores'], $validatedData['stores'])
                        ? $primaryPick['stores']
                        : ($currentPrimary && in_array($currentPrimary->id, $validatedData['stores'])
                            ? $currentPrimary->id
                            : $validatedData['stores'][0]);

                    $syncData = [];
                    foreach ($validatedData['stores'] as $storeId) {
                        $syncData[$storeId] = ['is_primary' => $storeId === $primaryId];
                    }
                    $employee->store()->sync($syncData);
                } else {
                    // Kalau kosong → hapus semua atasan
                    $employee->store()->detach();
                }


                if (!empty($validatedData['positions'])) {
                    $currentPrimary = $employee->position()->wherePivot('is_primary', true)->first();
                    // Utama: pilihan di form → utama lama kalau masih ada → item pertama
                    $primaryId = $primaryPick['positions'] && in_array($primaryPick['positions'], $validatedData['positions'])
                        ? $primaryPick['positions']
                        : ($currentPrimary && in_array($currentPrimary->id, $validatedData['positions'])
                            ? $currentPrimary->id
                            : $validatedData['positions'][0]);

                    $syncData = [];
                    foreach ($validatedData['positions'] as $positionId) {
                        $syncData[$positionId] = ['is_primary' => $positionId === $primaryId];
                    }
                    $employee->position()->sync($syncData);
                } else {
                    // Kalau kosong → hapus semua atasan
                    $employee->position()->detach();
                }
                // Sync atasanList
                if (!empty($validatedData['departments'])) {
                    $currentPrimary = $employee->department()->wherePivot('is_primary', true)->first();
                    // Utama: pilihan di form → utama lama kalau masih ada → item pertama
                    $primaryId = $primaryPick['departments'] && in_array($primaryPick['departments'], $validatedData['departments'])
                        ? $primaryPick['departments']
                        : ($currentPrimary && in_array($currentPrimary->id, $validatedData['departments'])
                            ? $currentPrimary->id
                            : $validatedData['departments'][0]);

                    $syncData = [];
                    foreach ($validatedData['departments'] as $departmentId) {
                        $syncData[$departmentId] = ['is_primary' => $departmentId === $primaryId];
                    }
                    $employee->department()->sync($syncData);
                } else {
                    // Kalau kosong → hapus semua atasan
                    $employee->department()->detach();
                }
                if (!empty($validatedData['atasans'])) {
                    $currentPrimary = $employee->atasanList()->wherePivot('is_primary', true)->first();
                    // Utama: pilihan di form → utama lama kalau masih ada → item pertama
                    $primaryId = $primaryPick['atasans'] && in_array($primaryPick['atasans'], $validatedData['atasans'])
                        ? $primaryPick['atasans']
                        : ($currentPrimary && in_array($currentPrimary->id, $validatedData['atasans'])
                            ? $currentPrimary->id
                            : $validatedData['atasans'][0]);

                    $syncData = [];
                    foreach ($validatedData['atasans'] as $atasanId) {
                        $syncData[$atasanId] = ['is_primary' => $atasanId === $primaryId];
                    }
                    $employee->atasanList()->sync($syncData);
                } else {
                    // Kalau kosong → hapus semua atasan
                    $employee->atasanList()->detach();
                }

                // ── Ambil nilai baru setelah sync ──
                $newStore      = $employee->store()->pluck('name')->sort()->values()->toArray();
                $newPosition   = $employee->position()->pluck('name')->sort()->values()->toArray();
                $newDepartment = $employee->department()->pluck('department_name')->sort()->values()->toArray();
                $newAtasan     = $employee->atasanList()->pluck('employee_name')->sort()->values()->toArray();


                // ── Log manual perubahan pivot ──
                $pivotChanges = [];

                if ($oldStore !== $newStore) {
                    $pivotChanges[] = "Location: [" . implode(', ', $oldStore) . "] → [" . implode(', ', $newStore) . "]";
                }
                if ($oldPosition !== $newPosition) {
                    $pivotChanges[] = "Position: [" . implode(', ', $oldPosition) . "] → [" . implode(', ', $newPosition) . "]";
                }
                if ($oldDepartment !== $newDepartment) {
                    $pivotChanges[] = "Department: [" . implode(', ', $oldDepartment) . "] → [" . implode(', ', $newDepartment) . "]";
                }
                if ($oldAtasan !== $newAtasan) {
                    $pivotChanges[] = "Atasan: [" . implode(', ', $oldAtasan) . "] → [" . implode(', ', $newAtasan) . "]";
                }

                if (!empty($pivotChanges)) {
                    activity('employee')
                        ->performedOn($employee)
                        ->causedBy(auth()->user())
                        ->withProperties([
                            'attributes' => [
                                'store'      => $newStore,
                                'position'   => $newPosition,
                                'department' => $newDepartment,
                                'atasanList' => $newAtasan,
                            ],
                            'old' => [
                                'store'      => $oldStore,
                                'position'   => $oldPosition,
                                'department' => $oldDepartment,
                                'atasanList' => $oldAtasan,
                            ],
                        ])
                        ->log('Employee pivot data ' . $employee->employee_name . ' has been updated. Changes: ' . implode(', ', $pivotChanges));
                }

                // ── Hapus FK dari validatedData ──
                unset(
                    $validatedData['stores'],
                    $validatedData['departments'],
                    $validatedData['positions'],
                    $validatedData['atasans']
                );

                // ── Update employee biasa ──
                // kolom denormalisasi "utama" mengikuti pivot (lihat command SyncPrimary*ToEmployee)
                $validatedData['store_id']      = $employee->store()->wherePivot('is_primary', true)->value('stores_tables.id');
                $validatedData['position_id']   = $employee->position()->wherePivot('is_primary', true)->value('position_tables.id');
                $validatedData['department_id'] = $employee->department()->wherePivot('is_primary', true)->value('departments_tables.id');
                $employee->update($validatedData);

                // ── Hapus file lama di S3 ──
                foreach (['photos', 'attendance_photos', 'kk_photos', 'ktp_photos', 'signature'] as $key) {
                    if (isset($newPaths[$key]) && $oldPaths[$key] && Storage::disk('s3')->exists($oldPaths[$key])) {
                        Storage::disk('s3')->delete($oldPaths[$key]);
                    }
                }
            });


            return redirect()->route('pages.Employee')->with('success', 'Employee Updated Successfully.');
        } catch (\Throwable $th) {
            foreach ($newPaths as $path) {
                if ($path && Storage::disk('s3')->exists($path)) {
                    Storage::disk('s3')->delete($path);
                }
            }

            Log::error('Employee update failed', [
                'error'       => $th->getMessage(),
                'employee_id' => $user->Employee->id ?? null,
            ]);

            return back()->withInput()
                ->with('error', 'Gagal menyimpan: ' . $th->getMessage());
        }
    }
    public function downloadDocument(string $hashedId, string $documentId)
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();

        if (!$user->hasPermissionTo('ManageEmployee')) {
            abort(403);
        }

        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $documentId)) {
            abort(400, 'Invalid ID');
        }

        $targetUser = User::with('Employee')
            ->get()
            ->first(function ($u) use ($hashedId) {
                $expectedHash = substr(hash('sha256', $u->id . env('APP_KEY')), 0, 8);
                return $expectedHash === $hashedId;
            });

        if (!$targetUser) {
            abort(404, 'Employee not found');
        }

        $document = Documents::with([
            'employee.position',
            'issued.position',
            'companydocumentconfigs.company',
            'companydocumentconfigs.documenttypes',
        ])
            ->where('employee_id', $targetUser->employee_id)
            ->findOrFail($documentId);

        // Berita acara (jenis beralur approval) punya halaman & PDF sendiri
        if ($document->companydocumentconfigs?->documenttypes?->requires_approval) {
            return redirect()->route('beritaacara.pdf', $document->id);
        }

        if (!$document->companydocumentconfigs || !$document->companydocumentconfigs->documenttypes) {
            abort(404, 'Document configuration not found');
        }

        $viewName = $document->companydocumentconfigs->documenttypes->view_name;

        $allowedViews = [
            'documents.types.SPK',
            'documents.types.SPPRP',
        ];

        if (!in_array($viewName, $allowedViews)) {
            abort(403, 'Invalid document view');
        }

        $signatureData = null;
        if ($document->issued && $document->issued->signature) {
            $path = 'employees-signatures-photos/' . basename($document->issued->signature);
            if (Storage::disk('s3')->exists($path)) {
                $signatureData = 'data:image/png;base64,' . base64_encode(
                    Storage::disk('s3')->get($path)
                );
            }
        }

        $pdf = Pdf::loadView($viewName, [
            'document'      => $document,
            'employee'      => $document->employee,
            'issued'        => $document->issued,
            'config'        => $document->companydocumentconfigs,
            'company'       => $document->companydocumentconfigs->company,
            'signatureData' => $signatureData,
        ])->setPaper('a4');

        $password = Carbon::parse(
            $targetUser->employee->date_of_birth
        )->format('Ymd');

        $domPdf = $pdf->getDomPDF();
        $canvas = $domPdf->getCanvas();

        if (method_exists($canvas, 'get_cpdf')) {
            $cpdf = $canvas->get_cpdf();
            $cpdf->setEncryption($password, $password);
        }

        $filename = str_replace('/', '-', $document->document_number) . '.pdf';
        return $pdf->download($filename);
    }
}
