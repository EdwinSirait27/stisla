<?php

namespace App\Http\Controllers;

use App\Models\Appraisal;
use App\Models\AppraisalApproval;
use App\Models\AppraisalGrade;
use App\Models\Employee;
use App\Services\AppraisalService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

/**
 * Employee performance appraisal (alur di AppraisalService).
 *
 * Akses:
 * - Membuat appraisal untuk diri sendiri (selama periode dibuka): CreateAppraisal.
 * - Tab Semua: ManageAppraisal. Tab Milik saya: ViewAppraisal / CreateAppraisal / ManageAttendanceMobileSPVManager.
 *   Tab Bawahan: ManageAttendanceMobileSPVManager (bawahan langsung dari employee_atasans).
 * - Tab Perlu persetujuan saya: approve.appraisal.manager / .hr / .director.
 * - Unduh PDF: siapa pun yang boleh melihat, setelah disetujui lengkap.
 */
class AppraisalController extends Controller
{
    public function __construct(private AppraisalService $service)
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
        $appraisal = Appraisal::with(['employee', 'period', 'company'])->findOrFail($id);
        $me = $this->me($request);
        abort_unless($this->service->canView($request->user(), $me, $appraisal), 403, 'Anda tidak punya akses ke appraisal ini.');
        return [$appraisal, $me];
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $me = $this->me($request);

        $tabs = [];
        if (AppraisalService::isApprover($user)) $tabs[] = 'approval';
        if ($user->canAny(['ViewAppraisal', 'CreateAppraisal', 'ManageAttendanceMobileSPVManager'])) $tabs[] = 'mine';
        if ($user->can('ManageAttendanceMobileSPVManager')) $tabs[] = 'team';
        if ($user->can('ManageAppraisal')) $tabs[] = 'all';
        abort_if(!$tabs, 403, 'Halaman appraisal butuh permission ViewAppraisal, CreateAppraisal, ManageAppraisal, atau permission approval appraisal.');
        $tab = in_array($request->query('tab'), $tabs, true) ? $request->query('tab') : $tabs[0];

        $subordinates = in_array('team', $tabs, true) ? AppraisalService::subordinateIds($me) : [];
        $queries = [
            'approval' => fn() => $this->service->awaitingQuery($user, $me),
            'mine'     => fn() => Appraisal::where('employee_id', $me->id),
            'team'     => fn() => Appraisal::whereIn('employee_id', $subordinates ?: ['-']),
            'all'      => fn() => Appraisal::query(),
        ];
        $counts = collect($tabs)->mapWithKeys(fn($t) => [$t => match ($t) {
            'approval' => $queries['approval']()->count(),
            'mine'     => $queries['mine']()->where('status', 'revision')->count(),
            default    => null,
        }]);

        $status = $request->query('status');
        $appraisals = $queries[$tab]()
            ->with(['employee:id,employee_name,employee_pengenal', 'period:id,name', 'approvals.employee:id,employee_name'])
            ->when($status && array_key_exists($status, Appraisal::STATUS_LABELS), fn($q) => $q->where('status', $status))
            ->when($request->filled('period'), fn($q) => $q->where('period_id', $request->query('period')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%' . str_replace(['%', '_'], ['\%', '\_'], $request->query('q')) . '%';
                $q->where(fn($w) => $w->where('document_number', 'like', $term)
                    ->orWhereHas('employee', fn($e) => $e->where('employee_name', 'like', $term)->orWhere('employee_pengenal', 'like', $term)));
            })
            ->orderByRaw("FIELD(status, 'revision', 'pending', 'approved', 'cancelled')")
            ->orderByDesc('submitted_at')
            ->paginate(20)->withQueryString();

        $openPeriod = AppraisalService::openPeriod();
        $mineInPeriod = $openPeriod ? Appraisal::where('employee_id', $me->id)->where('period_id', $openPeriod->id)->where('status', '!=', 'cancelled')->first() : null;

        return view('pages.Appraisal.index', compact('tab', 'tabs', 'counts', 'appraisals', 'status', 'me', 'openPeriod', 'mineInPeriod') + [
            'canCreate' => $user->can('CreateAppraisal') && $openPeriod && !$mineInPeriod,
            'periods'   => \App\Models\AppraisalPeriod::orderByDesc('start_date')->pluck('name', 'id'),
        ]);
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->can('CreateAppraisal'), 403);
        $me = $this->me($request);
        $period = AppraisalService::openPeriod();
        if (!$period) {
            return redirect()->route('appraisal.index')->with('error', 'Belum ada periode appraisal yang dibuka.');
        }
        if ($existing = Appraisal::where('employee_id', $me->id)->where('period_id', $period->id)->where('status', '!=', 'cancelled')->first()) {
            return redirect()->route('appraisal.show', $existing->id)->with('error', 'Anda sudah punya appraisal di periode ini.');
        }

        return view('pages.Appraisal.create', $this->formData($me) + ['period' => $period, 'appraisal' => null]);
    }

    private function formData(Employee $me): array
    {
        return [
            'me'          => $me,
            'position'    => AppraisalService::positionName($me),
            'manager'     => AppraisalService::managerFor($me),
            'mySignature' => $me->signature ? route('useremployeesignature.photo', basename($me->signature)) : null,
        ];
    }

    private function validatedEmployee(Request $request): array
    {
        return $request->validate([
            'rated_position_name' => 'nullable|string|max:150',
            'position_since'      => 'nullable|date|before_or_equal:today',
            'career_target'       => 'required|string|max:3000',
            'career_goal'         => 'required|string|max:500',
            'employee_comment'    => 'nullable|string|max:5000',
            'signature'           => 'nullable|string|max:2000000',
        ], [
            'career_target.required' => 'Isi target/tujuan Anda (Bagian IV).',
            'career_goal.required'   => 'Isi karir yang Anda tuju (Bagian IV).',
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->can('CreateAppraisal'), 403);
        $me = $this->me($request);
        $period = AppraisalService::openPeriod();
        abort_if(!$period, 422, 'Belum ada periode appraisal yang dibuka.');

        $v = $this->validatedEmployee($request);
        $appraisal = $this->service->submit($me, $period, $v, $v['signature'] ?? null);

        return redirect()->route('appraisal.show', $appraisal->id)->with('success', "Appraisal {$appraisal->document_number} diajukan.");
    }

    public function show(Request $request, string $id)
    {
        [$appraisal, $me] = $this->find($request, $id);
        $appraisal->load(['scores', 'approvals.employee', 'manager']);
        $step = $this->service->currentStep($appraisal);
        $canAct = $this->service->canAct($request->user(), $me, $appraisal, $step);
        // Putaran terakhir yang punya langkah (saat revisi, revision_number sudah naik tapi langkahnya belum dibuat)
        $round = (int) $appraisal->approvals->max('revision_number');

        return view('pages.Appraisal.show', [
            'appraisal'   => $appraisal,
            'me'          => $me,
            'step'        => $step,
            'canAct'      => $canAct,
            'isAssessor'  => $canAct && $step && $this->service->isAssessorStep($step),
            'isOwner'     => $appraisal->employee_id === $me->id,
            'steps'       => $appraisal->approvals->where('revision_number', $round)->values(),
            'history'     => $appraisal->approvals->where('revision_number', '<', $round)->groupBy('revision_number'),
            'grades'      => AppraisalGrade::ordered(),
            'mySignature' => $me->signature ? route('useremployeesignature.photo', basename($me->signature)) : null,
            'activities'  => Activity::where('subject_type', Appraisal::class)->where('subject_id', $appraisal->id)
                ->latest()->latest('id')->limit(50)->get(['id', 'event', 'description', 'created_at']),
        ]);
    }

    public function edit(Request $request, string $id)
    {
        [$appraisal, $me] = $this->find($request, $id);
        abort_unless($appraisal->employee_id === $me->id && $appraisal->status === 'revision', 403, 'Hanya karyawan pemilik yang bisa merevisi appraisal yang dikembalikan.');

        return view('pages.Appraisal.edit', $this->formData($me) + [
            'period'    => $appraisal->period,
            'appraisal' => $appraisal,
            'returned'  => $appraisal->approvals()->with('employee')->where('status', 'returned')->latest('acted_at')->first(),
        ]);
    }

    public function update(Request $request, string $id)
    {
        [$appraisal, $me] = $this->find($request, $id);
        $v = $this->validatedEmployee($request);
        $this->service->resubmit($appraisal, $me, $v, $v['signature'] ?? null);

        return redirect()->route('appraisal.show', $appraisal->id)->with('success', 'Appraisal diajukan ulang, persetujuan dimulai lagi dari langkah pertama.');
    }

    public function approve(Request $request, string $id)
    {
        [$appraisal, $me] = $this->find($request, $id);
        $step = $this->service->currentStep($appraisal);
        $assessor = $step && $this->service->isAssessorStep($step);

        $rules = ['signature' => 'nullable|string|max:2000000', 'note' => 'nullable|string|max:1000'];
        if ($assessor) {
            $rules += [
                'scores'              => 'required|array',
                'scores.*'            => 'nullable|integer|between:1,5',
                'include_supervisor'  => 'nullable|boolean',
                'improvement_areas'   => 'required|string|max:3000',
                'strengths'           => 'required|string|max:3000',
                'development_plan'    => 'required|string|max:3000',
                'appraiser_comment'   => 'required|string|max:3000',
                'rated_position_name' => 'nullable|string|max:150',
                'effective_date'      => 'nullable|date',
            ];
        }
        $v = $request->validate($rules, [
            'scores.required'            => 'Beri nilai untuk semua faktor.',
            'improvement_areas.required' => 'Isi bidang yang perlu ditingkatkan (Bagian II).',
            'strengths.required'         => 'Isi bidang yang sudah sangat bagus (Bagian II).',
            'development_plan.required'  => 'Isi rencana pengembangan & pelatihan (Bagian III).',
            'appraiser_comment.required' => 'Isi komentar dan rekomendasi penilai (Bagian V).',
        ]);
        if ($assessor) {
            $v['include_supervisor'] = $request->boolean('include_supervisor');
        }

        $this->service->approve($appraisal, $request->user(), $me, $assessor ? $v : null, $v['signature'] ?? null, $v['note'] ?? null);
        $appraisal->refresh();

        return redirect()->route('appraisal.show', $appraisal->id)->with('success',
            $appraisal->status === 'approved' ? 'Disetujui. Appraisal sudah lengkap dan bisa diunduh.' : 'Disetujui. Appraisal diteruskan ke tahap berikutnya.');
    }

    public function returnRevision(Request $request, string $id)
    {
        [$appraisal, $me] = $this->find($request, $id);
        $v = $request->validate(['return_note' => 'required|string|min:5|max:1000'], [
            'return_note.required' => 'Tulis alasan pengembalian.', 'return_note.min' => 'Alasan minimal 5 karakter.',
        ]);
        $this->service->returnForRevision($appraisal, $request->user(), $me, $v['return_note']);

        return redirect()->route('appraisal.show', $appraisal->id)->with('success', 'Appraisal dikembalikan ke karyawan untuk direvisi.');
    }

    public function cancel(Request $request, string $id)
    {
        [$appraisal, $me] = $this->find($request, $id);
        $this->service->cancel($appraisal, $me);
        return redirect()->route('appraisal.show', $appraisal->id)->with('success', 'Appraisal dibatalkan.');
    }

    /** Gambar tanda tangan satu langkah yang disetujui, atau "employee" untuk tanda tangan karyawan. */
    public function signature(Request $request, string $id, string $approvalId)
    {
        [$appraisal] = $this->find($request, $id);
        $path = $approvalId === 'employee'
            ? $appraisal->submitter_signature_path
            : AppraisalApproval::where('appraisal_id', $appraisal->id)->where('status', 'approved')->findOrFail($approvalId)->signature_path;
        abort_unless($path && Storage::disk('s3')->exists($path), 404);

        return response(Storage::disk('s3')->get($path))
            ->header('Content-Type', 'image/png')
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Cache-Control', 'private, max-age=3600');
    }

    /** PDF hanya setelah disetujui lengkap (atasan, HR, direktur). */
    public function pdf(Request $request, string $id)
    {
        [$appraisal] = $this->find($request, $id);
        abort_unless($appraisal->status === 'approved', 403, 'Appraisal bisa diunduh setelah disetujui lengkap.');
        $appraisal->load(['scores', 'approvals.employee', 'employee', 'company']);

        $image = function (?string $path): ?string {
            try {
                if (!$path || !Storage::disk('s3')->exists($path)) return null;
                return 'data:image/png;base64,' . base64_encode(Storage::disk('s3')->get($path));
            } catch (\Throwable $e) {
                report($e);
                return null;
            }
        };
        $steps = $appraisal->approvals->where('revision_number', $appraisal->revision_number)->where('status', 'approved')
            ->sortBy('sequence')->values()->map(function ($s) use ($image) {
                $s->signatureData = $image($s->signature_path);
                return $s;
            });

        $logo = $appraisal->company?->foto && is_file(public_path('storage/' . $appraisal->company->foto))
            ? public_path('storage/' . $appraisal->company->foto) : null;

        $data = [
            'appraisal' => $appraisal,
            'company'   => $appraisal->company,
            'logo'      => $logo,
            'scores'    => $appraisal->ratedScores(),
            'grades'    => AppraisalGrade::ordered(),
            'steps'     => $steps,
            'employeeSignature' => $image($appraisal->submitter_signature_path) ?? $image($appraisal->employee?->signature),
        ];

        // dompdf tidak mendukung counter(pages): render sekali untuk menghitung halaman, lalu render final
        $draft = Pdf::loadView('documents.appraisal', $data)->setPaper('a4');
        $draft->render();
        $data['totalPages'] = $draft->getDomPDF()->getCanvas()->get_page_count();
        $pdf = Pdf::loadView('documents.appraisal', $data)->setPaper('a4');

        return $pdf->download(str_replace('/', '-', $appraisal->document_number) . '.pdf');
    }
}
