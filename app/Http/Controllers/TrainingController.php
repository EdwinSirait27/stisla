<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Departments;
use App\Models\Position;
use App\Models\SopScope;
use App\Models\Stores;
use App\Models\Training;
use App\Models\TrainingAssignment;
use App\Models\TrainingAttachment;
use App\Models\TrainingAttempt;
use App\Models\TrainingQuestion;
use App\Services\SopScopeResolver;
use App\Services\TrainingService;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/**
 * Modul Training (web).
 * - ManageTraining : buat, ubah, terbitkan, arsipkan, atur penerima, beri kesempatan ulang kuis.
 * - ViewTraining   : lihat semua training & laporan penyelesaian.
 * - Karyawan       : mempelajari & menyelesaikan training yang ditujukan kepadanya (tanpa permission).
 */
class TrainingController extends Controller
{
    public function __construct(private TrainingService $service, private SopScopeResolver $resolver)
    {
    }

    private static function manage($user): bool
    {
        return $user->can('ManageTraining');
    }

    private static function viewAll($user): bool
    {
        return $user->can('ManageTraining') || $user->can('ViewTraining');
    }

    // ── Daftar ──────────────────────────────────────────────────────

    public function index(Request $request)
    {
        $user = $request->user();
        $viewAll = self::viewAll($user);
        $tab = $request->input('tab', 'mine');
        if ($tab === 'all' && !$viewAll) $tab = 'mine';
        // Riwayat aktivitas seluruh training: hanya ManageTraining
        if ($tab === 'activity' && !self::manage($user)) $tab = 'mine';
        $q = trim((string) $request->input('q'));
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
        $status = (string) $request->input('status');

        $mine = TrainingAssignment::with(['training' => fn($t) => $t->withCount('questions')])
            ->active()->where('employee_id', $user->employee_id ?? '-')
            ->whereHas('training', fn($t) => $t->where('status', 'published'));
        $counts = [
            'mine_total'   => (clone $mine)->count(),
            'mine_open'    => (clone $mine)->whereNull('completed_at')->count(),
            'mine_overdue' => (clone $mine)->whereNull('completed_at')->where('due_at', '<', today())->count(),
        ];

        if ($tab === 'activity') {
            $list = $this->activityLog($request);
            $progress = [];
        } elseif ($tab === 'mine') {
            $list = $mine
                ->when($q !== '', fn($x) => $x->whereHas('training', fn($t) => $t->where(fn($w) => $w->where('title', 'like', $like)->orWhere('code', 'like', $like)->orWhere('category', 'like', $like))))
                ->when($status === 'open', fn($x) => $x->whereNull('completed_at'))
                ->when($status === 'done', fn($x) => $x->whereNotNull('completed_at'))
                ->orderByRaw('completed_at IS NOT NULL')->orderByRaw('due_at IS NULL')->orderBy('due_at')->orderByDesc('assigned_at')
                ->paginate(20)->withQueryString();
            $progress = [];
        } else {
            $list = Training::withCount('questions')->with('editor.employee:id,employee_name')
                ->when($q !== '', fn($x) => $x->where(fn($w) => $w->where('title', 'like', $like)->orWhere('code', 'like', $like)->orWhere('category', 'like', $like)))
                ->when(in_array($status, array_keys(Training::STATUS_LABELS), true), fn($x) => $x->where('status', $status))
                ->when($request->filled('category'), fn($x) => $x->where('category', $request->category))
                ->orderByRaw("FIELD(status, 'published', 'draft', 'archived')")->orderByDesc('updated_at')
                ->paginate(20)->withQueryString();
            $progress = collect($list->items())->mapWithKeys(fn($t) => [$t->id => TrainingService::summary($t->id)])->all();
        }

        $overall = $viewAll ? [
            'published' => Training::where('status', 'published')->count(),
            'draft'     => Training::where('status', 'draft')->count(),
            'overdue'   => TrainingAssignment::active()->whereNull('completed_at')->where('due_at', '<', today())
                ->whereHas('training', fn($t) => $t->where('status', 'published'))->count(),
            'completed_30' => TrainingAssignment::active()->where('completed_at', '>=', now()->subDays(30))->count(),
        ] : null;

        return view('pages.Training.index', [
            'tab'        => $tab,
            'list'       => $list,
            'counts'     => $counts,
            'overall'    => $overall,
            'progress'   => $progress,
            'viewAll'    => $viewAll,
            'manage'     => self::manage($user),
            'status'     => $status,
            'categories' => $viewAll ? Training::whereNotNull('category')->distinct()->orderBy('category')->pluck('category') : collect(),
            'hasEmployee'=> (bool) $user->employee_id,
        ]);
    }

    /** Aktivitas training (log_name "training"). Label untuk filter & tampilan. */
    public const ACTIVITY_EVENTS = [
        'created'    => 'Dibuat',
        'updated'    => 'Diubah',
        'published'  => 'Diterbitkan',
        'archived'   => 'Diarsipkan',
        'deleted'    => 'Draf dihapus',
        'assigned'   => 'Penerima ditambah',
        'unassigned' => 'Penerima dikeluarkan',
        'reset'      => 'Kuis diulang',
        'completed'  => 'Diselesaikan karyawan',
    ];

    /** Riwayat aktivitas seluruh training (ManageTraining), terbaru dulu. */
    private function activityLog(Request $request)
    {
        $event = $request->query('event');
        $t = '%' . str_replace(['%', '_'], ['\\%', '\\_'], trim((string) $request->query('q'))) . '%';

        return Activity::query()
            ->where('log_name', 'training')
            ->where('subject_type', Training::class)
            ->when($event && array_key_exists($event, self::ACTIVITY_EVENTS), fn($q) => $q->where('event', $event))
            ->when($request->filled('q'), fn($q) => $q->where(fn($w) => $w->where('description', 'like', $t)
                ->orWhereIn('subject_id', Training::where('code', 'like', $t)->orWhere('title', 'like', $t)->select('id'))
                ->orWhereHas('causer.employee', fn($e) => $e->where('employee_name', 'like', $t))))
            ->when($request->filled('category'), fn($q) => $q->whereIn('subject_id', Training::where('category', $request->query('category'))->select('id')))
            ->when($request->filled('from'), fn($q) => $q->whereDate('created_at', '>=', $request->query('from')))
            ->when($request->filled('until'), fn($q) => $q->whereDate('created_at', '<=', $request->query('until')))
            ->with(['subject:id,code,title,status', 'causer.employee:id,employee_name'])
            ->latest()->latest('id')
            ->paginate(30)->withQueryString();
    }

    // ── Buat & ubah ─────────────────────────────────────────────────

    public function create(Request $request)
    {
        abort_unless(self::manage($request->user()), 403);
        return view('pages.Training.form', $this->formData(null));
    }

    public function store(Request $request)
    {
        abort_unless(self::manage($request->user()), 403);
        $data = $this->validated($request, null);
        $training = $this->service->save(null, $data, $request->user());

        return $this->afterSave($request, $training, 'Draf training disimpan.');
    }

    public function edit(Request $request, Training $training)
    {
        abort_unless(self::manage($request->user()), 403);
        abort_if($training->status === 'archived', 403, 'Training yang diarsipkan tidak bisa diubah. Aktifkan lagi dulu.');
        return view('pages.Training.form', $this->formData($training));
    }

    public function update(Request $request, Training $training)
    {
        abort_unless(self::manage($request->user()), 403);
        $data = $this->validated($request, $training);
        $training = $this->service->save($training, $data, $request->user());

        return $this->afterSave($request, $training, $training->status === 'published'
            ? (!empty($data['retake']) ? 'Perubahan disimpan. Semua penerima diminta mengulang training ini.' : 'Perubahan disimpan dan langsung terlihat oleh penerima.')
            : 'Draf training disimpan.');
    }

    private function afterSave(Request $request, Training $training, string $message)
    {
        if ($request->input('action') === 'publish' && $training->status === 'draft') {
            try {
                $total = $this->service->publish($training, $request->user());
            } catch (ValidationException $e) {
                return redirect()->route('training.edit', $training->id)->withErrors($e->errors())
                    ->with('warning', 'Draf tersimpan, tapi belum bisa diterbitkan.');
            }
            return redirect()->route('training.show', $training->id)->with('success', "Training diterbitkan ke {$total} karyawan. Mereka mendapat notifikasi di aplikasi.");
        }
        if ($training->status === 'published') {
            // Scope bisa berubah: cocokkan ulang penerima
            $r = $this->service->sync($training, $request->user());
            if ($r['added'] || $r['removed']) {
                $message .= " Penerima: {$r['added']} ditambahkan, {$r['removed']} dikeluarkan.";
            }
            return redirect()->route('training.show', $training->id)->with('success', $message);
        }

        return redirect()->route('training.edit', $training->id)->with('success', $message);
    }

    private function formData(?Training $training): array
    {
        return [
            'training'    => $training?->load(['scopes', 'attachments', 'questions']),
            'companies'   => Company::orderBy('name')->pluck('name', 'id'),
            'departments' => Departments::orderBy('department_name')->pluck('department_name', 'id'),
            'stores'      => Stores::orderBy('name')->pluck('name', 'id'),
            'positions'   => Position::orderBy('name')->pluck('name', 'id'),
            'people'      => $this->people(),
            'statuses'    => SopScope::EMPLOYEE_STATUSES,
            'categories'  => Training::whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'summary'     => $training && $training->status === 'published' ? TrainingService::summary($training->id) : null,
        ];
    }

    private function people(): array
    {
        return DB::table('employees_tables as e')
            ->leftJoin('position_tables as p', 'p.id', '=', 'e.position_id')
            ->where('e.status', 'Active')->whereNull('e.deleted_at')
            ->orderBy('e.employee_name')
            ->get(['e.id', 'e.employee_name as name', 'p.name as position'])
            ->map(fn($e) => ['id' => $e->id, 'label' => $e->name . ($e->position ? ' - ' . $e->position : '')])
            ->all();
    }

    private function validated(Request $request, ?Training $training): array
    {
        $active = Rule::exists('employees_tables', 'id')->where('status', 'Active');
        $ids = fn(string $table) => ['uuid', Rule::exists($table, 'id')];

        $v = $request->validate([
            'title'               => 'required|string|max:255',
            'category'            => 'nullable|string|max:100',
            'summary'             => 'nullable|string|max:2000',
            'content_type'        => ['required', Rule::in(['editor', 'file'])],
            'body'                => 'nullable|string|max:2000000',
            'content_file'        => 'nullable|file|mimes:pdf,docx|max:15360',
            'passing_score'       => 'required|integer|between:1,100',
            'max_attempts'        => 'nullable|integer|between:1,20',
            'shuffle'             => 'nullable|boolean',
            'due_days'            => 'nullable|integer|between:1,365',
            'duration_minutes'    => 'nullable|integer|between:1,600',
            'retake'              => 'nullable|boolean',
            'questions'           => 'nullable|array|max:' . TrainingService::MAX_QUESTIONS,
            'questions.*.id'      => 'nullable|uuid',
            'questions.*.question'=> 'required|string|max:1000',
            'questions.*.options' => 'required|array|min:' . TrainingQuestion::MIN_OPTIONS . '|max:' . TrainingQuestion::MAX_OPTIONS,
            'questions.*.options.*' => 'required|string|max:300',
            'questions.*.correct' => 'required|integer|min:0',
            'questions.*.explanation' => 'nullable|string|max:1000',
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
            'attachments'         => 'nullable|array|max:' . TrainingService::MAX_ATTACHMENTS,
            'attachments.*'       => 'file|mimes:' . implode(',', array_keys(TrainingAttachment::MIMES)) . '|max:15360',
            'remove_attachments'  => 'nullable|array',
            'remove_attachments.*'=> 'uuid',
            'links'               => 'nullable|array|max:' . TrainingService::MAX_ATTACHMENTS,
            'links.*.title'       => 'nullable|string|max:255',
            'links.*.url'         => 'nullable|url:http,https|max:500',
            'action'              => ['nullable', Rule::in(['save', 'publish'])],
        ], [
            'title.required'          => 'Judul training wajib diisi.',
            'content_file.mimes'      => 'File materi harus PDF atau Word (.docx).',
            'content_file.max'        => 'File materi maksimal 15 MB.',
            'attachments.*.mimes'     => 'Lampiran harus foto, PDF, Word, Excel, PowerPoint, atau video MP4.',
            'attachments.*.max'       => 'Setiap lampiran maksimal 15 MB. Video yang lebih besar: unggah ke YouTube / Google Drive lalu tambahkan sebagai tautan.',
            'passing_score.between'   => 'Nilai lulus harus 1 sampai 100.',
            'max_attempts.between'    => 'Kesempatan mengerjakan 1 sampai 20 kali, atau kosongkan untuk tidak dibatasi.',
            'questions.max'           => 'Maksimal ' . TrainingService::MAX_QUESTIONS . ' soal.',
            'questions.*.question.required' => 'Ada soal yang pertanyaannya masih kosong.',
            'questions.*.options.min' => 'Setiap soal minimal ' . TrainingQuestion::MIN_OPTIONS . ' pilihan jawaban.',
            'questions.*.options.max' => 'Setiap soal maksimal ' . TrainingQuestion::MAX_OPTIONS . ' pilihan jawaban.',
            'questions.*.options.*.required' => 'Ada pilihan jawaban yang masih kosong. Hapus atau isi.',
            'questions.*.correct.required' => 'Tandai jawaban yang benar di setiap soal.',
            'links.*.url.url'         => 'Tautan harus diawali http:// atau https://.',
        ]);

        foreach ($v['questions'] ?? [] as $n => $q) {
            if ((int) $q['correct'] >= count($q['options'])) {
                throw ValidationException::withMessages(["questions.{$n}.correct" => 'Soal ' . ($n + 1) . ': tandai jawaban yang benar.']);
            }
        }
        if ($v['content_type'] === 'editor') {
            $length = mb_strlen(RichText::plain(RichText::sanitize($v['body'] ?? '')));
            if ($length > TrainingService::BODY_MAX_CHARS) {
                throw ValidationException::withMessages(['body' => 'Isi materi maksimal ' . number_format(TrainingService::BODY_MAX_CHARS, 0, ',', '.') . ' karakter.']);
            }
        }
        if (!empty($v['remove_attachments']) && $training) {
            $v['remove_attachments'] = TrainingAttachment::where('training_id', $training->id)->whereIn('id', $v['remove_attachments'])->pluck('id')->all();
        }
        $v['links'] = collect($v['links'] ?? [])->filter(fn($l) => !empty($l['url']))->values()->all();
        $v['questions'] = array_values($v['questions'] ?? []);
        $v['scopes'] = $this->scopeRows($v);
        $v['shuffle'] = $request->boolean('shuffle');
        $v['retake'] = $request->boolean('retake');
        $v['content_file'] = $request->file('content_file');
        $v['attachments'] = $request->file('attachments', []);

        return $v;
    }

    /** Input form scope → baris training_scopes (aturan sama dengan SOP). */
    private function scopeRows(array $v): array
    {
        $rows = [];
        if (!empty($v['scope_all'])) {
            $rows[] = ['scope_type' => 'all', 'is_exclude' => false];
        }
        foreach (['scope' => false, 'exclude' => true] as $key => $isExclude) {
            foreach ((array) ($v[$key] ?? []) as $type => $values) {
                if (!isset(SopScope::TYPE_LABELS[$type]) || $type === 'all') continue;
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

    public function scopePreview(Request $request)
    {
        abort_unless(self::manage($request->user()), 403);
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

    // ── Laporan & tindakan HR ───────────────────────────────────────

    public function show(Request $request, Training $training)
    {
        $user = $request->user();
        abort_unless(self::viewAll($user), 403);
        $training->load(['attachments', 'scopes', 'creator.employee:id,employee_name', 'editor.employee:id,employee_name'])->loadCount('questions');

        $filter = (string) $request->input('state');
        $q = trim((string) $request->input('q'));
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
        $rows = TrainingAssignment::with(['employee:id,employee_name,employee_pengenal,position_id'])
            ->where('training_id', $training->id)
            ->when($filter !== 'removed', fn($x) => $x->active(), fn($x) => $x->whereNotNull('removed_at'))
            ->when($q !== '', fn($x) => $x->whereHas('employee', fn($e) => $e->where(fn($w) => $w->where('employee_name', 'like', $like)->orWhere('employee_pengenal', 'like', $like))))
            ->when($filter === 'completed', fn($x) => $x->whereNotNull('completed_at'))
            ->when($filter === 'open', fn($x) => $x->whereNull('completed_at'))
            ->when($filter === 'overdue', fn($x) => $x->whereNull('completed_at')->where('due_at', '<', today()))
            ->when($filter === 'unopened', fn($x) => $x->whereNull('completed_at')->whereNull('opened_at')->where('attempts', 0))
            ->when($filter === 'failed' && $training->max_attempts, fn($x) => $x->whereNull('completed_at')->where('attempts', '>=', $training->max_attempts))
            ->orderByRaw('completed_at IS NOT NULL')->orderByRaw('due_at IS NULL')->orderBy('due_at')
            ->paginate(50)->withQueryString();
        $rows->getCollection()->each(fn($r) => $r->setRelation('training', $training));
        $positionNames = Position::whereIn('id', $rows->getCollection()->pluck('employee.position_id')->filter()->unique())->pluck('name', 'id');

        $scopeText = $this->scopeText($training->scopes);
        $history = collect();
        try {
            $history = Activity::where('log_name', 'training')->where('subject_type', Training::class)->where('subject_id', $training->id)
                ->with('causer.employee:id,employee_name')->latest()->limit(15)->get();
        } catch (\Throwable) {
        }

        return view('pages.Training.show', [
            'training'  => $training,
            'summary'   => TrainingService::summary($training->id),
            'rows'      => $rows,
            'positionNames' => $positionNames,
            'filter'    => $filter,
            'scopeText' => $scopeText,
            'manage'    => self::manage($user),
            'people'    => self::manage($user) ? $this->people() : [],
            'history'   => $history,
            'reach'     => $training->status === 'draft' ? $this->resolver->count($training->scopes) : null,
        ]);
    }

    public function publish(Request $request, Training $training)
    {
        abort_unless(self::manage($request->user()), 403);
        $total = $this->service->publish($training, $request->user());
        return redirect()->route('training.show', $training->id)->with('success', "Training diterbitkan ke {$total} karyawan. Mereka mendapat notifikasi di aplikasi.");
    }

    public function archive(Request $request, Training $training)
    {
        abort_unless(self::manage($request->user()), 403);
        $this->service->archive($training, $request->user());
        return redirect()->route('training.show', $training->id)->with('success', 'Training diarsipkan. Penerima tidak bisa mengerjakannya lagi; laporan tetap tersimpan.');
    }

    public function restore(Request $request, Training $training)
    {
        abort_unless(self::manage($request->user()), 403);
        $total = $this->service->restore($training, $request->user());
        return redirect()->route('training.show', $training->id)->with('success', "Training diaktifkan lagi untuk {$total} karyawan.");
    }

    public function destroy(Request $request, Training $training)
    {
        abort_unless(self::manage($request->user()), 403);
        $this->service->deleteDraft($training, $request->user());
        return redirect()->route('training.index', ['tab' => 'all'])->with('success', 'Draf training dihapus.');
    }

    public function sync(Request $request, Training $training)
    {
        abort_unless(self::manage($request->user()), 403);
        $r = $this->service->sync($training, $request->user());
        return back()->with('success', "Penerima dicocokkan ulang dengan scope: {$r['added']} ditambahkan, {$r['restored']} dikembalikan, {$r['removed']} dikeluarkan.");
    }

    public function addPeople(Request $request, Training $training)
    {
        abort_unless(self::manage($request->user()), 403);
        abort_unless($training->status === 'published', 422, 'Terbitkan training dulu.');
        $v = $request->validate(['employees' => 'required|array|max:500', 'employees.*' => 'uuid'], ['employees.required' => 'Pilih minimal satu karyawan.']);
        $n = $this->service->addManual($training, $v['employees'], $request->user());
        return back()->with('success', $n ? "{$n} karyawan ditambahkan dan mendapat notifikasi." : 'Karyawan yang dipilih sudah menjadi penerima.');
    }

    public function removePerson(Request $request, Training $training, TrainingAssignment $assignment)
    {
        abort_unless(self::manage($request->user()), 403);
        abort_unless($assignment->training_id === $training->id, 404);
        $this->service->removeAssignment($assignment, $request->user());
        return back()->with('success', ($assignment->employee?->employee_name ?? 'Karyawan') . ' dikeluarkan dari training ini.');
    }

    public function resetPerson(Request $request, Training $training, TrainingAssignment $assignment)
    {
        abort_unless(self::manage($request->user()), 403);
        abort_unless($assignment->training_id === $training->id, 404);
        $this->service->resetAttempts($assignment, $request->user());
        return back()->with('success', ($assignment->employee?->employee_name ?? 'Karyawan') . ' bisa mengerjakan kuis lagi dari awal.');
    }

    // ── Belajar (karyawan) ──────────────────────────────────────────

    public function learn(Request $request, Training $training)
    {
        $user = $request->user();
        $row = TrainingService::assignmentFor($training, $user->employee_id);
        $preview = !$row;
        abort_if($preview && !self::viewAll($user), 403, 'Training ini tidak ditujukan kepada Anda atau sudah tidak berjalan.');

        $training->load(['attachments', 'questions']);
        if ($row) {
            $this->service->open($row);
            $row->setRelation('training', $training);
        }
        $attempts = $row ? TrainingAttempt::where('training_assignment_id', $row->id)->latest()->limit(10)->get() : collect();
        $last = session('training_attempt') ? $attempts->firstWhere('id', session('training_attempt')) : null;

        return view('pages.Training.learn', [
            'training' => $training,
            'row'      => $row,
            'preview'  => $preview,
            'quiz'     => $row && !$row->completed_at && !$row->outOfAttempts($training) ? $this->service->quizFor($training) : [],
            'attempts' => $attempts,
            'last'     => $last,
            'review'   => $last ? $this->service->review($training, $last->answers, $last->passed) : null,
            'manage'   => self::viewAll($user),
        ]);
    }

    public function complete(Request $request, Training $training)
    {
        $row = TrainingService::assignmentFor($training, $request->user()->employee_id);
        abort_unless($row, 403, 'Training ini tidak ditujukan kepada Anda atau sudah tidak berjalan.');
        $request->validate(['agree' => 'accepted'], ['agree.accepted' => 'Centang pernyataan bahwa Anda sudah mempelajari materinya.']);
        $this->service->complete($row->setRelation('training', $training), 'web');
        $this->service->record($training, 'completed', ($request->user()->employee?->employee_name ?? 'Karyawan') . ' menyelesaikan training (konfirmasi)', [], $request->user());

        return redirect()->route('training.learn', $training->id)->with('success', 'Training selesai. Terima kasih sudah mempelajarinya.');
    }

    public function submitQuiz(Request $request, Training $training)
    {
        $row = TrainingService::assignmentFor($training, $request->user()->employee_id);
        abort_unless($row, 403, 'Training ini tidak ditujukan kepada Anda atau sudah tidak berjalan.');
        $v = $request->validate(['answers' => 'nullable|array', 'answers.*' => 'integer|min:0|max:' . (TrainingQuestion::MAX_OPTIONS - 1)]);
        $result = $this->service->submit($row, $v['answers'] ?? [], 'web');

        return redirect()->route('training.learn', $training->id)->with('training_attempt', $result['attempt']->id)->with(
            $result['passed'] ? 'success' : 'warning',
            $result['passed'] ? "Lulus dengan nilai {$result['score']}. Training selesai." : "Nilai {$result['score']}, belum mencapai nilai lulus {$training->passing_score}. Pelajari lagi materinya lalu coba lagi."
        );
    }

    /** Isi PDF / lampiran: untuk penerima atau ViewTraining. File Office diunduh, lainnya dibuka di browser. */
    public function file(Request $request, Training $training, ?TrainingAttachment $attachment = null)
    {
        $user = $request->user();
        abort_unless(TrainingService::assignmentFor($training, $user->employee_id) || self::viewAll($user), 403);

        if ($attachment) {
            abort_unless($attachment->training_id === $training->id && $attachment->path, 404);
            [$path, $mime, $name] = [$attachment->path, $attachment->mime ?: 'application/octet-stream', $attachment->original_name ?: basename($attachment->path)];
            $inline = in_array($attachment->view_kind, ['image', 'pdf', 'video'], true);
        } else {
            abort_unless($training->isPdf() && $training->file_path, 404);
            [$path, $mime, $name, $inline] = [$training->file_path, 'application/pdf', $training->file_name ?: 'materi.pdf', true];
        }
        abort_unless(Storage::disk('s3')->exists($path), 404);

        return Storage::disk('s3')->response($path, $name, [
            'Content-Type'           => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, max-age=300',
        ], $inline ? 'inline' : 'attachment');
    }

    public static function scopeText($scopes): array
    {
        $names = [
            'company'    => fn($ids) => Company::whereIn('id', $ids)->pluck('name', 'id'),
            'department' => fn($ids) => Departments::whereIn('id', $ids)->pluck('department_name', 'id'),
            'store'      => fn($ids) => Stores::whereIn('id', $ids)->pluck('name', 'id'),
            'position'   => fn($ids) => Position::whereIn('id', $ids)->pluck('name', 'id'),
            'employee'   => fn($ids) => \App\Models\Employee::whereIn('id', $ids)->pluck('employee_name', 'id'),
        ];
        $out = ['include' => [], 'exclude' => []];
        foreach ($scopes->groupBy(fn($s) => ($s->is_exclude ? 'exclude' : 'include') . '|' . $s->scope_type) as $key => $rows) {
            [$side, $type] = explode('|', $key);
            if ($type === 'all') { $out[$side][] = SopScope::TYPE_LABELS['all']; continue; }
            $values = $type === 'status_employee' ? $rows->pluck('scope_value')->all()
                : (function () use ($names, $type, $rows) { $map = ($names[$type])($rows->pluck('scope_id')->all()); return $rows->map(fn($r) => $map[$r->scope_id] ?? '(sudah dihapus)')->all(); })();
            $out[$side][] = SopScope::TYPE_LABELS[$type] . ': ' . implode(', ', $values);
        }
        return $out;
    }
}
