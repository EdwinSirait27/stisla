<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Departments;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Sop;
use App\Models\SopApproval;
use App\Models\SopAttachment;
use App\Models\SopCategory;
use App\Models\SopChangeRequest;
use App\Models\SopDistribution;
use App\Models\SopScope;
use App\Models\SopVersion;
use App\Models\Stores;
use App\Services\SopAccess;
use App\Services\SopDistributionService;
use App\Services\SopScopeResolver;
use App\Services\SopService;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Modul SOP (web). Hak akses: App\Services\SopAccess.
 *
 * Halaman:
 * - index  : SOP untuk saya, perlu persetujuan saya, sedang dikerjakan, pustaka (ViewSop), usulan (ManageSop)
 * - show   : kelola satu SOP (versi, approval, terbit, distribusi ringkas, riwayat)
 * - read   : pembaca terproteksi untuk karyawan + konfirmasi sudah membaca
 * - create / edit : form SOP dan versinya
 */
class SopController extends Controller
{
    private const TABS = ['mine', 'approval', 'work', 'all', 'changes'];
    /** Event dari pembaca terproteksi yang dicatat ke activity log. */
    private const SECURITY_EVENTS = ['screenshot_key', 'print', 'devtools', 'copy', 'save', 'hidden'];

    public function __construct(private SopService $service, private SopDistributionService $distribution, private SopScopeResolver $resolver)
    {
    }

    // ── Daftar ───────────────────────────────────────────────────────────

    /** Aktivitas SOP (log_name "sop"). Label untuk filter & tampilan; "security" = semua event security_*. */
    public const ACTIVITY_EVENTS = [
        'created'              => 'SOP dibuat',
        'revision_created'     => 'Draf revisi dibuat',
        'submitted'            => 'Diajukan',
        'resubmitted'          => 'Diajukan ulang',
        'step_approved'        => 'Disetujui approver',
        'approved'             => 'Disetujui semua',
        'returned'             => 'Dikembalikan',
        'cancelled'            => 'Dibatalkan',
        'published'            => 'Diterbitkan',
        'obsoleted'            => 'Dicabut',
        'distribution_added'   => 'Penerima ditambah',
        'distribution_removed' => 'Penerima dihapus',
        'distribution_synced'  => 'Distribusi disinkronkan',
        'change_requested'     => 'Usulan perubahan masuk',
        'change_reviewed'      => 'Usulan perubahan ditinjau',
        'downloaded'           => 'File diunduh',
        'security'             => 'Peringatan keamanan',
    ];

    /** Riwayat aktivitas seluruh SOP (ManageSop), terbaru dulu. */
    private function activityLog(Request $request)
    {
        $event = $request->query('event');
        $t = '%' . str_replace(['%', '_'], ['\\%', '\\_'], trim((string) $request->query('q'))) . '%';

        return \Spatie\Activitylog\Models\Activity::query()
            ->where('log_name', 'sop')
            ->where('subject_type', Sop::class)
            ->when($event === 'security', fn($q) => $q->where('event', 'like', 'security\\_%'))
            ->when($event && $event !== 'security' && array_key_exists($event, self::ACTIVITY_EVENTS), fn($q) => $q->where('event', $event))
            ->when($request->filled('q'), fn($q) => $q->where(fn($w) => $w->where('description', 'like', $t)
                ->orWhereIn('subject_id', Sop::where('code', 'like', $t)->orWhere('title', 'like', $t)->select('id'))))
            ->when($request->filled('category'), fn($q) => $q->whereIn('subject_id', Sop::where('sop_category_id', $request->query('category'))->select('id')))
            ->when($request->filled('from'), fn($q) => $q->whereDate('created_at', '>=', $request->query('from')))
            ->when($request->filled('until'), fn($q) => $q->whereDate('created_at', '<=', $request->query('until')))
            ->with(['subject:id,code,title', 'causer.employee:id,employee_name'])
            ->latest()->latest('id')
            ->paginate(30)->withQueryString();
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $me = $user->employee;
        $viewAll = SopAccess::viewAll($user);
        $canCreate = SopAccess::create($user);
        $manage = SopAccess::manage($user);

        $hasApprovals = $me && SopApproval::where('employee_id', $me->id)->exists();
        $tabs = ['mine'];
        if ($hasApprovals) $tabs[] = 'approval';
        if ($canCreate) $tabs[] = 'work';
        if ($viewAll) $tabs[] = 'all';
        if ($manage) array_push($tabs, 'changes', 'activity');
        $tab = in_array($request->query('tab'), $tabs, true) ? $request->query('tab') : ($viewAll && !$request->has('tab') ? 'all' : 'mine');

        $mineBase = fn() => SopDistribution::query()->active()->where('employee_id', $me?->id ?? '-')
            ->whereHas('version', fn($q) => $q->where('status', 'published')->whereHas('sop', fn($s) => $s->where('status', 'active')));
        $approvalBase = fn() => SopVersion::where('status', 'pending')
            ->whereHas('approvals', fn($q) => $q->where('employee_id', $me?->id ?? '-')->where('status', 'pending'));
        $workBase = fn() => SopVersion::whereIn('status', SopVersion::OPEN)
            ->when(!$manage, fn($q) => $q->where(fn($w) => $w->where('created_by', $user->id)
                ->orWhereHas('sop', fn($s) => $s->where('created_by', $user->id)->orWhere('owner_employee_id', $me?->id ?? '-'))));

        $counts = [
            'mine_open'    => $mineBase()->whereNull('acknowledged_at')->count(),
            'mine_overdue' => $mineBase()->whereNull('acknowledged_at')->where('due_at', '<', today())->count(),
            'mine_total'   => $mineBase()->count(),
            'approval'     => $hasApprovals ? $approvalBase()->count() : 0,
            'work'         => $canCreate ? $workBase()->count() : 0,
            'work_revision'=> $canCreate ? $workBase()->where('status', 'revision')->count() : 0,
            'changes'      => $manage ? SopChangeRequest::where('status', 'open')->count() : 0,
        ];

        $overall = null;
        if ($viewAll) {
            $overall = [
                'active'     => Sop::where('status', 'active')->count(),
                'pending'    => SopVersion::where('status', 'pending')->count(),
                'approved'   => SopVersion::where('status', 'approved')->count(),
                'review_due' => Sop::where('status', 'active')->whereNotNull('next_review_at')->where('next_review_at', '<=', today())->count(),
                'overdue'    => SopDistribution::active()->whereNull('acknowledged_at')->where('due_at', '<', today())
                    ->whereHas('version', fn($q) => $q->where('status', 'published'))->count(),
            ];
        }

        $q = trim((string) $request->query('q'));
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
        $sopSearch = fn($s) => $s->where(fn($w) => $w->where('code', 'like', $like)->orWhere('title', 'like', $like));
        $status = $request->query('status');
        $list = null;

        if ($tab === 'mine') {
            $list = $mineBase()->with(['version.sop.category', 'version.sop.ownerDepartment'])
                ->when($q !== '', fn($x) => $x->whereHas('version.sop', $sopSearch))
                ->when($status === 'open', fn($x) => $x->whereNull('acknowledged_at'))
                ->when($status === 'done', fn($x) => $x->whereNotNull('acknowledged_at'))
                ->orderByRaw('acknowledged_at IS NOT NULL')->orderByRaw('due_at IS NULL')->orderBy('due_at')->orderByDesc('distributed_at')
                ->paginate(20)->withQueryString();
        } elseif ($tab === 'approval' || $tab === 'work') {
            $base = $tab === 'approval' ? $approvalBase() : $workBase();
            $list = $base->with(['sop.category', 'creator.employee', 'approvals.employee:id,employee_name'])
                ->when($q !== '', fn($x) => $x->whereHas('sop', $sopSearch))
                ->when($tab === 'work' && isset(SopVersion::STATUS_LABELS[$status]), fn($x) => $x->where('status', $status))
                ->orderByRaw("FIELD(status, 'revision', 'approved', 'pending', 'draft')")->orderByDesc('updated_at')
                ->paginate(20)->withQueryString();
        } elseif ($tab === 'all') {
            $list = Sop::with(['category', 'ownerDepartment', 'currentVersion', 'openVersion'])
                ->when($q !== '', $sopSearch)
                ->when($request->filled('category'), fn($x) => $x->where('sop_category_id', $request->query('category')))
                ->when($request->filled('department'), fn($x) => $x->where('owner_department_id', $request->query('department')))
                ->when(in_array($status, ['draft', 'active', 'obsolete'], true), fn($x) => $x->where('status', $status))
                ->when($status === 'review_due', fn($x) => $x->where('status', 'active')->whereNotNull('next_review_at')->where('next_review_at', '<=', today()))
                ->when($status === 'in_approval', fn($x) => $x->whereHas('versions', fn($v) => $v->whereIn('status', ['pending', 'approved'])))
                ->orderByRaw("FIELD(status, 'active', 'draft', 'obsolete')")->orderBy('code')
                ->paginate(25)->withQueryString();
        } elseif ($tab === 'activity') {
            $list = $this->activityLog($request);
        } elseif ($tab === 'changes') {
            $list = SopChangeRequest::with(['sop', 'proposer:id,employee_name', 'reviewer.employee'])
                ->when(in_array($status, array_keys(SopChangeRequest::STATUS_LABELS), true), fn($x) => $x->where('status', $status), fn($x) => $x->where('status', 'open'))
                ->when($q !== '', fn($x) => $x->where(fn($w) => $w->where('title', 'like', $like)->orWhere('reason', 'like', $like)))
                ->latest()->paginate(20)->withQueryString();
        }

        // Konfirmasi baca per versi berlaku (pustaka)
        $ack = [];
        if ($tab === 'all' && $list) {
            $versionIds = $list->pluck('current_version_id')->filter()->values();
            $ack = DB::table('sop_distributions')->whereIn('sop_version_id', $versionIds)->whereNull('removed_at')
                ->groupBy('sop_version_id')->select('sop_version_id')
                ->selectRaw('COUNT(*) AS total')->selectRaw('SUM(acknowledged_at IS NOT NULL) AS done')
                ->selectRaw('SUM(acknowledged_at IS NULL AND due_at < ?) AS overdue', [today()->toDateString()])
                ->get()->keyBy('sop_version_id')->all();
        }

        return view('pages.Sop.index', compact('tab', 'tabs', 'counts', 'overall', 'list', 'ack', 'status', 'me', 'manage', 'viewAll', 'canCreate') + [
            'categories'  => in_array($tab, ['all', 'activity'], true) ? SopCategory::orderBy('name')->get(['id', 'name', 'prefix']) : collect(),
            'departments' => $tab === 'all' ? Departments::orderBy('department_name')->pluck('department_name', 'id') : collect(),
            'sopOptions'  => $tab === 'mine' ? Sop::where('status', 'active')->orderBy('code')->get(['id', 'code', 'title']) : collect(),
        ]);
    }

    // ── Form ─────────────────────────────────────────────────────────────

    public function create(Request $request)
    {
        abort_unless(SopAccess::create($request->user()), 403);

        return view('pages.Sop.create', $this->formData($request, null, null));
    }

    public function store(Request $request)
    {
        abort_unless(SopAccess::create($request->user()), 403);
        $data = $this->validated($request, null);
        $version = $this->service->create($data, $request->user());

        return $this->afterSave($request, $version, 'SOP ' . $version->sop->code . ' disimpan sebagai draf.');
    }

    public function edit(Request $request, Sop $sop, SopVersion $version)
    {
        $this->belongs($sop, $version);
        abort_unless(SopAccess::editVersion($version, $request->user()), 403, 'Versi ini tidak bisa Anda ubah.');

        return view('pages.Sop.edit', $this->formData($request, $sop, $version));
    }

    public function update(Request $request, Sop $sop, SopVersion $version)
    {
        $this->belongs($sop, $version);
        abort_unless(SopAccess::editVersion($version, $request->user()), 403, 'Versi ini tidak bisa Anda ubah.');
        $data = $this->validated($request, $version);
        $this->service->saveVersion($version, $data, $request->user());

        return $this->afterSave($request, $version, 'Perubahan disimpan.');
    }

    private function afterSave(Request $request, SopVersion $version, string $message)
    {
        if ($request->input('action') === 'submit') {
            try {
                $this->service->submit($version->refresh(), $request->user());
            } catch (ValidationException $e) {
                // Tersimpan sebagai draf, tapi belum lengkap untuk diajukan: kembali ke form dengan alasannya
                return redirect()->route('sop.edit', [$version->sop_id, $version->id])
                    ->with('warning', $message . ' Belum bisa diajukan, lengkapi dulu yang ditandai.')
                    ->withErrors($e->errors());
            }
            return redirect()->route('sop.show', [$version->sop_id, 'versi' => $version->id])
                ->with('success', 'SOP diajukan ke approver pertama.');
        }

        return redirect()->route('sop.edit', [$version->sop_id, $version->id])->with('success', $message);
    }

    private function formData(Request $request, ?Sop $sop, ?SopVersion $version): array
    {
        $user = $request->user();
        $people = $this->people();

        return [
            'sop'         => $sop?->load('references'),
            'version'     => $version?->load(['scopes', 'attachments', 'approvals.employee']),
            'categories'  => SopCategory::where('is_active', true)->orWhere('id', $sop?->sop_category_id ?? '-')->orderBy('name')->get(['id', 'name', 'prefix']),
            'companies'   => Company::orderBy('name')->pluck('name', 'id'),
            'departments' => Departments::orderBy('department_name')->pluck('department_name', 'id'),
            'stores'      => Stores::orderBy('name')->pluck('name', 'id'),
            'positions'   => Position::orderBy('name')->pluck('name', 'id'),
            'people'      => $people,
            'otherSops'   => Sop::where('id', '!=', $sop?->id ?? '-')->where('status', '!=', 'obsolete')->orderBy('code')->get(['id', 'code', 'title']),
            'meEmployeeId'=> $user->employee_id,
            'manage'      => SopAccess::manage($user),
            'returned'    => $version ? $version->approvals->where('status', 'returned')->sortByDesc('acted_at')->first() : null,
            'statuses'    => SopScope::EMPLOYEE_STATUSES,
        ];
    }

    /** Karyawan aktif untuk dipilih (PIC, approver, scope): id, nama, NIP, jabatan. */
    private function people(): array
    {
        return DB::table('employees_tables as e')
            ->leftJoin('position_tables as p', 'p.id', '=', 'e.position_id')
            ->leftJoin('departments_tables as d', 'd.id', '=', 'e.department_id')
            ->where('e.status', 'Active')->whereNull('e.deleted_at')
            ->orderBy('e.employee_name')
            ->get(['e.id', 'e.employee_name as name', 'e.employee_pengenal as nip', 'p.name as position', 'd.department_name as department'])
            ->map(fn($e) => [
                'id' => $e->id, 'name' => $e->name, 'nip' => $e->nip,
                'label' => $e->name . ($e->position ? ' - ' . $e->position : ''),
                'sub' => collect([$e->position, $e->department])->filter()->implode(', '),
            ])->all();
    }

    private function validated(Request $request, ?SopVersion $version): array
    {
        $user = $request->user();
        $isNew = $version === null;
        $active = Rule::exists('employees_tables', 'id')->where('status', 'Active');
        $ids = fn(string $table) => ['uuid', Rule::exists($table, 'id')];

        $rules = [
            'title'               => 'required|string|max:255',
            'sop_category_id'     => ['nullable', 'uuid', Rule::exists('sop_categories', 'id')],
            'company_id'          => ['nullable', ...$ids('company_tables')],
            'owner_department_id' => ['nullable', ...$ids('departments_tables')],
            'owner_employee_id'   => ['nullable', 'uuid', $active],
            'review_cycle_months' => ['nullable', 'integer', Rule::in([3, 6, 12, 24, 36])],
            'content_type'        => ['required', Rule::in(['editor', 'file'])],
            'body'                => 'nullable|string|max:2000000',
            'content_file'        => 'nullable|file|mimes:pdf,docx|max:20480',
            'change_summary'      => 'nullable|string|max:2000',
            'effective_date'      => 'nullable|date',
            'requires_ack'        => 'nullable|boolean',
            'ack_due_days'        => 'nullable|integer|min:1|max:90',
            'approvers'           => 'nullable|array|max:' . SopService::MAX_APPROVERS,
            'approvers.*'         => ['distinct', 'uuid', $active, Rule::notIn([$user->employee_id ?? '-'])],
            'scope_all'           => 'nullable|boolean',
            'scope'               => 'nullable|array',
            'exclude'             => 'nullable|array',
            'scope.company.*'     => $ids('company_tables'),
            'scope.department.*'  => $ids('departments_tables'),
            'scope.store.*'       => $ids('stores_tables'),
            'scope.position.*'    => $ids('position_tables'),
            'scope.employee.*'    => ['uuid', $active],
            'scope.status_employee.*' => [Rule::in(SopScope::EMPLOYEE_STATUSES)],
            'exclude.department.*' => $ids('departments_tables'),
            'exclude.store.*'     => $ids('stores_tables'),
            'exclude.position.*'  => $ids('position_tables'),
            'exclude.employee.*'  => ['uuid', Rule::exists('employees_tables', 'id')],
            'exclude.status_employee.*' => [Rule::in(SopScope::EMPLOYEE_STATUSES)],
            'attachments'         => 'nullable|array|max:' . SopService::MAX_ATTACHMENTS,
            'attachments.*'       => 'file|mimes:jpg,jpeg,png,webp,pdf|max:10240',
            'remove_attachments'  => 'nullable|array',
            'remove_attachments.*'=> 'uuid',
            'references'          => 'nullable|array|max:30',
            'references.*'        => ['uuid', Rule::exists('sops', 'id')],
            'external_refs'       => 'nullable|array|max:20',
            'external_refs.*.title' => 'nullable|string|max:255',
            'external_refs.*.url' => 'nullable|url:http,https|max:500',
            'action'              => ['nullable', Rule::in(['save', 'submit'])],
        ];
        if ($isNew && SopAccess::manage($user)) {
            $rules['code'] = ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9][A-Za-z0-9.\/-]*$/', Rule::unique('sops', 'code')];
        }

        $v = $request->validate($rules, [
            'title.required'        => 'Judul SOP wajib diisi.',
            'content_file.mimes'    => 'File SOP harus PDF atau Word (.docx). File .doc lama: simpan ulang sebagai .docx.',
            'content_file.max'      => 'File SOP maksimal 20 MB.',
            'approvers.max'         => 'Maksimal ' . SopService::MAX_APPROVERS . ' approver.',
            'approvers.*.distinct'  => 'Approver tidak boleh dipilih dua kali.',
            'approvers.*.not_in'    => 'Anda tidak bisa menjadi approver SOP Anda sendiri.',
            'approvers.*.exists'    => 'Approver harus karyawan aktif.',
            'attachments.max'       => 'Maksimal ' . SopService::MAX_ATTACHMENTS . ' lampiran.',
            'attachments.*.mimes'   => 'Lampiran harus foto (JPG, PNG, WEBP) atau PDF.',
            'attachments.*.max'     => 'Ukuran lampiran maksimal 10 MB.',
            'code.unique'           => 'Nomor SOP ini sudah dipakai.',
            'code.regex'            => 'Nomor SOP hanya boleh huruf, angka, titik, garis miring, dan tanda hubung.',
            'external_refs.*.url.url' => 'Tautan referensi harus diawali http:// atau https://.',
            'ack_due_days.max'      => 'Batas konfirmasi maksimal 90 hari.',
        ]);

        if ($v['content_type'] === 'editor') {
            $length = mb_strlen(RichText::plain(RichText::sanitize($v['body'] ?? '')));
            if ($length > SopService::BODY_MAX_CHARS) {
                throw ValidationException::withMessages(['body' => 'Isi SOP maksimal ' . number_format(SopService::BODY_MAX_CHARS, 0, ',', '.') . ' karakter (sekarang ' . number_format($length, 0, ',', '.') . ').']);
            }
        }
        if (!empty($v['remove_attachments']) && $version) {
            $v['remove_attachments'] = SopAttachment::where('sop_version_id', $version->id)->whereIn('id', $v['remove_attachments'])->pluck('id')->all();
        }

        $v['scopes'] = $this->scopeRows($v);
        $v['requires_ack'] = $request->boolean('requires_ack');
        $v['content_file'] = $request->file('content_file');
        $v['attachments'] = $request->file('attachments', []);

        return $v;
    }

    /** Input form scope → baris sop_scopes. */
    private function scopeRows(array $v): array
    {
        $rows = [];
        if (!empty($v['scope_all'])) {
            $rows[] = ['scope_type' => 'all', 'is_exclude' => false];
        }
        foreach (['scope' => false, 'exclude' => true] as $key => $isExclude) {
            foreach ((array) ($v[$key] ?? []) as $type => $values) {
                if (!isset(SopScope::TYPE_LABELS[$type]) || $type === 'all') continue;
                // Dengan "semua karyawan", filter pengikut tidak berarti; tambahan karyawan tertentu juga tidak perlu
                if (!$isExclude && !empty($v['scope_all'])) continue;
                foreach (array_unique(array_filter((array) $values, 'is_string')) as $value) {
                    $rows[] = $type === 'status_employee'
                        ? ['scope_type' => $type, 'scope_value' => $value, 'is_exclude' => $isExclude]
                        : ['scope_type' => $type, 'scope_id' => $value, 'is_exclude' => $isExclude];
                }
            }
        }
        return $rows;
    }

    /** Pratinjau jumlah penerima dari isian scope di form (JSON). */
    public function scopePreview(Request $request)
    {
        abort_unless(SopAccess::create($request->user()), 403);
        $v = $request->validate([
            'scope_all' => 'nullable|boolean', 'scope' => 'nullable|array', 'exclude' => 'nullable|array',
            'scope.*' => 'array', 'exclude.*' => 'array', 'scope.*.*' => 'string|max:64', 'exclude.*.*' => 'string|max:64',
        ]);
        $rows = $this->scopeRows($v);

        return response()->json([
            'count'  => $this->resolver->count($rows),
            'sample' => $this->resolver->sample($rows, 6),
            'empty'  => !collect($rows)->where('is_exclude', false)->count(),
        ]);
    }

    // ── Detail & alur ────────────────────────────────────────────────────

    public function show(Request $request, Sop $sop)
    {
        $user = $request->user();
        if (!SopAccess::seeSop($sop, $user)) {
            // Penerima distribusi langsung ke pembaca
            if ($sop->current_version_id && $sop->status === 'active' && SopAccess::recipient($sop->currentVersion, $user)) {
                return redirect()->route('sop.read', $sop->current_version_id);
            }
            abort(403, 'Anda tidak terlibat dalam SOP ini.');
        }

        $sop->load(['category', 'company', 'ownerDepartment', 'owner', 'creator.employee', 'references.relatedSop', 'obsoletedBy.employee']);
        $versions = SopVersion::where('sop_id', $sop->id)->orderByDesc('revision_no')->get();
        $visible = $versions->filter(fn($v) => SopAccess::viewAll($user) || SopAccess::author($sop, $user) || SopAccess::approverOf($v, $user));
        abort_if($visible->isEmpty(), 403);

        $version = $visible->firstWhere('id', $request->query('versi'))
            ?? $visible->first(fn($v) => in_array($v->status, SopVersion::OPEN, true))
            ?? $visible->firstWhere('id', $sop->current_version_id)
            ?? $visible->first();
        $version->load(['approvals.employee', 'scopes', 'attachments', 'creator.employee', 'publisher.employee']);
        $version->setRelation('sop', $sop);

        $me = $user->employee;
        $step = $version->status === 'pending' ? $version->currentStep() : null;
        $steps = $version->currentSteps();

        return view('pages.Sop.show', [
            'sop'        => $sop,
            'version'    => $version,
            'versions'   => $visible->values(),
            'steps'      => $steps,
            'history'    => $version->approvals->where('round', '<', $version->round)->groupBy('round'),
            'step'       => $step,
            'myTurn'     => $me && $step && $step->employee_id === $me->id,
            'mySignature'=> $me?->signature ? route('useremployeesignature.photo', basename($me->signature)) : null,
            'canEdit'    => SopAccess::editVersion($version, $user),
            'canManage'  => SopAccess::manage($user),
            'canRevise'  => (SopAccess::manage($user) || SopAccess::author($sop, $user)) && $sop->status === 'active'
                && !$versions->contains(fn($v) => in_array($v->status, SopVersion::OPEN, true)),
            'canCancel'  => in_array($version->status, SopVersion::OPEN, true) && (SopAccess::manage($user) || $version->created_by === $user->id || SopAccess::author($sop, $user)),
            'canSubmit'  => SopAccess::editVersion($version, $user),
            'summary'    => in_array($version->status, ['published', 'superseded'], true) ? SopDistributionService::summary($version->id) : null,
            'scopeText'  => $this->scopeText($version->scopes),
            'reach'      => $this->resolver->count($version->scopes),
            'activities' => \Spatie\Activitylog\Models\Activity::where('subject_type', Sop::class)->where('subject_id', $sop->id)
                ->where('log_name', 'sop')->where('event', 'not like', 'security_%')->latest()->latest('id')->limit(60)->get(['id', 'event', 'description', 'created_at']),
            'security'   => SopAccess::manage($user) ? \Spatie\Activitylog\Models\Activity::where('subject_type', Sop::class)->where('subject_id', $sop->id)
                ->where('log_name', 'sop')->where('event', 'like', 'security_%')->latest()->limit(20)->get(['id', 'event', 'description', 'created_at']) : collect(),
        ]);
    }

    public function submit(Request $request, Sop $sop, SopVersion $version)
    {
        $this->belongs($sop, $version);
        abort_unless(SopAccess::editVersion($version, $request->user()), 403);
        $this->service->submit($version, $request->user());

        return redirect()->route('sop.show', [$sop->id, 'versi' => $version->id])->with('success', 'SOP diajukan ke approver pertama.');
    }

    public function approve(Request $request, Sop $sop, SopVersion $version)
    {
        $this->belongs($sop, $version);
        $me = $this->me($request);
        $v = $request->validate(['signature' => 'nullable|string|max:2000000', 'note' => 'nullable|string|max:1000']);
        $finished = $this->service->approve($version, $me, $v['signature'] ?? null, $v['note'] ?? null);

        return redirect()->route('sop.show', [$sop->id, 'versi' => $version->id])->with('success',
            $finished ? 'Disetujui. Semua approver sudah menyetujui, SOP menunggu diterbitkan HR.' : 'Disetujui. SOP diteruskan ke approver berikutnya.');
    }

    public function returnRevision(Request $request, Sop $sop, SopVersion $version)
    {
        $this->belongs($sop, $version);
        $me = $this->me($request);
        $v = $request->validate(['note' => 'required|string|min:5|max:1000'], ['note.required' => 'Tulis apa yang perlu diperbaiki.', 'note.min' => 'Alasan minimal 5 karakter.']);
        $this->service->returnForRevision($version, $me, $v['note']);

        return redirect()->route('sop.show', [$sop->id, 'versi' => $version->id])->with('success', 'SOP dikembalikan ke pembuat untuk direvisi.');
    }

    public function cancel(Request $request, Sop $sop, SopVersion $version)
    {
        $this->belongs($sop, $version);
        $user = $request->user();
        abort_unless(SopAccess::manage($user) || $version->created_by === $user->id || SopAccess::author($sop, $user), 403);
        $this->service->cancel($version, $user);

        return redirect()->route('sop.show', [$sop->id, 'versi' => $version->id])->with('success', $version->revision_label . ' dibatalkan.');
    }

    public function publish(Request $request, Sop $sop, SopVersion $version)
    {
        $this->belongs($sop, $version);
        abort_unless(SopAccess::manage($request->user()), 403, 'Menerbitkan SOP butuh permission ManageSop.');
        $v = $request->validate([
            'effective_date' => 'required|date',
            'requires_ack'   => 'nullable|boolean',
            'ack_due_days'   => 'nullable|required_if:requires_ack,1|integer|min:1|max:90',
        ], [
            'effective_date.required' => 'Isi tanggal mulai berlaku.',
            'ack_due_days.required_if' => 'Isi batas hari konfirmasi baca.',
        ]);
        $count = $this->service->publish($version, $request->user(), $v['effective_date'], $request->boolean('requires_ack'), $v['ack_due_days'] ?? null);

        return redirect()->route('sop.show', [$sop->id, 'versi' => $version->id])->with('success', "SOP diterbitkan dan didistribusikan ke {$count} karyawan.");
    }

    public function revise(Request $request, Sop $sop)
    {
        $user = $request->user();
        abort_unless(SopAccess::manage($user) || SopAccess::author($sop, $user), 403);
        $version = $this->service->newRevision($sop, $user);

        return redirect()->route('sop.edit', [$sop->id, $version->id])->with('success', "Draf {$version->revision_label} dibuat dari versi berlaku. Ubah isinya lalu ajukan.");
    }

    public function obsolete(Request $request, Sop $sop)
    {
        abort_unless(SopAccess::manage($request->user()), 403, 'Mencabut SOP butuh permission ManageSop.');
        $v = $request->validate(['reason' => 'required|string|min:5|max:1000'], ['reason.required' => 'Tulis alasan pencabutan.', 'reason.min' => 'Alasan minimal 5 karakter.']);
        $this->service->obsolete($sop, $request->user(), $v['reason']);

        return redirect()->route('sop.show', $sop->id)->with('success', "SOP {$sop->code} dicabut. Karyawan tidak lagi bisa membacanya.");
    }

    // ── Pembaca terproteksi ──────────────────────────────────────────────

    public function read(Request $request, SopVersion $version)
    {
        $user = $request->user();
        $version->load(['sop.category', 'sop.ownerDepartment', 'sop.owner', 'sop.company', 'sop.references.relatedSop', 'attachments', 'approvals.employee']);
        $canRead = SopAccess::read($version, $user);
        // Penerima tanpa ReadSopWeb: halaman tetap terbuka (status & batas konfirmasi), isinya di aplikasi mobile
        $recipient = $canRead ? null : SopAccess::recipient($version, $user);
        abort_unless($canRead || $recipient, 403, 'SOP ini tidak didistribusikan kepada Anda.');

        // Dibuka di web tanpa isi tidak dihitung sebagai "sudah dibuka"
        $row = $canRead && $user->employee ? $this->distribution->markRead($version, $user->employee) : $recipient;
        $previous = $version->revision_no > 0
            ? SopVersion::where('sop_id', $version->sop_id)->where('revision_no', '<', $version->revision_no)->whereIn('status', ['published', 'superseded'])->orderByDesc('revision_no')->first()
            : null;

        return view('pages.Sop.read', [
            'version'  => $version,
            'sop'      => $version->sop,
            'row'      => $row,
            'previous' => $previous,
            'steps'    => $version->approvals->where('round', $version->round)->where('status', 'approved')->sortBy('sequence')->values(),
            'canManageSop' => SopAccess::seeSop($version->sop, $user),
            'canDownload'  => SopAccess::download($version, $user),
            'isCurrent'    => $version->sop->current_version_id === $version->id && $version->sop->status === 'active',
            'mobileOnly'   => !$canRead,
        ]);
    }

    public function acknowledge(Request $request, SopVersion $version)
    {
        $user = $request->user();
        $row = SopAccess::recipient($version, $user);
        abort_unless($row, 403, 'SOP ini tidak didistribusikan kepada Anda atau sudah tidak berlaku.');
        // Konfirmasi di web hanya untuk yang boleh membaca isinya di web; lainnya lewat aplikasi mobile
        abort_unless(SopAccess::read($version, $user), 403, 'Baca dan konfirmasi SOP ini lewat aplikasi HRX di HP.');
        $request->validate(['agree' => 'accepted'], ['agree.accepted' => 'Centang pernyataan bahwa Anda sudah membaca dan memahami SOP ini.']);

        if (!$row->acknowledged_at) {
            $this->distribution->acknowledge($row);
        }

        return redirect()->route('sop.read', $version->id)->with('success', 'Terima kasih. Konfirmasi Anda tercatat.');
    }

    /**
     * Isi file untuk pembaca (PDF.js) dan lampiran. Hanya dilayani untuk permintaan dari pembaca
     * (header X-SOP-Viewer), supaya tautannya tidak bisa dibuka langsung di viewer bawaan browser
     * yang punya tombol unduh & cetak.
     */
    public function file(Request $request, SopVersion $version, ?SopAttachment $attachment = null)
    {
        $version->loadMissing('sop');
        abort_unless(SopAccess::read($version, $request->user()), 403);
        abort_unless($request->header('X-SOP-Viewer') === '1', 403, 'Buka SOP dari halaman pembacanya.');

        if ($attachment) {
            abort_unless($attachment->sop_version_id === $version->id, 404);
            [$path, $mime] = [$attachment->path, $attachment->mime ?: 'application/octet-stream'];
        } else {
            abort_unless($version->isPdf() && $version->file_path, 404);
            [$path, $mime] = [$version->file_path, 'application/pdf'];
        }
        abort_unless(Storage::disk('s3')->exists($path), 404);

        return response(Storage::disk('s3')->get($path))
            ->header('Content-Type', $mime)
            ->header('Content-Disposition', 'inline')
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Content-Security-Policy', "sandbox; default-src 'none'");
    }

    /** Tanda tangan approver (halaman kelola & pembaca). */
    public function signature(Request $request, SopVersion $version, SopApproval $approval)
    {
        $version->loadMissing('sop');
        abort_unless(SopAccess::read($version, $request->user()), 403);
        abort_unless($approval->sop_version_id === $version->id && $approval->status === 'approved' && $approval->signature_path, 404);
        abort_unless(Storage::disk('s3')->exists($approval->signature_path), 404);

        return response(Storage::disk('s3')->get($approval->signature_path))
            ->header('Content-Type', 'image/png')->header('X-Content-Type-Options', 'nosniff');
    }

    /**
     * Unduh, tercatat di riwayat SOP. ManageSop: semua versi, ?jenis=asli → file asli (PDF / Word).
     * DownloadSop: versi berlaku yang boleh ia baca (SopAccess::download): PDF upload → file aslinya,
     * isi editor / Word → PDF salinan terkendali dengan nama pengunduh di setiap halaman.
     */
    public function download(Request $request, SopVersion $version)
    {
        $user = $request->user();
        $version->load('sop');
        abort_unless(SopAccess::download($version, $user), 403, 'Anda tidak punya izin mengunduh SOP ini.');
        $sop = $version->sop;

        if ($request->query('jenis') === 'asli' && !$version->isPdf()) {
            abort_unless(SopAccess::manage($user), 403, 'File asli Word hanya bisa diunduh pengelola SOP.');
            abort_unless($version->file_path && Storage::disk('s3')->exists($version->file_path), 404);
            $this->service->record($sop, 'downloaded', "{$this->who($user)} mengunduh file asli SOP {$sop->code} {$version->revision_label}", ['version' => $version->revision_label]);

            return response(Storage::disk('s3')->get($version->file_path))
                ->header('Content-Type', $version->file_mime ?: 'application/octet-stream')
                ->header('Content-Disposition', 'attachment; filename="' . SopService::downloadName($version) . '.docx"');
        }

        return $this->service->downloadFor($version, $user, 'web');
    }

    /** Catatan dari pembaca terproteksi (tombol screenshot, cetak, dsb.). */
    public function event(Request $request, SopVersion $version)
    {
        $version->loadMissing('sop');
        abort_unless(SopAccess::read($version, $request->user()), 403);
        $v = $request->validate(['type' => ['required', Rule::in(self::SECURITY_EVENTS)]]);
        $labels = [
            'screenshot_key' => 'menekan tombol screenshot', 'print' => 'mencoba mencetak', 'devtools' => 'membuka alat developer',
            'copy' => 'mencoba menyalin isi', 'save' => 'mencoba menyimpan halaman', 'hidden' => 'meninggalkan halaman SOP',
        ];
        $this->service->record($version->sop, 'security_' . $v['type'],
            "{$this->who($request->user())} {$labels[$v['type']]} saat membuka SOP {$version->sop->code} {$version->revision_label}",
            ['version' => $version->revision_label, 'ip' => $request->ip(), 'agent' => mb_substr((string) $request->userAgent(), 0, 200)]);

        return response()->noContent();
    }

    // ── Pembantu ─────────────────────────────────────────────────────────

    /** Ringkasan scope yang mudah dibaca: [['Lokasi', 'A, B'], ['Kecuali jabatan', 'X']]. */
    private function scopeText($scopes): array
    {
        $names = [
            'company'    => fn($ids) => Company::whereIn('id', $ids)->pluck('name', 'id'),
            'department' => fn($ids) => Departments::whereIn('id', $ids)->pluck('department_name', 'id'),
            'store'      => fn($ids) => Stores::whereIn('id', $ids)->pluck('name', 'id'),
            'position'   => fn($ids) => Position::whereIn('id', $ids)->pluck('name', 'id'),
            'employee'   => fn($ids) => Employee::whereIn('id', $ids)->pluck('employee_name', 'id'),
        ];
        $out = [];
        foreach ($scopes->groupBy(fn($s) => ($s->is_exclude ? 'x:' : 'i:') . $s->scope_type) as $key => $rows) {
            [$kind, $type] = explode(':', $key);
            $label = SopScope::TYPE_LABELS[$type] ?? $type;
            if ($type === 'all') { $out[] = [$label, 'Semua karyawan aktif', false]; continue; }
            $values = $type === 'status_employee'
                ? $rows->pluck('scope_value')->all()
                : (function () use ($names, $type, $rows) { $map = ($names[$type])($rows->pluck('scope_id')->all()); return $rows->map(fn($r) => $map[$r->scope_id] ?? '(sudah dihapus)')->all(); })();
            $out[] = [$kind === 'x' ? 'Kecuali ' . mb_strtolower($label) : $label, implode(', ', $values), $kind === 'x'];
        }
        // Pengikut dulu, pengecualian di akhir
        usort($out, fn($a, $b) => $a[2] <=> $b[2]);

        return $out;
    }

    private function me(Request $request): Employee
    {
        $employee = $request->user()?->employee;
        abort_if(!$employee, 403, 'Akun Anda belum terhubung ke data karyawan.');
        return $employee;
    }

    private function who($user): string
    {
        return $user->employee?->employee_name ?? $user->username ?? 'Pengguna';
    }

    private function belongs(Sop $sop, SopVersion $version): void
    {
        abort_unless($version->sop_id === $sop->id, 404);
        $version->setRelation('sop', $sop);
    }
}
