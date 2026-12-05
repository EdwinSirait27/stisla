<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Departments;
use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Models\Grading;
use App\Models\Groups;
use App\Models\Position;
use App\Models\SkLetter;
use App\Models\SkLetterApproval;
use App\Models\Sktype;
use App\Models\Stores;
use App\Services\SkLetterService;
use App\Support\RichText;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\DataTables;

/**
 * Surat Keputusan (SK). Alur & penerapan ada di SkLetterService.
 *
 * Akses:
 * - ManageSkLetters : daftar semua SK, buat Draft.
 * - ManageSkLetters + SubmitSkLetters : ubah Draft / yang dikembalikan, ajukan untuk persetujuan, batalkan.
 * - Approver yang tercantum di SK (setelah diajukan) : membuka SK itu, menyetujui atau mengembalikan saat
 *   gilirannya, walau tanpa ManageSkLetters (SK memuat gaji, jadi selain itu tertutup).
 */
class SkLetterController extends Controller
{
    public function __construct(protected SkLetterService $service)
    {
        $this->middleware('auth');
    }

    private function me(): ?Employee
    {
        return auth()->user()?->employee;
    }

    private function canManage(): bool
    {
        return (bool) auth()->user()?->can('ManageSkLetters');
    }

    /** Mengubah Draft, mengajukan, membatalkan: permission SubmitSkLetters (bukan role). */
    private function canSubmitSk(): bool
    {
        return (bool) auth()->user()?->can('SubmitSkLetters');
    }

    /** Approver yang tercantum di salah satu putaran SK ini (bukan HR pengaju). */
    private function isApproverOf(SkLetter $sk): bool
    {
        $me = $this->me();
        return $me && $sk->approvals()->where('employee_id', $me->id)->exists();
    }

    private function authorizeView(SkLetter $sk): void
    {
        abort_unless($this->canManage() || $this->isApproverOf($sk), 403, 'Anda tidak terlibat dalam SK ini.');
    }

    public function index(Request $request)
    {
        $canManage = $this->canManage();
        $me = $this->me();
        // Tab Riwayat aktivitas seluruh SK: hanya ManageSkLetters
        $view = $canManage && $request->query('view') === 'activity' ? 'activity' : 'list';
        // Tanpa ManageSkLetters hanya approver yang bisa membuka daftar (SK yang menyangkut dirinya)
        abort_unless($canManage || ($me && SkLetterApproval::where('employee_id', $me->id)->exists()), 403);

        $counts = SkLetter::query()
            ->when(!$canManage, fn($q) => $q->whereHas('approvals', fn($a) => $a->where('employee_id', $me->id)))
            ->select('status', DB::raw('COUNT(*) AS c'))->groupBy('status')->pluck('c', 'status');

        return view('pages.SkLetters.index', [
            'view'       => $view,
            'activities' => $view === 'activity' ? $this->activityLog($request) : null,
            'canManage' => $canManage,
            'canCreate' => $canManage,
            'sktypes'   => Sktype::orderBy('sk_name')->pluck('sk_name', 'id'),
            'companies' => Company::orderBy('name')->pluck('name', 'id'),
            'stats'     => [
                'draft'    => (int) (($counts['Draft'] ?? 0) + ($counts['Revision'] ?? 0)),
                'waiting'  => (int) ($counts['Pending'] ?? 0),
                'approved' => (int) ($counts[SkLetter::FINAL_STATUS] ?? 0),
                'my_turn'  => $me ? SkLetter::myTurnQuery($me)->count() : 0,
            ],
        ]);
    }

    /** Aktivitas alur SK (log_name "SkLetter"). Label untuk filter & tampilan. */
    public const ACTIVITY_EVENTS = [
        'submitted'     => 'Diajukan',
        'step_approved' => 'Disetujui approver',
        'approved'      => 'Sah (disetujui semua)',
        'apply_failed'  => 'Gagal diterapkan ke karyawan',
        'returned'      => 'Dikembalikan',
        'cancelled'     => 'Dibatalkan',
    ];

    /**
     * Riwayat aktivitas seluruh SK (ManageSkLetters).
     * Hanya event alur; perubahan data mentah SK (created/updated) tidak ditampilkan.
     */
    private function activityLog(Request $request)
    {
        $event = $request->query('event');

        return \Spatie\Activitylog\Models\Activity::query()
            ->where('log_name', 'SkLetter')
            ->where('subject_type', SkLetter::class)
            ->whereIn('event', array_keys(self::ACTIVITY_EVENTS))
            ->when($event && array_key_exists($event, self::ACTIVITY_EVENTS), fn($q) => $q->where('event', $event))
            ->when($request->filled('q'), function ($q) use ($request) {
                $t = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $request->query('q')) . '%';
                $q->where('description', 'like', $t);
            })
            ->when($request->filled('company'), fn($q) => $q->whereIn('subject_id', SkLetter::where('company_id', $request->query('company'))->select('id')))
            ->when($request->filled('from'), fn($q) => $q->whereDate('created_at', '>=', $request->query('from')))
            ->when($request->filled('until'), fn($q) => $q->whereDate('created_at', '<=', $request->query('until')))
            ->with(['subject:id,sk_number,title', 'causer.employee:id,employee_name'])
            ->latest()->latest('id')
            ->paginate(30)->withQueryString();
    }

    public function getSkLetters(Request $request)
    {
        $canManage = $this->canManage();
        $me = $this->me();

        // Approver yang sedang mendapat giliran (putaran sekarang)
        $current = fn($col) => fn($q) => $q->from('sk_letter_approvals as ca')
            ->when($col === 'name', fn($w) => $w->join('employees_tables as ce', 'ce.id', '=', 'ca.employee_id'))
            ->whereColumn('ca.sk_letter_id', 'sk_letters.id')->whereColumn('ca.round', 'sk_letters.round')
            ->where('ca.status', 'pending')->orderBy('ca.sequence')->limit(1)
            ->select($col === 'name' ? 'ce.employee_name' : 'ca.employee_id');

        $query = SkLetter::query()
            ->leftJoin('sk_type as st', 'st.id', '=', 'sk_letters.sk_type_id')
            ->leftJoin('company_tables as c', 'c.id', '=', 'sk_letters.company_id')
            ->select([
                'sk_letters.id', 'sk_letters.sk_number', 'sk_letters.title', 'sk_letters.status', 'sk_letters.effective_date',
                'sk_letters.inactive_date', 'sk_letters.round', 'sk_letters.returned_at', 'sk_letters.created_at',
                'st.sk_name', 'st.nickname as sk_nickname', 'c.name as company_name',
            ])
            ->selectSub($current('name'), 'current_approver_name')
            ->selectSub($current('id'), 'current_approver_id')
            ->selectSub(fn($q) => $q->from('sk_letter_approvals as aa')->whereColumn('aa.sk_letter_id', 'sk_letters.id')
                ->whereColumn('aa.round', 'sk_letters.round')->where('aa.status', 'approved')->selectRaw('COUNT(*)'), 'approved_count')
            ->selectSub(fn($q) => $q->from('sk_letter_approvals as ta')->whereColumn('ta.sk_letter_id', 'sk_letters.id')
                ->whereColumn('ta.round', 'sk_letters.round')->selectRaw('COUNT(*)'), 'step_count')
            ->selectSub(fn($q) => $q->from('sk_letter_employees')->whereColumn('sk_letter_id', 'sk_letters.id')->selectRaw('COUNT(*)'), 'employee_count')
            ->selectSub(fn($q) => $q->from('sk_letter_employees as se')->join('employees_tables as e', 'e.id', '=', 'se.employee_id')
                ->whereColumn('se.sk_letter_id', 'sk_letters.id')->selectRaw("GROUP_CONCAT(e.employee_name ORDER BY e.employee_name SEPARATOR ', ')"), 'employee_names');

        if (!$canManage) {
            abort_unless($me, 403);
            $query->whereExists(fn($q) => $q->from('sk_letter_approvals as ma')->whereColumn('ma.sk_letter_id', 'sk_letters.id')->where('ma.employee_id', $me->id));
        }

        $like = fn($k) => '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $k) . '%';
        $query->when($request->filled('filter_company'), fn($q) => $q->where('sk_letters.company_id', $request->filter_company))
            ->when($request->filled('filter_sk_type'), fn($q) => $q->where('sk_letters.sk_type_id', $request->filter_sk_type))
            ->when($request->filled('filter_status'), function ($q) use ($request) {
                match ($request->filter_status) {
                    'waiting' => $q->where('sk_letters.status', 'Pending'),
                    'draft'   => $q->whereIn('sk_letters.status', SkLetter::EDITABLE),
                    default   => $q->where('sk_letters.status', $request->filter_status),
                };
            })
            ->when($request->filter_status !== 'Cancelled', fn($q) => $q->where('sk_letters.status', '!=', 'Cancelled'))
            ->when($request->filled('filter_effective_date_start'), fn($q) => $q->whereDate('sk_letters.effective_date', '>=', $request->filter_effective_date_start))
            ->when($request->filled('filter_effective_date_end'), fn($q) => $q->whereDate('sk_letters.effective_date', '<=', $request->filter_effective_date_end))
            ->when($request->boolean('my_turn') && $me, fn($q) => $q->whereIn('sk_letters.id', SkLetter::myTurnQuery($me)->select('id')));

        $fmt = fn($d) => $d ? Carbon::parse($d)->locale('id')->translatedFormat('d M Y') : null;

        return DataTables::of($query)
            ->filterColumn('sk_number', fn($q, $k) => $q->where(fn($w) => $w->where('sk_letters.sk_number', 'like', $like($k))
                ->orWhere('sk_letters.title', 'like', $like($k))
                ->orWhereExists(fn($e) => $e->from('sk_letter_employees as se2')->join('employees_tables as e2', 'e2.id', '=', 'se2.employee_id')
                    ->whereColumn('se2.sk_letter_id', 'sk_letters.id')->where('e2.employee_name', 'like', $like($k)))))
            ->orderColumn('effective_date', 'sk_letters.effective_date $1')
            ->addColumn('status_label', fn($row) => $row->status === 'Pending' && $row->current_approver_name
                ? 'Menunggu ' . $row->current_approver_name
                : (SkLetter::STATUS_LABELS[$row->status] ?? $row->status))
            ->addColumn('progress', fn($row) => $row->status === 'Pending' && $row->step_count ? "{$row->approved_count} dari {$row->step_count} menyetujui" : null)
            ->addColumn('my_turn', fn($row) => $me && $row->status === 'Pending' && $row->current_approver_id === $me->id)
            ->addColumn('effective_label', fn($row) => $fmt($row->effective_date))
            ->addColumn('inactive_label', fn($row) => $fmt($row->inactive_date))
            ->addColumn('show_url', fn($row) => route('SkLetters.show', $row->id))
            ->addColumn('pdf_url', fn($row) => route('SkLetters.pdf', $row->id))
            ->make(true);
    }

    /** Data pilihan untuk form buat & edit SK. */
    private function formData(): array
    {
        $people = DB::table('employees_tables as e')
            ->leftJoin('position_tables as p', 'p.id', '=', 'e.position_id')
            ->where('e.status', 'Active')->whereNull('e.deleted_at')
            // Yang mengajukan tidak boleh menjadi approver
            ->when($this->me(), fn($q) => $q->where('e.id', '!=', $this->me()->id))
            ->orderBy('e.employee_name')
            ->get(['e.id', 'e.employee_name', 'e.employee_pengenal', 'p.name as position']);

        return [
            'sktypes'     => Sktype::orderBy('sk_name')->get(['id', 'sk_name', 'nickname', 'categories', 'affects_salary', 'affects_position', 'affects_status', 'generates_contract']),
            'companies'   => Company::orderBy('name')->pluck('name', 'id'),
            'employees'   => Employee::query()
                ->whereIn('status', ['Active', 'Pending', 'Mutation', 'On Leave'])
                ->with(['grading:id,grading_name', 'group:id,group_name'])
                ->orderBy('employee_name')
                ->get(['id', 'employee_name', 'employee_pengenal', 'status_employee', 'position_id', 'department_id', 'store_id', 'grading_id', 'group_id']),
            'approvers'   => $people,
            'positions'   => Position::orderBy('name')->get(['id', 'name']),
            'departments' => Departments::orderBy('department_name')->get(['id', 'department_name']),
            'stores'      => Stores::orderBy('name')->get(['id', 'name']),
            'gradings'    => Grading::orderBy('level')->get(['id', 'grading_name']),
            'groups'      => Groups::orderBy('group_name')->get(['id', 'group_name']),
            'empTypes'    => ['PKWT', 'PKWTT', 'On Job Training', 'DW'],
        ];
    }

    public function create()
    {
        abort_unless($this->canManage(), 403);
        return view('pages.SkLetters.create', $this->formData() + ['skLetter' => null]);
    }

    /** Nominal diketik dengan titik ribuan (5.000.000) → angka. */
    private function normalizeMoney(Request $request): void
    {
        $request->merge([
            'employees' => collect($request->employees)->map(function ($employee) {
                foreach (['basic_salary', 'positional_allowance', 'daily_rate'] as $field) {
                    $employee[$field] = isset($employee[$field]) && $employee[$field] !== ''
                        ? str_replace(['.', ' '], '', $employee[$field])
                        : null;
                }
                return $employee;
            })->values()->toArray(),
        ]);
    }

    private function validated(Request $request): array
    {
        $this->normalizeMoney($request);

        $data = $request->validate([
            'sk_type_id'      => 'required|exists:sk_type,id',
            'title'           => 'required|string|max:255',
            'company_id'      => 'required|exists:company_tables,id',
            'approvers'       => 'required|array|min:1|max:' . SkLetter::MAX_APPROVERS,
            'approvers.*'     => ['distinct', Rule::exists('employees_tables', 'id')->where('status', 'Active')->whereNull('deleted_at')],
            'effective_date'  => 'required|date',
            'inactive_date'   => 'nullable|date|after:effective_date',
            'location'        => 'nullable|string|max:255',
            // Isi SK dari TinyMCE berupa HTML: batas di sini untuk ukuran HTML, batas teks dicek di richText()
            'menetapkan_text' => 'nullable|string|max:50000',
            'notes'           => 'nullable|string|max:2000',

            'employees'                        => 'required|array|min:1|max:100',
            'employees.*.employee_id'          => 'required|distinct|exists:employees_tables,id',
            'employees.*.new_position_id'      => 'nullable|exists:position_tables,id',
            'employees.*.new_department_id'    => 'nullable|exists:departments_tables,id',
            'employees.*.new_store_id'         => 'nullable|exists:stores_tables,id',
            'employees.*.new_grading_id'       => 'nullable|exists:grading,id',
            'employees.*.new_group_id'         => 'nullable|exists:groups_tables,id',
            'employees.*.new_status_employee'  => 'nullable|in:PKWT,PKWTT,On Job Training,DW',
            'employees.*.basic_salary'         => 'nullable|numeric|min:0|max:9999999999',
            'employees.*.positional_allowance' => 'nullable|numeric|min:0|max:9999999999',
            'employees.*.daily_rate'           => 'nullable|numeric|min:0|max:9999999999',
            'employees.*.notes'                => 'nullable|string|max:1000',

            'menimbang'   => 'nullable|array|max:30',
            'menimbang.*' => 'nullable|string|max:20000',
            'mengingat'   => 'nullable|array|max:30',
            'mengingat.*' => 'nullable|string|max:20000',
            'keputusan'   => 'nullable|array|max:30',
            'keputusan.*' => 'nullable|string|max:40000',
        ], [
            'employees.required'               => 'Tambahkan minimal satu karyawan.',
            'employees.*.employee_id.distinct' => 'Karyawan yang sama dipilih lebih dari sekali.',
            'approvers.required'               => 'Pilih minimal satu approver.',
            'approvers.max'                    => 'Maksimal ' . SkLetter::MAX_APPROVERS . ' approver.',
            'approvers.*.distinct'             => 'Approver tidak boleh dipilih dua kali.',
            'approvers.*.exists'               => 'Approver harus karyawan aktif.',
            'inactive_date.after'              => 'Tanggal berakhir harus setelah tanggal berlaku.',
            'title.required'                   => 'Judul SK wajib diisi.',
            'effective_date.required'          => 'Tanggal berlaku wajib diisi.',
            'menetapkan_text.max'              => 'Isi menetapkan terlalu panjang.',
            'menimbang.*.max'                  => 'Menimbang nomor :position terlalu panjang.',
            'mengingat.*.max'                  => 'Mengingat nomor :position terlalu panjang.',
            'keputusan.*.max'                  => 'Keputusan nomor :position terlalu panjang.',
        ]);

        return $this->richText($data);
    }

    /** Batas jumlah karakter teks (tanpa tag) per isian SK. */
    private const TEXT_LIMITS = ['menetapkan_text' => 5000, 'menimbang' => 1000, 'mengingat' => 1000, 'keputusan' => 2000];

    /**
     * Menimbang, mengingat, menetapkan, dan keputusan diisi lewat TinyMCE. HTML dibersihkan (App\Support\RichText)
     * sebelum disimpan, baris yang isinya kosong (mis. hanya <p>&nbsp;</p>) dibuang, lalu panjang teksnya dicek.
     */
    private function richText(array $data): array
    {
        $labels = ['menetapkan_text' => 'Menetapkan', 'menimbang' => 'Menimbang', 'mengingat' => 'Mengingat', 'keputusan' => 'Keputusan'];
        $errors = [];

        $html = RichText::sanitize($data['menetapkan_text'] ?? null);
        $data['menetapkan_text'] = RichText::plain($html) === '' ? null : $html;
        if (mb_strlen(RichText::plain($html)) > self::TEXT_LIMITS['menetapkan_text']) {
            $errors['menetapkan_text'] = 'Menetapkan maksimal ' . number_format(self::TEXT_LIMITS['menetapkan_text'], 0, ',', '.') . ' karakter.';
        }

        foreach (['menimbang', 'mengingat', 'keputusan'] as $key) {
            $items = [];
            foreach ((array) ($data[$key] ?? []) as $i => $value) {
                $html = RichText::sanitize($value);
                $text = RichText::plain($html);
                if ($text === '') continue;
                if (mb_strlen($text) > self::TEXT_LIMITS[$key]) {
                    $errors["{$key}." . count($items)] = "{$labels[$key]} nomor " . (count($items) + 1) . ' maksimal '
                        . number_format(self::TEXT_LIMITS[$key], 0, ',', '.') . ' karakter.';
                }
                $items[] = $html;
            }
            $data[$key] = $items;
        }

        if ($errors) throw ValidationException::withMessages($errors);
        return $data;
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->canManage(), 403);
        // Isi request (termasuk gaji) sengaja tidak ditulis ke log: datanya sensitif
        $validated = $this->validated($request);

        try {
            $skLetter = $this->service->store($validated);
        } catch (\Throwable $e) {
            Log::error('SK Letter store gagal', ['user_id' => auth()->id(), 'message' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);
            return back()->with('error', 'SK gagal dibuat. Silakan coba lagi.')->withInput();
        }

        return redirect()->route('SkLetters.show', $skLetter)
            ->with('success', "SK {$skLetter->sk_number} dibuat sebagai Draft. Periksa lalu ajukan untuk persetujuan.");
    }

    public function show(SkLetter $skletter)
    {
        $this->authorizeView($skletter);

        $skletter->load([
            'sktype', 'company', 'approver1', 'menimbang', 'mengingat', 'keputusan', 'contracts', 'approvals.employee',
            'employees' => fn($q) => $q->orderBy('employee_name'),
        ]);
        $names = fn(string $table, string $col, string $label) => DB::table($table)->pluck($label, $col);
        $me = $this->me();
        $canSubmit = $this->canManage() && $this->canSubmitSk();

        return view('pages.SkLetters.show', [
            'skletter'    => $skletter,
            'canManage'   => $this->canManage(),
            'canEdit'     => $canSubmit && $skletter->isEditable(),
            'canSubmit'   => $canSubmit && $skletter->isEditable(),
            'canCancel'   => $canSubmit && !in_array($skletter->status, [SkLetter::FINAL_STATUS, 'Cancelled'], true),
            'myTurn'      => $me && $skletter->currentApproverId() === $me->id,
            // Langkah per putaran (terbaru dulu) untuk panel persetujuan & riwayat putaran sebelumnya
            'rounds'      => $skletter->approvals->toBase()->sortBy('sequence')->groupBy('round')->sortKeysDesc(),
            'planned'     => Employee::whereIn('id', $skletter->approver_ids ?? [])->pluck('employee_name', 'id'),
            'returnedBy'  => $skletter->returned_by ? Employee::find($skletter->returned_by)?->employee_name : null,
            'positions'   => $names('position_tables', 'id', 'name'),
            'departments' => $names('departments_tables', 'id', 'department_name'),
            'stores'      => $names('stores_tables', 'id', 'name'),
            'gradings'    => $names('grading', 'id', 'grading_name'),
            'groups'      => $names('groups_tables', 'id', 'group_name'),
            'activities'  => \Spatie\Activitylog\Models\Activity::where('subject_type', SkLetter::class)->where('subject_id', $skletter->id)
                ->latest()->limit(30)->get(['description', 'created_at']),
        ]);
    }

    /** Permission SubmitSkLetters, dan hanya selama SK masih Draft atau dikembalikan. */
    private function canEdit(SkLetter $skletter): bool
    {
        return $skletter->isEditable() && $this->canManage() && $this->canSubmitSk();
    }

    // Nama parameter harus sama dengan route ({skletter}) supaya route model binding jalan
    public function edit(SkLetter $skletter)
    {
        if (!$this->canEdit($skletter)) {
            return redirect()->route('SkLetters.show', $skletter)
                ->with('error', 'Mengubah SK butuh permission SubmitSkLetters, dan hanya selama SK masih Draft atau dikembalikan.');
        }

        $skletter->load(['employees', 'menimbang', 'mengingat', 'keputusan']);

        return view('pages.SkLetters.edit', ['skLetter' => $skletter] + $this->formData());
    }

    public function update(Request $request, SkLetter $skletter): RedirectResponse
    {
        if (!$this->canEdit($skletter)) {
            return redirect()->route('SkLetters.show', $skletter)
                ->with('error', 'Mengubah SK butuh permission SubmitSkLetters, dan hanya selama SK masih Draft atau dikembalikan.');
        }

        $validated = $this->validated($request);

        try {
            $this->service->update($skletter, $validated);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('SK Letter update gagal', ['sk_letter_id' => $skletter->id, 'message' => $e->getMessage(), 'line' => $e->getLine()]);
            return back()->with('error', 'SK gagal disimpan. Silakan coba lagi.')->withInput();
        }

        return redirect()->route('SkLetters.show', $skletter)->with('success', 'Perubahan SK disimpan.'
            . ($skletter->fresh()->status === 'Revision' ? ' Ajukan ulang supaya persetujuan dimulai lagi dari approver pertama.' : ''));
    }

    public function submit(SkLetter $skletter): RedirectResponse
    {
        abort_unless($this->canManage() && $this->canSubmitSk() && $this->me(), 403, 'Mengajukan SK butuh permission SubmitSkLetters.');
        $sk = $this->service->submit($skletter, $this->me());

        return redirect()->route('SkLetters.show', $skletter)
            ->with('success', trim('SK diajukan. ' . $sk->status_label . '. ' . $this->service->lastMailNotice()));
    }

    public function approve(Request $request, SkLetter $skletter): RedirectResponse
    {
        abort_unless($this->me(), 403);
        $data = $request->validate(['note' => 'nullable|string|max:1000']);
        $sk = $this->service->approve($skletter, $this->me(), $data['note'] ?? null);

        $message = $sk->isFinal()
            ? 'Semua approver sudah menyetujui, SK sah. ' . ($sk->effective_date->isFuture()
                ? 'Perubahan jabatan dan penempatan diterapkan otomatis pada ' . $sk->effective_date->locale('id')->translatedFormat('d F Y') . '.'
                : 'Perubahan sudah diterapkan ke data karyawan.')
            : trim('Disetujui. ' . $sk->status_label . '. ' . $this->service->lastMailNotice());

        return redirect()->route('SkLetters.show', $skletter)->with('success', $message);
    }

    public function returnDraft(Request $request, SkLetter $skletter): RedirectResponse
    {
        abort_unless($this->me(), 403);
        $data = $request->validate(['note' => 'required|string|min:5|max:1000'], [
            'note.required' => 'Tulis alasan pengembalian.',
            'note.min'      => 'Alasan terlalu singkat.',
        ]);
        $this->service->returnToDraft($skletter, $this->me(), $data['note']);

        return redirect()->route('SkLetters.show', $skletter)->with('success', 'SK dikembalikan ke HR untuk diperbaiki.');
    }

    public function cancel(SkLetter $skletter): RedirectResponse
    {
        abort_unless($this->canManage() && $this->canSubmitSk(), 403, 'Membatalkan SK butuh permission SubmitSkLetters.');
        $this->service->cancel($skletter, $this->me());

        return redirect()->route('SkLetters.show', $skletter)->with('success', 'SK dibatalkan.');
    }

    /**
     * PDF SK: satu salinan per karyawan (gaji bersifat pribadi), masing-masing mulai di halaman baru.
     * Tanda tangan: pengaju (HR) lalu approver berurutan; selama belum sah ada watermark DRAFT.
     */
    public function viewPdf(SkLetter $skLetter)
    {
        $this->authorizeView($skLetter);

        $skLetter->load(['sktype', 'company', 'approver1', 'menimbang', 'mengingat', 'keputusan', 'employees', 'approvals.employee']);

        // Tanda tangan dari S3 disisipkan sebagai data URI (dompdf tidak membaca S3 / URL berlogin)
        $image = function (?string $path): ?string {
            if (!$path) return null;
            try {
                return Storage::disk('s3')->exists($path) ? 'data:image/png;base64,' . base64_encode(Storage::disk('s3')->get($path)) : null;
            } catch (\Throwable $e) {
                return null;
            }
        };
        $titleOf = fn(?Employee $e) => $e ? ($e->primaryPosition()->value('position_tables.name') ?? Position::find($e->position_id)?->name) : null;

        // Penanda tangan: pengaju, lalu langkah putaran terakhir; kalau belum pernah diajukan / dikembalikan, urutan rencana
        $submitted = $skLetter->round > 0 && !$skLetter->isEditable() && $skLetter->approver_1;
        $signers = collect();
        if ($submitted) {
            $signers->push(['role' => 'Diajukan oleh', 'name' => $skLetter->approver1?->employee_name ?? '-', 'title' => $titleOf($skLetter->approver1),
                'done' => true, 'at' => $skLetter->approver_1_at, 'signature' => $image($skLetter->approver_1_signature)]);
            foreach ($skLetter->approvals->where('round', $skLetter->round)->sortBy('sequence') as $step) {
                $done = $step->status === 'approved';
                $signers->push(['role' => 'Disetujui oleh', 'name' => $step->employee?->employee_name ?? '-', 'title' => $titleOf($step->employee),
                    'done' => $done, 'at' => $step->acted_at, 'signature' => $done ? $image($step->signature_path) : null]);
            }
        } else {
            $planned = Employee::whereIn('id', $skLetter->approver_ids ?? [])->get()->keyBy('id');
            foreach ($skLetter->approver_ids ?? [] as $id) {
                $e = $planned[$id] ?? null;
                $signers->push(['role' => 'Disetujui oleh', 'name' => $e?->employee_name ?? '-', 'title' => $titleOf($e), 'done' => false, 'at' => null, 'signature' => null]);
            }
        }

        // Gaji sebelum SK (pembanding "sebelumnya"), hanya untuk jenis SK yang mengubah gaji
        $previousPay = [];
        if ($skLetter->sktype?->affects_salary && $skLetter->effective_date) {
            foreach ($skLetter->employees as $e) {
                $previousPay[$e->id] = EmployeeSalary::where('employee_id', $e->id)
                    ->whereDate('effective_date', '<', $skLetter->effective_date->toDateString())
                    ->orderByDesc('effective_date')->first(['basic_salary', 'position_allowance', 'daily_rate']);
            }
        }

        $names = [
            'positions'   => DB::table('position_tables')->pluck('name', 'id'),
            'departments' => DB::table('departments_tables')->pluck('department_name', 'id'),
            'stores'      => DB::table('stores_tables')->pluck('name', 'id'),
            'gradings'    => DB::table('grading')->pluck('grading_name', 'id'),
            'groups'      => DB::table('groups_tables')->pluck('group_name', 'id'),
        ];
        $logo = $skLetter->company?->foto && is_file(public_path('storage/' . $skLetter->company->foto)) ? public_path('storage/' . $skLetter->company->foto) : null;

        $pdf = Pdf::loadView('pages.SkLetters.pdf', compact('skLetter', 'signers', 'names', 'previousPay', 'logo'))
            ->setPaper('a4', 'portrait');

        return $pdf->stream(($skLetter->isFinal() ? '' : 'DRAFT-') . 'SK-' . str_replace('/', '-', $skLetter->sk_number) . '.pdf');
    }
}
