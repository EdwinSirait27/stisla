<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Kpi;
use App\Models\KpiApproval;
use App\Models\KpiPeriod;
use App\Models\KpiScale;
use App\Services\KpiService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

/**
 * KPI karyawan per periode (alur & perhitungan di KpiService).
 *
 * Akses:
 * - Membuat & mengisi KPI sendiri (periode dibuka, position punya template): CreateKpi.
 * - Tab Milik saya: ViewKpi / CreateKpi / ManageKpiSPVManager. Tab Bawahan: ManageKpiSPVManager.
 * - Tab Semua: ManageKpi. Tab Perlu persetujuan saya: approve.kpi.manager / approve.kpi.hr.
 * - Unduh PDF: siapa pun yang boleh melihat, setelah disetujui atasan & HR.
 */
class KpiController extends Controller
{
    public function __construct(private KpiService $service)
    {
    }

    private function me(Request $request): Employee
    {
        $employee = $request->user()?->employee;
        abort_if(!$employee, 403, 'Akun Anda belum terhubung ke data karyawan.');
        return $employee;
    }

    private function find(Request $request, string $id): array
    {
        abort_unless(preg_match('/^[0-9a-f-]{36}$/i', $id), 404);
        $kpi = Kpi::with(['employee', 'period', 'company'])->findOrFail($id);
        $me = $this->me($request);
        abort_unless($this->service->canView($request->user(), $me, $kpi), 403, 'Anda tidak punya akses ke KPI ini.');
        return [$kpi, $me];
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $me = $this->me($request);

        $tabs = [];
        if (KpiService::isApprover($user)) $tabs[] = 'approval';
        if ($user->canAny(['ViewKpi', 'CreateKpi', 'ManageKpiSPVManager'])) $tabs[] = 'mine';
        if ($user->can('ManageKpiSPVManager')) $tabs[] = 'team';
        if ($user->can('ManageKpi')) array_push($tabs, 'all', 'activity');
        abort_if(!$tabs, 403, 'Halaman KPI butuh permission ViewKpi, CreateKpi, ManageKpi, atau permission approval KPI.');
        $tab = in_array($request->query('tab'), $tabs, true) ? $request->query('tab') : $tabs[0];

        $subordinates = in_array('team', $tabs, true) ? \App\Services\AppraisalService::subordinateIds($me) : [];
        $queries = [
            'approval' => fn() => $this->service->awaitingQuery($user, $me),
            'mine'     => fn() => Kpi::where('employee_id', $me->id),
            'team'     => fn() => Kpi::whereIn('employee_id', $subordinates ?: ['-'])->where('status', '!=', 'draft'),
            'all'      => fn() => Kpi::query(),
            // Riwayat aktivitas tidak menampilkan daftar KPI (lihat $activities)
            'activity' => fn() => Kpi::query()->whereRaw('1 = 0'),
        ];
        $counts = collect($tabs)->mapWithKeys(fn($t) => [$t => match ($t) {
            'approval' => $queries['approval']()->count(),
            'mine'     => $queries['mine']()->whereIn('status', ['draft', 'revision'])->count(),
            default    => null,
        }]);

        $status = $request->query('status');
        $kpis = $queries[$tab]()
            ->with(['employee:id,employee_name,employee_pengenal', 'period:id,name,start_date,end_date', 'approvals.employee:id,employee_name'])
            ->when($status && array_key_exists($status, Kpi::STATUS_LABELS), fn($q) => $q->where('status', $status))
            ->when($request->filled('period'), fn($q) => $q->where('period_id', $request->query('period')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%' . str_replace(['%', '_'], ['\%', '\_'], $request->query('q')) . '%';
                $q->where(fn($w) => $w->where('document_number', 'like', $term)->orWhere('position_name', 'like', $term)
                    ->orWhereHas('employee', fn($e) => $e->where('employee_name', 'like', $term)->orWhere('employee_pengenal', 'like', $term)));
            })
            ->orderByRaw("FIELD(status, 'revision', 'draft', 'pending', 'approved', 'cancelled')")
            ->orderByDesc('updated_at')
            ->paginate(20)->withQueryString();

        // Periode dibuka yang belum punya KPI saya
        $taken = Kpi::where('employee_id', $me->id)->where('status', '!=', 'cancelled')->pluck('period_id')->all();
        $available = $user->can('CreateKpi') ? KpiService::openPeriods()->whereNotIn('id', $taken)->values() : collect();

        return view('pages.Kpi.index', compact('tab', 'tabs', 'counts', 'kpis', 'status', 'me', 'available') + [
            'hasTemplate' => (bool) KpiService::templateFor($me)?->items->isNotEmpty(),
            'periods'     => KpiPeriod::orderByDesc('start_date')->pluck('name', 'id'),
            'activities'  => $tab === 'activity' ? $this->activityLog($request) : null,
        ]);
    }

    /** Aktivitas alur KPI (log_name "kpi"). Label untuk filter & tampilan. */
    public const ACTIVITY_EVENTS = [
        'created'       => 'Draf dibuat',
        'submitted'     => 'Diajukan',
        'step_approved' => 'Disetujui atasan',
        'approved'      => 'Disetujui HR (selesai)',
        'returned'      => 'Dikembalikan untuk revisi',
        'cancelled'     => 'Dibatalkan',
    ];

    /** Riwayat aktivitas seluruh KPI (ManageKpi), terbaru dulu. */
    private function activityLog(Request $request)
    {
        $event = $request->query('event');

        return Activity::query()
            ->where('log_name', 'kpi')
            ->where('subject_type', Kpi::class)
            ->whereIn('event', array_keys(self::ACTIVITY_EVENTS))
            ->when($event && array_key_exists($event, self::ACTIVITY_EVENTS), fn($q) => $q->where('event', $event))
            ->when($request->filled('q'), function ($q) use ($request) {
                $t = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $request->query('q')) . '%';
                $q->where(fn($w) => $w->where('description', 'like', $t)
                    ->orWhereIn('subject_id', Kpi::where('document_number', 'like', $t)
                        ->orWhereHas('employee', fn($e) => $e->where('employee_name', 'like', $t)->orWhere('employee_pengenal', 'like', $t))->select('id')));
            })
            ->when($request->filled('period'), fn($q) => $q->whereIn('subject_id', Kpi::where('period_id', $request->query('period'))->select('id')))
            ->when($request->filled('from'), fn($q) => $q->whereDate('created_at', '>=', $request->query('from')))
            ->when($request->filled('until'), fn($q) => $q->whereDate('created_at', '<=', $request->query('until')))
            ->with(['subject:id,document_number,employee_id', 'subject.employee:id,employee_name', 'causer.employee:id,employee_name'])
            ->latest()->latest('id')
            ->paginate(30)->withQueryString();
    }

    /** Buat draf dari template position, lalu langsung ke halaman pengisian. */
    public function store(Request $request)
    {
        abort_unless($request->user()->can('CreateKpi'), 403);
        $me = $this->me($request);
        $v = $request->validate(['period_id' => 'required|uuid|exists:kpi_periods,id'], ['period_id.required' => 'Pilih periode KPI.']);
        $kpi = $this->service->create($me, KpiPeriod::findOrFail($v['period_id']));

        return redirect()->route('kpi.edit', $kpi->id)->with('success', "Draf KPI {$kpi->document_number} dibuat dari template position Anda. Isi target dan realisasinya.");
    }

    public function show(Request $request, string $id)
    {
        [$kpi, $me] = $this->find($request, $id);
        $kpi->load(['items', 'approvals.employee']);
        $step = $this->service->currentStep($kpi);
        $round = (int) $kpi->approvals->max('revision_number');

        return view('pages.Kpi.show', [
            'kpi'         => $kpi,
            'me'          => $me,
            'step'        => $step,
            'canAct'      => $this->service->canAct($request->user(), $me, $kpi, $step),
            'isOwner'     => $kpi->employee_id === $me->id,
            'steps'       => $kpi->approvals->where('revision_number', $round)->values(),
            'history'     => $kpi->approvals->where('revision_number', '<', $round)->groupBy('revision_number'),
            'scales'      => KpiScale::ordered(),
            'mySignature' => $me->signature ? route('useremployeesignature.photo', basename($me->signature)) : null,
            'activities'  => Activity::where('subject_type', Kpi::class)->where('subject_id', $kpi->id)
                ->latest()->latest('id')->limit(50)->get(['id', 'event', 'description', 'created_at']),
        ]);
    }

    public function edit(Request $request, string $id)
    {
        [$kpi, $me] = $this->find($request, $id);
        abort_unless($kpi->employee_id === $me->id && $kpi->isEditable(), 403, 'Hanya pemilik yang bisa mengisi KPI berstatus draf atau perlu revisi.');
        $kpi->load('items');

        return view('pages.Kpi.edit', [
            'kpi'         => $kpi,
            'me'          => $me,
            'manager'     => KpiService::managerFor($me),
            'scales'      => KpiScale::ordered(),
            'returned'    => $kpi->approvals()->with('employee')->where('status', 'returned')->latest('acted_at')->first(),
            'mySignature' => $me->signature ? route('useremployeesignature.photo', basename($me->signature)) : null,
        ]);
    }

    /** action=save menyimpan draf; action=submit menyimpan lalu mengajukan (atau mengajukan ulang). */
    public function update(Request $request, string $id)
    {
        [$kpi, $me] = $this->find($request, $id);
        abort_unless($kpi->employee_id === $me->id, 403);
        $v = $request->validate([
            'action'         => 'required|in:save,submit',
            'items'          => 'required|array',
            'items.*.target' => 'nullable|string|max:30',
            'items.*.actual' => 'nullable|string|max:30',
            'items.*.note'   => 'nullable|string|max:1000',
            'employee_note'  => 'nullable|string|max:3000',
            'signature'      => 'nullable|string|max:2000000',
        ]);
        foreach ($v['items'] as $item) {
            foreach (['target' => 'Target', 'actual' => 'Realisasi'] as $field => $label) {
                $raw = trim((string) ($item[$field] ?? ''));
                if ($raw !== '' && (($n = KpiService::number($raw)) === null || $n < 0)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['items' => "{$label} \"{$raw}\" bukan angka yang valid."]);
                }
            }
        }

        if ($v['action'] === 'save') {
            $this->service->save($kpi, $me, $v);
            return redirect()->route('kpi.edit', $kpi->id)->with('success', 'Draf KPI disimpan. Nilai dihitung ulang.');
        }

        $this->service->submit($kpi, $me, $v, $v['signature'] ?? null);
        return redirect()->route('kpi.show', $kpi->id)->with('success', "KPI {$kpi->document_number} diajukan untuk disetujui.");
    }

    public function approve(Request $request, string $id)
    {
        [$kpi, $me] = $this->find($request, $id);
        $v = $request->validate(['signature' => 'nullable|string|max:2000000', 'note' => 'nullable|string|max:1000']);
        $this->service->approve($kpi, $request->user(), $me, $v['signature'] ?? null, $v['note'] ?? null);
        $kpi->refresh();

        return redirect()->route('kpi.show', $kpi->id)->with('success',
            $kpi->status === 'approved' ? 'Disetujui. KPI sudah lengkap dan bisa diunduh.' : 'Disetujui. KPI diteruskan ke HR.');
    }

    public function returnRevision(Request $request, string $id)
    {
        [$kpi, $me] = $this->find($request, $id);
        $v = $request->validate(['return_note' => 'required|string|min:5|max:1000'], [
            'return_note.required' => 'Tulis alasan pengembalian.', 'return_note.min' => 'Alasan minimal 5 karakter.',
        ]);
        $this->service->returnForRevision($kpi, $request->user(), $me, $v['return_note']);

        return redirect()->route('kpi.show', $kpi->id)->with('success', 'KPI dikembalikan ke karyawan untuk direvisi.');
    }

    public function cancel(Request $request, string $id)
    {
        [$kpi, $me] = $this->find($request, $id);
        $this->service->cancel($kpi, $me);
        return redirect()->route('kpi.show', $kpi->id)->with('success', 'KPI dibatalkan.');
    }

    /** Tanda tangan satu langkah yang disetujui, atau "employee" untuk tanda tangan karyawan. */
    public function signature(Request $request, string $id, string $approvalId)
    {
        [$kpi] = $this->find($request, $id);
        $path = $approvalId === 'employee'
            ? $kpi->submitter_signature_path
            : KpiApproval::where('kpi_id', $kpi->id)->where('status', 'approved')->findOrFail($approvalId)->signature_path;
        abort_unless($path && Storage::disk('s3')->exists($path), 404);

        return response(Storage::disk('s3')->get($path))
            ->header('Content-Type', 'image/png')
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Cache-Control', 'private, max-age=3600');
    }

    public function pdf(Request $request, string $id)
    {
        [$kpi] = $this->find($request, $id);
        abort_unless($kpi->status === 'approved', 403, 'KPI bisa diunduh setelah disetujui atasan dan HR.');

        return $this->service->pdf($kpi)->download(str_replace('/', '-', $kpi->document_number) . '.pdf');
    }
}
