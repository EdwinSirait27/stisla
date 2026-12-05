<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Departments;
use App\Models\Employee;
use App\Models\Grading;
use App\Models\OfferingLetter;
use App\Models\Position;
use App\Models\Stores;
use App\Services\OfferingLetterService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Spatie\Activitylog\Models\Activity;

/**
 * Offering letter untuk kandidat (modul sendiri, terpisah dari Dokumen karena memuat gaji).
 *
 * Akses:
 * - ManageOfferingLetter   : semua offering letter; membuat, mengubah (Draft / dikembalikan), mengajukan, membatalkan,
 *                            mengirim ke kandidat, menghubungkan ke karyawan, mengunggah PDF bertanda tangan.
 * - ViewOfferingLetter     : hanya offering letter miliknya (yang dihubungkan HR ke data karyawannya). Rincian upah
 *                            tidak tampil di halaman (hanya di PDF); bisa unduh PDF dan unggah PDF bertanda tangan.
 * - ApprovalOfferingLetter : offering letter yang mencantumkan dia sebagai approver; menyetujui / mengembalikan saat gilirannya.
 *                            Hanya karyawan dengan permission ini yang bisa dipilih sebagai approver.
 */
class OfferingLetterController extends Controller
{
    public function __construct(private OfferingLetterService $service)
    {
    }

    private function me(Request $r): ?Employee { return $r->user()?->employee; }
    private function canManage(Request $r): bool { return (bool) $r->user()?->can('ManageOfferingLetter'); }
    private function canViewOwn(Request $r): bool { return (bool) $r->user()?->can('ViewOfferingLetter'); }
    private function canApprove(Request $r): bool { return (bool) $r->user()?->can('ApprovalOfferingLetter'); }

    /** Approver (permission ApprovalOfferingLetter) yang tercantum di salah satu putaran surat ini. */
    private function isApproverOf(Request $r, OfferingLetter $l): bool
    {
        $me = $this->me($r);
        return $me && $this->canApprove($r) && $l->approvals()->where('employee_id', $me->id)->exists();
    }

    /** Pemilik surat (permission ViewOfferingLetter, surat dihubungkan ke data karyawannya). */
    private function isOwnerOf(Request $r, OfferingLetter $l): bool
    {
        $me = $this->me($r);
        return $me && $this->canViewOwn($r) && $l->employee_id && $l->employee_id === $me->id;
    }

    private function findLetter(Request $r, string $id): OfferingLetter
    {
        $l = OfferingLetter::with(['company', 'grading', 'submitter', 'approvals.employee', 'employee'])->findOrFail($id);
        abort_unless($this->canManage($r) || $this->isOwnerOf($r, $l) || $this->isApproverOf($r, $l), 403, 'Anda tidak terlibat dalam offering letter ini.');
        return $l;
    }

    /** Batasi query ke surat yang boleh dilihat: semua (Manage), miliknya (View), yang mencantumkan dia sebagai approver (Approval). */
    private function scope(Request $r)
    {
        $me = $this->me($r);
        $own = $this->canViewOwn($r);
        $approve = $this->canApprove($r);

        return fn($q) => $this->canManage($r) ? $q : $q->where(function ($w) use ($me, $own, $approve) {
            if (!$me || (!$own && !$approve)) return $w->whereRaw('1 = 0');
            if ($own) $w->orWhere('employee_id', $me->id);
            if ($approve) $w->orWhereHas('approvals', fn($a) => $a->where('employee_id', $me->id));
        });
    }

    public function index(Request $request)
    {
        $me = $this->me($request);
        $viewAll = $this->canManage($request);
        $approve = $this->canApprove($request) && $me;
        abort_unless($viewAll || $this->canViewOwn($request) || $approve, 403,
            'Offering letter butuh permission ManageOfferingLetter, ViewOfferingLetter, atau ApprovalOfferingLetter.');

        $base = fn() => $this->scope($request)(OfferingLetter::query());
        $view = $request->query('view', !$viewAll && $approve && OfferingLetterService::myTurnQuery($me)->exists() ? 'my_turn' : '');
        if ($view === 'my_turn' && !$approve) $view = '';
        if ($view === 'activity' && !$viewAll) $view = '';

        $list = $base()->with(['company:id,name', 'approvals.employee:id,employee_name'])
            ->when($view === 'my_turn' && $approve, fn($q) => $q->whereIn('id', OfferingLetterService::myTurnQuery($me)->select('id')))
            ->when(in_array($view, ['Draft', 'Pending', 'Revision', 'Issued', 'Cancelled'], true), fn($q) => $q->where('status', $view))
            ->when($view === '', fn($q) => $q->where('status', '!=', 'Cancelled'))
            // Riwayat aktivitas tidak menampilkan daftar surat (lihat $activities)
            ->when($view === 'activity', fn($q) => $q->whereRaw('1 = 0'))
            ->when($request->filled('type'), fn($q) => $q->where('letter_type', $request->query('type')))
            ->when($request->filled('company'), fn($q) => $q->where('company_id', $request->query('company')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $t = '%' . str_replace(['%', '_'], ['\%', '\_'], $request->query('q')) . '%';
                $q->where(fn($w) => $w->where('letter_number', 'like', $t)->orWhere('candidate_name', 'like', $t));
            })
            ->orderByRaw("FIELD(status, 'Pending', 'Revision', 'Draft', 'Issued', 'Cancelled')")->orderByDesc('created_at')
            ->paginate(20)->withQueryString();

        $byStatus = $base()->select('status', DB::raw('COUNT(*) AS c'))->groupBy('status')->pluck('c', 'status');
        $positions = Position::whereIn('id', $list->getCollection()->pluck('position_ids')->flatten()->unique())->pluck('name', 'id');

        return view('pages.offering-letter.index', [
            'letters'   => $list,
            'positions' => $positions,
            'view'      => $view,
            'me'        => $me,
            'viewAll'   => $viewAll,
            'canManage' => $viewAll,
            'canApprove' => (bool) $approve,
            // Hanya pemilik (ViewOfferingLetter tanpa Manage / Approval): daftar sederhana surat miliknya
            'ownerOnly' => !$viewAll && !$approve,
            'stats'     => [
                'my_turn' => $approve ? OfferingLetterService::myTurnQuery($me)->count() : 0,
                'pending' => (int) ($byStatus['Pending'] ?? 0),
                'draft'   => (int) ($byStatus['Draft'] ?? 0) + (int) ($byStatus['Revision'] ?? 0),
                'issued'  => (int) ($byStatus['Issued'] ?? 0),
            ],
            'companies' => $viewAll ? Company::orderBy('name')->pluck('name', 'id') : collect(),
            'activities' => $view === 'activity' ? $this->activityLog($request) : null,
        ]);
    }

    /** Aktivitas alur offering letter (log_name "offering_letter"). Label untuk filter & tampilan. */
    public const ACTIVITY_EVENTS = [
        'submitted'         => 'Diajukan',
        'step_approved'     => 'Disetujui approver',
        'issued'            => 'Terbit',
        'returned'          => 'Dikembalikan',
        'cancelled'         => 'Dibatalkan',
        'delivery_updated'  => 'Data pengiriman diubah',
        'sent_to_candidate' => 'Dikirim ke kandidat',
        'signed_uploaded'   => 'PDF bertanda tangan diunggah',
        'employee_linked'   => 'Dihubungkan ke karyawan',
        'transferred'       => 'Dipindahkan ke karyawan',
    ];

    /**
     * Riwayat aktivitas seluruh offering letter (ManageOfferingLetter).
     * Hanya event alur; perubahan data mentah (created/updated) tidak ditampilkan.
     */
    private function activityLog(Request $request)
    {
        $event = $request->query('event');

        return Activity::query()
            ->where('log_name', 'offering_letter')
            ->where('subject_type', OfferingLetter::class)
            ->whereIn('event', array_keys(self::ACTIVITY_EVENTS))
            ->when($event && array_key_exists($event, self::ACTIVITY_EVENTS), fn($q) => $q->where('event', $event))
            ->when($request->filled('q'), function ($q) use ($request) {
                $t = '%' . str_replace(['%', '_'], ['\%', '\_'], $request->query('q')) . '%';
                $q->where('description', 'like', $t);
            })
            ->when($request->filled('company'), fn($q) => $q->whereIn('subject_id', OfferingLetter::where('company_id', $request->query('company'))->select('id')))
            ->when($request->filled('from'), fn($q) => $q->whereDate('created_at', '>=', $request->query('from')))
            ->when($request->filled('until'), fn($q) => $q->whereDate('created_at', '<=', $request->query('until')))
            ->with(['subject:id,letter_number,candidate_name', 'causer.employee:id,employee_name'])
            ->latest()->latest('id')
            ->paginate(30)->withQueryString();
    }

    private function formData(?OfferingLetter $letter = null): array
    {
        return [
            'letter'      => $letter,
            'companies'   => Company::orderBy('name')->pluck('name', 'id'),
            'gradings'    => Grading::orderBy('grading_name')->pluck('grading_name', 'id'),
            'positions'   => Position::orderBy('name')->pluck('name', 'id'),
            'departments' => Departments::orderBy('department_name')->pluck('department_name', 'id'),
            'stores'      => Stores::whereNotNull('name')->orderBy('name')->pluck('name', 'id'),
            'people'      => DB::table('employees_tables as e')->leftJoin('position_tables as p', 'p.id', '=', 'e.position_id')
                ->whereIn('e.id', OfferingLetterService::approverEmployeeIds())
                ->where('e.status', 'Active')->whereNull('e.deleted_at')->orderBy('e.employee_name')
                ->get(['e.id', 'e.employee_name', 'e.employee_pengenal', 'p.name as position'])
                ->map(fn($e) => ['id' => $e->id, 'name' => $e->employee_name, 'sub' => trim(($e->position ?? '') . ($e->employee_pengenal ? ', NIP ' . $e->employee_pengenal : ''), ', ')])
                ->values(),
        ];
    }

    public function create(Request $request)
    {
        abort_unless($this->canManage($request), 403, 'Membuat offering letter butuh permission ManageOfferingLetter.');
        return view('pages.offering-letter.create', $this->formData());
    }

    /** $full = semua field bisa diisi (buat baru atau masih Draft); saat dikembalikan, perusahaan & jenis tetap. */
    private function validated(Request $request, ?string $type, bool $full): array
    {
        $request->merge(collect(OfferingLetter::SALARY_FIELDS)->mapWithKeys(fn($f) => [$f => $request->filled($f) ? preg_replace('/\D/', '', (string) $request->input($f)) : null])->all());
        // Komponen tambahan: baris kosong (tanpa nama dan nominal) dibuang, nominal disimpan sebagai angka
        $request->merge(['wage_components' => collect((array) $request->input('wage_components', []))
            ->filter(fn($c) => is_array($c))
            ->map(fn($c) => ['name' => trim((string) ($c['name'] ?? '')), 'amount' => ($d = preg_replace('/\D/', '', (string) ($c['amount'] ?? ''))) === '' ? null : $d, 'unit' => $c['unit'] ?? null])
            ->reject(fn($c) => $c['name'] === '' && $c['amount'] === null)
            ->values()->all()]);
        $type = $full ? $request->input('letter_type') : $type;

        $data = $request->validate(array_filter([
            'company_id'         => $full ? ['required', Rule::exists('company_tables', 'id')] : null,
            'letter_type'        => $full ? ['required', Rule::in(OfferingLetterService::TYPES)] : null,
            'candidate_name'     => ['required', 'string', 'max:150'],
            'candidate_email'    => ['required', 'email:rfc', 'max:255'],
            'candidate_date_of_birth' => ['required', 'date', 'before:today', 'after:1940-01-01'],
            'candidate_phone'    => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
            'candidate_address'  => ['nullable', 'string', 'max:255'],
            'join_date'          => ['required', 'date'],
            'point_of_hire'      => ['required', 'string', 'max:255'],
            'grading_id'         => ['nullable', Rule::exists('grading', 'id')],
            'position_ids'       => ['required', 'array', 'min:1', 'max:10'],
            'position_ids.*'     => [Rule::exists('position_tables', 'id')],
            'department_ids'     => ['nullable', 'array', 'max:10'],
            'department_ids.*'   => [Rule::exists('departments_tables', 'id')],
            'store_ids'          => ['nullable', 'array', 'max:20'],
            'store_ids.*'        => [Rule::exists('stores_tables', 'id')],
            'daily_rate'         => $type === 'DW' ? ['required', 'numeric', 'min:1', 'max:9999999999'] : ['nullable'],
            'basic_salary'       => $type === 'On Job Training' ? ['required', 'numeric', 'min:1', 'max:9999999999'] : ['nullable'],
            'position_allowance' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'wage_components'          => ['nullable', 'array', 'max:' . OfferingLetter::MAX_WAGE_COMPONENTS],
            'wage_components.*.name'   => ['required', 'string', 'max:80', 'distinct:ignore_case'],
            'wage_components.*.amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'wage_components.*.unit'   => ['required', Rule::in(array_keys(OfferingLetter::WAGE_UNITS))],
            'approvers'          => ['required', 'array', 'min:1', 'max:' . OfferingLetterService::MAX_APPROVERS],
            'approvers.*'        => ['distinct', Rule::exists('employees_tables', 'id')->where('status', 'Active')->whereNull('deleted_at'), Rule::in(OfferingLetterService::approverEmployeeIds())],
            'notes'              => ['nullable', 'string', 'max:2000'],
        ]), $this->candidateMessages() + [
            'company_id.required'     => 'Pilih perusahaan penerbit.',
            'letter_type.required'    => 'Pilih jenis penawaran (DW atau On Job Training).',
            'candidate_name.required' => 'Nama kandidat wajib diisi.',
            'candidate_phone.regex'   => 'Nomor telepon hanya boleh berisi angka, spasi, +, -, atau tanda kurung.',
            'join_date.required'      => 'Tanggal bergabung wajib diisi.',
            'point_of_hire.required'  => 'Point of hire wajib diisi.',
            'position_ids.required'   => 'Pilih minimal satu jabatan.',
            'daily_rate.required'     => 'Daily rate wajib diisi untuk DW.',
            'daily_rate.min'          => 'Daily rate harus lebih dari 0.',
            'basic_salary.required'   => 'Gaji pokok wajib diisi untuk On Job Training.',
            'basic_salary.min'        => 'Gaji pokok harus lebih dari 0.',
            'wage_components.max'               => 'Maksimal ' . OfferingLetter::MAX_WAGE_COMPONENTS . ' komponen upah tambahan.',
            'wage_components.*.name.required'   => 'Komponen upah tambahan nomor :position belum diberi nama.',
            'wage_components.*.name.distinct'   => 'Nama komponen upah tidak boleh sama.',
            'wage_components.*.unit.*'          => 'Satuan komponen upah tidak valid.',
            'approvers.required'      => 'Pilih minimal satu approver.',
            'approvers.max'           => 'Maksimal ' . OfferingLetterService::MAX_APPROVERS . ' approver.',
            'approvers.*.distinct'    => 'Approver tidak boleh dipilih dua kali.',
            'approvers.*.exists'      => 'Approver harus karyawan aktif.',
            'approvers.*.in'          => 'Approver harus karyawan yang punya permission ApprovalOfferingLetter.',
        ]);

        return array_map(fn($v) => $v === '' ? null : $v, $data);
    }

    public function store(Request $request)
    {
        abort_unless($this->canManage($request) && $this->me($request), 403, 'Membuat offering letter butuh permission ManageOfferingLetter.');
        $letter = $this->service->store($this->validated($request, null, true), $this->me($request));

        return redirect()->route('offeringletter.show', $letter->id)->with('success', "Offering letter {$letter->letter_number} disimpan sebagai Draft. Periksa lalu ajukan untuk persetujuan.");
    }

    public function show(Request $request, string $id)
    {
        $l = $this->findLetter($request, $id);
        $me = $this->me($request);
        $canManage = $this->canManage($request);
        $isOwner = $this->isOwnerOf($request, $l);
        // Rincian upah & catatan internal persetujuan: HR dan approver. Pemilik (ViewOfferingLetter) melihat upah di PDF saja.
        $internal = $canManage || $this->isApproverOf($request, $l);

        // Langkah per putaran (terbaru dulu) untuk panel persetujuan & riwayat putaran sebelumnya
        $rounds = $l->approvals->toBase()->sortBy('sequence')->groupBy('round')->sortKeysDesc();

        return view('pages.offering-letter.show', [
            'l'           => $l,
            'positions'   => $l->positionNames(),
            'departments' => $l->departmentNames(),
            'stores'      => $l->storeNames(),
            'planned'     => Employee::whereIn('id', $l->approver_ids ?? [])->pluck('employee_name', 'id'),
            'rounds'      => $rounds,
            'canManage'   => $canManage,
            'canEdit'     => $canManage && in_array($l->status, OfferingLetter::EDITABLE, true),
            'canCancel'   => $canManage && in_array($l->status, ['Draft', 'Pending', 'Revision'], true),
            'myTurn'      => $me && $this->canApprove($request) && $l->currentApproverId() === $me->id,
            'isOwner'     => $isOwner,
            'internal'    => $internal,
            'canUpload'   => $canManage || $isOwner,
            'linkOptions' => $canManage && $l->status === 'Issued' && !$l->isTransferred() ? $this->service->employeeMatches($l) : null,
            'transfer'    => $canManage && $l->status === 'Issued' ? [
                'blockers' => $this->service->transferBlockers($l),
                'salary'   => $this->service->salaryFromLetter($l),
                'employeeHash' => $l->isTransferred() && ($uid = \App\Models\User::where('employee_id', $l->employee_id)->value('id'))
                    ? substr(hash('sha256', $uid . env('APP_KEY')), 0, 8) : null,
            ] : null,
            'activities'  => $internal ? Activity::where('subject_type', OfferingLetter::class)->where('subject_id', $l->id)->latest()->limit(30)->get(['description', 'created_at']) : collect(),
        ]);
    }

    public function edit(Request $request, string $id)
    {
        abort_unless($this->canManage($request), 403);
        $l = $this->findLetter($request, $id);
        if (!in_array($l->status, OfferingLetter::EDITABLE, true)) {
            return redirect()->route('offeringletter.show', $id)->with('error', 'Hanya offering letter Draft atau yang dikembalikan yang bisa diubah.');
        }
        return view('pages.offering-letter.edit', $this->formData($l));
    }

    public function update(Request $request, string $id)
    {
        abort_unless($this->canManage($request), 403);
        $l = $this->findLetter($request, $id);
        // Draft: semua field bisa diubah, termasuk perusahaan & jenis (nomor surat ikut menyesuaikan)
        $this->service->update($l, $this->validated($request, $l->letter_type, $l->status === 'Draft'));

        return redirect()->route('offeringletter.show', $id)->with('success', 'Perubahan offering letter disimpan.'
            . ($l->status === 'Revision' ? ' Ajukan ulang supaya persetujuan dimulai lagi dari approver pertama.' : ''));
    }

    public function submit(Request $request, string $id)
    {
        abort_unless($this->canManage($request) && $this->me($request), 403, 'Mengajukan offering letter butuh permission ManageOfferingLetter.');
        $l = $this->service->submit($this->findLetter($request, $id), $this->me($request));

        return redirect()->route('offeringletter.show', $id)->with('success', trim('Diajukan. ' . $l->status_label . '. ' . $this->service->lastMailNotice()));
    }

    public function approve(Request $request, string $id)
    {
        abort_unless($this->me($request) && $this->canApprove($request), 403, 'Menyetujui offering letter butuh permission ApprovalOfferingLetter.');
        $data = $request->validate(['note' => 'nullable|string|max:1000']);
        $l = $this->service->approve($this->findLetter($request, $id), $this->me($request), $data['note'] ?? null);

        return redirect()->route('offeringletter.show', $id)->with('success', $l->status === 'Issued'
            ? 'Disetujui. Semua approver sudah menyetujui, offering letter terbit.'
            : trim('Disetujui. ' . $l->status_label . '. ' . $this->service->lastMailNotice()));
    }

    public function returnDraft(Request $request, string $id)
    {
        abort_unless($this->me($request) && $this->canApprove($request), 403, 'Mengembalikan offering letter butuh permission ApprovalOfferingLetter.');
        $data = $request->validate(['note' => 'required|string|min:5|max:1000'], ['note.required' => 'Tulis alasan pengembalian.', 'note.min' => 'Alasan terlalu singkat.']);
        $this->service->returnForRevision($this->findLetter($request, $id), $this->me($request), $data['note']);

        return redirect()->route('offeringletter.show', $id)->with('success', 'Dikembalikan ke HR untuk diperbaiki.');
    }

    public function cancel(Request $request, string $id)
    {
        abort_unless($this->canManage($request) && $this->me($request), 403);
        $this->service->cancel($this->findLetter($request, $id), $this->me($request));

        return redirect()->route('offeringletter.show', $id)->with('success', 'Offering letter dibatalkan.');
    }

    /**
     * PDF. Sebelum terbit: pratinjau di browser dengan watermark DRAFT.
     * Sudah terbit: diunduh, terkunci password tanggal lahir kandidat (YYYYMMDD).
     */
    public function pdf(Request $request, string $id)
    {
        $l = $this->findLetter($request, $id);
        $name = OfferingLetterService::pdfFileName($l);
        if ($l->status !== 'Issued') {
            return $this->service->pdf($l)->stream($name);
        }
        if (!$l->pdfPassword()) {
            return redirect()->route('offeringletter.show', $id)->with('error', 'Isi tanggal lahir kandidat dulu di panel Kirim ke kandidat. PDF yang sudah terbit dikunci dengan password tanggal lahir (YYYYMMDD).');
        }
        $output = $this->service->protectedPdf($l);

        return response($output, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
            'Content-Length'      => strlen($output),
            'Cache-Control'       => 'private, no-store',
        ]);
    }

    /** Ubah email / tanggal lahir kandidat setelah terbit (tidak tercetak di surat). */
    public function delivery(Request $request, string $id)
    {
        abort_unless($this->canManage($request) && $this->me($request), 403);
        $data = $request->validate([
            'candidate_email'         => ['required', 'email:rfc', 'max:255'],
            'candidate_date_of_birth' => ['required', 'date', 'before:today', 'after:1940-01-01'],
        ], $this->candidateMessages());
        $this->service->updateDelivery($this->findLetter($request, $id), $data, $this->me($request));

        return redirect()->route('offeringletter.show', $id)->with('success', 'Email dan tanggal lahir kandidat disimpan.');
    }

    /** Kirim PDF berpassword ke email kandidat (queue). */
    public function sendToCandidate(Request $request, string $id)
    {
        abort_unless($this->canManage($request) && $this->me($request), 403);
        $l = $this->service->sendToCandidate($this->findLetter($request, $id), $this->me($request));

        return redirect()->route('offeringletter.show', $id)->with('success', "Offering letter dikirim ke {$l->candidate_email}. Password PDF: tanggal lahir kandidat (YYYYMMDD).");
    }

    /** Unggah PDF hasil tanda tangan fisik (scan) setelah terbit; menggantikan unggahan sebelumnya. */
    public function uploadSigned(Request $request, string $id)
    {
        abort_unless($this->me($request), 403);
        $letter = $this->findLetter($request, $id);
        abort_unless($this->canManage($request) || $this->isOwnerOf($request, $letter), 403, 'PDF bertanda tangan hanya bisa diunggah oleh HR atau pemilik offering letter ini.');
        $max = OfferingLetter::MAX_SIGNED_KB;
        $request->validate([
            'signed_pdf' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', "max:{$max}"],
        ], [
            'signed_pdf.required'  => 'Pilih file PDF yang sudah ditandatangani.',
            'signed_pdf.uploaded'  => 'File gagal diunggah. Ukurannya mungkin melebihi batas server.',
            'signed_pdf.file'      => 'File gagal diunggah.',
            'signed_pdf.mimes'     => 'File harus berformat PDF.',
            'signed_pdf.mimetypes' => 'File harus berformat PDF.',
            'signed_pdf.max'       => 'Ukuran PDF maksimal ' . ($max / 1024) . ' MB.',
        ]);
        $l = $this->service->uploadSigned($letter, $request->file('signed_pdf'), $this->me($request));

        return redirect()->route('offeringletter.show', $id)->with('success', "PDF bertanda tangan untuk {$l->candidate_name} tersimpan.");
    }

    /** Hubungkan offering letter yang sudah terbit ke data karyawan (pemiliknya); kosong = lepaskan. */
    public function linkEmployee(Request $request, string $id)
    {
        abort_unless($this->canManage($request) && $this->me($request), 403);
        $data = $request->validate([
            'employee_id' => ['nullable', Rule::exists('employees_tables', 'id')->whereNull('deleted_at')],
        ], ['employee_id.exists' => 'Karyawan tidak ditemukan.']);
        $l = $this->service->linkEmployee($this->findLetter($request, $id), $data['employee_id'] ?? null, $this->me($request));

        return redirect()->route('offeringletter.show', $id)->with('success', $l->employee
            ? "Offering letter dihubungkan ke {$l->employee->employee_name}. Ia bisa membuka, mengunduh PDF, dan mengunggah PDF bertanda tangan dari akunnya."
            : 'Hubungan ke karyawan dilepas.');
    }

    /**
     * Transfer kandidat menjadi karyawan (status Active) beserta user dan Employee Salary.
     * Syarat: ManageOfferingLetter, surat terbit, PDF bertanda tangan sudah diunggah, belum ditransfer.
     */
    public function transfer(Request $request, string $id)
    {
        abort_unless($this->canManage($request) && $this->me($request), 403, 'Transfer ke karyawan butuh permission ManageOfferingLetter.');
        $r = $this->service->transferToEmployee($this->findLetter($request, $id), $this->me($request));
        $e = $r['employee'];

        return redirect()->route('offeringletter.show', $id)->with('success', trim(
            "{$e->employee_name} sekarang karyawan Active dengan NIP {$e->employee_pengenal} ({$e->status_employee}). Username dan password awal = NIP. Gaji masuk Employee Salary mulai " . \Carbon\Carbon::parse($e->getRawOriginal('join_date'))->locale('id')->translatedFormat('d F Y') . '.'
            . ($r['unmapped'] ? ' Tidak ada kolomnya di Employee Salary, isi manual bila perlu: ' . implode(', ', $r['unmapped']) . '.' : '')
            . ' Lengkapi NIK, bank, BPJS, dan data pribadi lain di data karyawan.'
        ));
    }

    /** Lihat PDF bertanda tangan (dibuka di browser). Siapa pun yang boleh membuka offering letter ini. */
    public function signedPdf(Request $request, string $id)
    {
        $l = $this->findLetter($request, $id);
        $disk = Storage::disk('s3');
        if (!$l->signed_file_path || !$disk->exists($l->signed_file_path)) {
            return redirect()->route('offeringletter.show', $id)->with('error', 'PDF bertanda tangan belum diunggah atau filenya tidak ditemukan.');
        }

        return $disk->response($l->signed_file_path, OfferingLetterService::signedFileName($l), [
            'Content-Type'  => 'application/pdf',
            'Cache-Control' => 'private, no-store',
        ], $request->boolean('download') ? 'attachment' : 'inline');
    }

    private function candidateMessages(): array
    {
        return [
            'candidate_email.required'         => 'Email kandidat wajib diisi; PDF yang sudah terbit dikirim ke email ini.',
            'candidate_email.email'            => 'Format email kandidat tidak valid.',
            'candidate_date_of_birth.required' => 'Tanggal lahir kandidat wajib diisi; dipakai sebagai password PDF (YYYYMMDD).',
            'candidate_date_of_birth.before'   => 'Tanggal lahir kandidat harus sebelum hari ini.',
            'candidate_date_of_birth.after'    => 'Tanggal lahir kandidat tidak valid.',
        ];
    }
}
