<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Memo;
use App\Models\MemoApproval;
use App\Models\MemoRecipient;
use App\Services\BeritaAcaraService;
use App\Services\MemoService;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/**
 * Internal memo & external memo ({type} = internal|external), approval berurutan seperti berita acara.
 *
 * Akses (per jenis):
 * - Membuat & tab "Ajuan saya": CreateInternalMemo / CreateExternalMemo.
 * - Tab "Semua": ManageInternalMemo / ManageExternalMemo.
 * - Tab "Perlu persetujuan saya" & "Kotak masuk": semua user login (isinya hanya yang melibatkan dia).
 * - Satu memo: pengaju, approver, pemegang Manage*, atau penerima setelah memo disetujui.
 * - PDF: setelah disetujui semua approver.
 */
class MemoController extends Controller
{
    public function __construct(private MemoService $service)
    {
    }

    private function me(Request $request): Employee
    {
        $employee = $request->user()?->employee;
        abort_if(!$employee, 403, 'Akun Anda belum terhubung ke data karyawan.');
        return $employee;
    }

    private function find(Request $request, string $type, string $id): array
    {
        abort_unless(preg_match('/^[0-9a-f-]{36}$/i', $id), 404);
        $memo = Memo::with(['employee', 'company'])->where('type', $type)->findOrFail($id);
        $me = $this->me($request);
        abort_unless($this->service->canView($request->user(), $me, $memo), 403, 'Anda tidak punya akses ke memo ini.');
        return [$memo, $me];
    }

    public function index(Request $request, string $type)
    {
        $user = $request->user();
        $me = $this->me($request);
        $canCreate = MemoService::canCreate($user, $type);
        $canAll = MemoService::canManage($user, $type);

        $tabs = ['approval', 'inbox'];
        if ($canCreate) array_splice($tabs, 1, 0, ['mine']);
        if ($canAll) array_push($tabs, 'all', 'activity');

        $queries = [
            'approval' => fn() => Memo::where('type', $type)->whereIn('status', Memo::IN_APPROVAL)
                ->whereHas('approvals', fn($q) => $q->where('employee_id', $me->id)->where('status', 'pending')),
            'mine'     => fn() => Memo::where('type', $type)->where('employee_id', $me->id),
            'inbox'    => fn() => Memo::where('type', $type)->where('status', 'approved')
                ->whereHas('recipients', fn($q) => $q->where('employee_id', $me->id)),
            'all'      => fn() => Memo::where('type', $type),
            // Tab Riwayat aktivitas tidak menampilkan daftar memo (lihat $activities)
            'activity' => fn() => Memo::where('type', $type)->whereRaw('1 = 0'),
        ];
        $counts = [
            'approval' => $queries['approval']()->count(),
            'mine'     => $canCreate ? $queries['mine']()->where('status', 'revision')->count() : 0,
            'inbox'    => MemoRecipient::where('employee_id', $me->id)->whereNull('read_at')
                ->whereHas('memo', fn($q) => $q->where('type', $type)->where('status', 'approved'))->count(),
            'all'      => null,
            'activity' => null,
        ];
        // Tanpa permission & tanpa memo yang melibatkan: tidak ada yang bisa dilihat
        $default = $counts['approval'] ? 'approval' : ($canCreate ? 'mine' : ($canAll ? 'all' : 'inbox'));
        $tab = in_array($request->query('tab'), $tabs, true) ? $request->query('tab') : $default;

        $status = $request->query('status');
        $memos = $queries[$tab]()
            ->with(['employee:id,employee_name', 'approvals.employee:id,employee_name'])
            ->withCount(['recipients', 'externalRecipients'])
            ->when($status && array_key_exists($status, Memo::STATUS_LABELS), fn($q) => $q->where('status', $status))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%' . str_replace(['%', '_'], ['\%', '\_'], $request->query('q')) . '%';
                $q->where(fn($w) => $w->where('document_number', 'like', $term)->orWhere('subject', 'like', $term)
                    ->orWhereHas('employee', fn($e) => $e->where('employee_name', 'like', $term)));
            })
            ->orderByRaw("FIELD(status, 'revision', 'pending', 'in_review', 'approved', 'cancelled')")
            ->orderByDesc('submitted_at')
            ->paginate(20)->withQueryString();

        $unread = MemoRecipient::where('employee_id', $me->id)->whereNull('read_at')->whereIn('memo_id', $memos->pluck('id'))->pluck('memo_id')->flip();

        return view('pages.Memo.index', compact('type', 'tab', 'tabs', 'counts', 'memos', 'status', 'me', 'canCreate', 'unread') + [
            'label'      => Memo::TYPES[$type]['label'],
            'activities' => $tab === 'activity' ? $this->activityLog($request, $type) : null,
        ]);
    }

    /** Aktivitas alur memo (log_name "memo"). Label untuk filter & tampilan. */
    public const ACTIVITY_EVENTS = [
        'submitted'     => 'Diajukan',
        'resubmitted'   => 'Diajukan ulang',
        'step_approved' => 'Disetujui approver',
        'approved'      => 'Disetujui semua',
        'returned'      => 'Dikembalikan',
        'cancelled'     => 'Dibatalkan',
    ];

    /** Riwayat aktivitas seluruh memo satu jenis (tab Riwayat aktivitas, Manage{Internal|External}Memo). */
    private function activityLog(Request $request, string $type)
    {
        $event = $request->query('event');

        return \Spatie\Activitylog\Models\Activity::query()
            ->where('log_name', 'memo')
            ->where('subject_type', Memo::class)
            ->whereIn('subject_id', Memo::where('type', $type)->select('id'))
            ->when($event && array_key_exists($event, self::ACTIVITY_EVENTS), fn($q) => $q->where('event', $event))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%' . str_replace(['%', '_'], ['\%', '\_'], $request->query('q')) . '%';
                $q->where('description', 'like', $term);
            })
            ->when($request->filled('from'), fn($q) => $q->whereDate('created_at', '>=', $request->query('from')))
            ->when($request->filled('until'), fn($q) => $q->whereDate('created_at', '<=', $request->query('until')))
            ->with(['subject:id,document_number,subject', 'causer.employee:id,employee_name'])
            ->latest()->latest('id')
            ->paginate(30)->withQueryString();
    }

    private function formData(Employee $me, string $type): array
    {
        return [
            'type'     => $type,
            'label'    => Memo::TYPES[$type]['label'],
            'people'   => BeritaAcaraService::people($me),
        ];
    }

    public function create(Request $request, string $type)
    {
        abort_unless(MemoService::canCreate($request->user(), $type), 403);
        return view('pages.Memo.create', $this->formData($this->me($request), $type) + ['memo' => null]);
    }

    private function validated(Request $request, string $type): array
    {
        $external = collect(preg_split('/[\s,;]+/', (string) $request->input('external_emails', '')))
            ->map(fn($e) => strtolower(trim($e)))->filter()->unique()->values()->all();
        $request->merge(['external' => $external]);

        $v = $request->validate([
            'subject'      => 'required|string|max:255',
            'to_text'      => [Rule::requiredIf($type === 'external'), 'nullable', 'string', 'max:255'],
            'body'         => 'required|string|max:200000',
            'approvers'    => 'required|array|min:1|max:' . MemoService::MAX_APPROVERS,
            'approvers.*'  => ['required', 'distinct', Rule::exists('employees_tables', 'id')->where('status', 'Active')],
            'to'           => [Rule::requiredIf($type === 'internal'), 'nullable', 'array', 'max:' . MemoService::MAX_TO],
            'to.*'         => ['distinct', Rule::exists('employees_tables', 'id')->where('status', 'Active')],
            'cc'           => 'nullable|array|max:' . MemoService::MAX_CC,
            'cc.*'         => ['distinct', Rule::exists('employees_tables', 'id')->where('status', 'Active')],
            'external'     => [Rule::requiredIf($type === 'external'), 'array', 'max:' . MemoService::MAX_EXTERNAL],
            'external.*'   => 'email:rfc|max:255',
        ], [
            'subject.required'   => 'Perihal wajib diisi.',
            'to_text.required'   => 'Isi nama/instansi tujuan (Kepada).',
            'body.required'      => 'Isi memo wajib diisi.',
            'approvers.required' => 'Pilih minimal satu approver.',
            'approvers.max'      => 'Maksimal ' . MemoService::MAX_APPROVERS . ' approver.',
            'approvers.*.exists' => 'Approver harus karyawan aktif.',
            'to.required'        => 'Pilih minimal satu karyawan tujuan (Kepada).',
            'external.required'  => 'Isi minimal satu alamat email tujuan.',
            'external.max'       => 'Maksimal ' . MemoService::MAX_EXTERNAL . ' alamat email.',
            'external.*.email'   => 'Alamat email tidak valid: :input',
        ]);

        $v['body'] = RichText::sanitize($v['body']);
        $length = mb_strlen(RichText::plain($v['body']));
        if ($length === 0) throw ValidationException::withMessages(['body' => 'Isi memo wajib diisi.']);
        if ($length > 20000) throw ValidationException::withMessages(['body' => 'Isi memo maksimal 20.000 karakter (sekarang ' . number_format($length, 0, ',', '.') . ').']);

        return [
            ['subject' => trim($v['subject']), 'to_text' => $type === 'external' ? trim((string) $v['to_text']) : null, 'body' => $v['body']],
            ['approvers' => $v['approvers'], 'to' => $v['to'] ?? [], 'cc' => $v['cc'] ?? [], 'external' => $v['external'] ?? []],
        ];
    }

    public function store(Request $request, string $type)
    {
        abort_unless(MemoService::canCreate($request->user(), $type), 403);
        $me = $this->me($request);
        [$content, $people] = $this->validated($request, $type);
        $memo = $this->service->submit($type, $me, $content, $people);

        return redirect()->route('memo.show', [$type, $memo->id])->with('success', "{$memo->type_label} {$memo->document_number} diajukan ke approver pertama.");
    }

    public function show(Request $request, string $type, string $id)
    {
        [$memo, $me] = $this->find($request, $type, $id);
        $memo->load(['approvals.employee', 'recipients.employee', 'externalRecipients']);
        if ($memo->status === 'approved') {
            MemoRecipient::where('memo_id', $memo->id)->where('employee_id', $me->id)->whereNull('read_at')->update(['read_at' => now()]);
        }

        $step = $this->service->currentStep($memo);
        $ids = array_merge([$memo->employee_id], $memo->approvals->pluck('employee_id')->all(), $memo->recipients->pluck('employee_id')->all());

        return view('pages.Memo.show', [
            'type'        => $type,
            'memo'        => $memo,
            'me'          => $me,
            'step'        => $step,
            'steps'       => $memo->approvals->where('round', $memo->round)->values(),
            'history'     => $memo->approvals->where('round', '<', $memo->round)->groupBy('round'),
            'myTurn'      => in_array($memo->status, Memo::IN_APPROVAL, true) && $step && $step->employee_id === $me->id,
            'isOwner'     => $memo->employee_id === $me->id,
            'titles'      => MemoService::titles($ids),
            'mySignature' => $me->signature ? route('useremployeesignature.photo', basename($me->signature)) : null,
            'activities'  => Activity::where('subject_type', Memo::class)->where('subject_id', $memo->id)
                ->latest()->latest('id')->limit(50)->get(['id', 'event', 'description', 'created_at']),
        ]);
    }

    public function edit(Request $request, string $type, string $id)
    {
        [$memo, $me] = $this->find($request, $type, $id);
        abort_unless($memo->employee_id === $me->id && $memo->status === 'revision', 403, 'Hanya pengaju yang bisa merevisi memo yang dikembalikan.');
        $memo->load(['approvals', 'recipients', 'externalRecipients']);

        return view('pages.Memo.edit', $this->formData($me, $type) + [
            'memo'     => $memo,
            'returned' => $memo->approvals->where('status', 'returned')->sortByDesc('acted_at')->first()?->load('employee'),
        ]);
    }

    public function update(Request $request, string $type, string $id)
    {
        [$memo, $me] = $this->find($request, $type, $id);
        [$content, $people] = $this->validated($request, $type);
        $this->service->resubmit($memo, $me, $content, $people);

        return redirect()->route('memo.show', [$type, $memo->id])->with('success', 'Memo diajukan ulang, persetujuan dimulai lagi dari approver pertama.');
    }

    public function approve(Request $request, string $type, string $id)
    {
        [$memo, $me] = $this->find($request, $type, $id);
        $v = $request->validate(['signature' => 'nullable|string|max:2000000', 'note' => 'nullable|string|max:1000']);
        $this->service->approve($memo, $me, $v['signature'] ?? null, $v['note'] ?? null);
        $memo->refresh();

        return redirect()->route('memo.show', [$type, $memo->id])->with('success',
            $memo->status === 'approved' ? 'Disetujui. Semua approver sudah menyetujui dan memo dikirim ke penerima.' : 'Disetujui. Memo diteruskan ke approver berikutnya.');
    }

    public function returnRevision(Request $request, string $type, string $id)
    {
        [$memo, $me] = $this->find($request, $type, $id);
        $v = $request->validate(['note' => 'required|string|min:5|max:1000'], ['note.required' => 'Tulis alasan pengembalian.', 'note.min' => 'Alasan minimal 5 karakter.']);
        $this->service->returnForRevision($memo, $me, $v['note']);

        return redirect()->route('memo.show', [$type, $memo->id])->with('success', 'Memo dikembalikan ke pengaju untuk direvisi.');
    }

    public function cancel(Request $request, string $type, string $id)
    {
        [$memo, $me] = $this->find($request, $type, $id);
        $this->service->cancel($memo, $me);
        return redirect()->route('memo.show', [$type, $memo->id])->with('success', 'Memo dibatalkan.');
    }

    public function signature(Request $request, string $type, string $id, string $approvalId)
    {
        [$memo] = $this->find($request, $type, $id);
        $step = MemoApproval::where('memo_id', $memo->id)->where('status', 'approved')->findOrFail($approvalId);
        abort_unless($step->signature_path && Storage::disk('s3')->exists($step->signature_path), 404);

        return response(Storage::disk('s3')->get($step->signature_path))
            ->header('Content-Type', 'image/png')
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Cache-Control', 'private, max-age=3600');
    }

    public function pdf(Request $request, string $type, string $id)
    {
        [$memo] = $this->find($request, $type, $id);
        abort_unless($memo->status === 'approved', 403, 'PDF tersedia setelah semua approver menyetujui.');

        return $this->service->pdf($memo)->download(MemoService::pdfFilename($memo));
    }
}
