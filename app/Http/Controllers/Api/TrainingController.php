<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Training;
use App\Models\TrainingAssignment;
use App\Models\TrainingAttachment;
use App\Models\TrainingAttempt;
use App\Models\TrainingQuestion;
use App\Models\User;
use App\Services\TrainingService;
use App\Support\RichTextBlocks;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Training di aplikasi mobile: daftar training untuk saya, materi, lampiran, kuis, dan konfirmasi selesai.
 * Hanya training yang sedang berjalan (published) dan ditujukan kepada karyawan ini. Penilaian kuis di
 * TrainingService (sama dengan web). File Office / video dibuka lewat tautan bertanda tangan di browser HP.
 */
class TrainingController extends Controller
{
    private const PER_PAGE = 20;
    private const LINK_MINUTES = 10;

    public function __construct(private TrainingService $service)
    {
    }

    private function fail(string $message, string $code, int $status)
    {
        return response()->json(['success' => false, 'message' => $message, 'code' => $code], $status);
    }

    private function mine(Request $request)
    {
        return TrainingAssignment::query()->active()->where('employee_id', $request->user()->employee_id ?? '-')
            ->whereHas('training', fn($t) => $t->where('status', 'published'));
    }

    /** [Training, TrainingAssignment] atau respons 404. */
    private function find(Request $request, string $trainingId)
    {
        $training = Training::find($trainingId);
        $row = $training ? TrainingService::assignmentFor($training, $request->user()->employee_id) : null;
        if (!$row) {
            return $this->fail('Training tidak ditemukan, sudah tidak berjalan, atau tidak ditujukan kepada Anda', 'NOT_FOUND', 404);
        }
        $row->setRelation('training', $training);
        return [$training, $row];
    }

    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'nullable|in:open,done,all',
            'page'   => 'nullable|integer|min:1|max:1000',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Filter tidak valid', 'errors' => $validator->errors()], 422);
        }
        $status = $request->input('status', 'all');
        $page = (int) $request->input('page', 1);

        $query = $this->mine($request)->with(['training' => fn($t) => $t->withCount('questions')])
            ->when($status === 'open', fn($x) => $x->whereNull('completed_at'))
            ->when($status === 'done', fn($x) => $x->whereNotNull('completed_at'));
        $total = (clone $query)->count();
        $rows = $query->orderByRaw('completed_at IS NOT NULL')->orderByRaw('due_at IS NULL')->orderBy('due_at')->orderByDesc('assigned_at')
            ->skip(($page - 1) * self::PER_PAGE)->take(self::PER_PAGE + 1)->get();

        return response()->json([
            'success' => true,
            'data' => [
                'items'    => $rows->take(self::PER_PAGE)->map(fn($r) => $this->summary($r->training, $r))->values(),
                'page'     => $page,
                'has_more' => $rows->count() > self::PER_PAGE,
                'total'    => $total,
                'counts'   => [
                    'open'    => $this->mine($request)->whereNull('completed_at')->count(),
                    'overdue' => $this->mine($request)->whereNull('completed_at')->where('due_at', '<', today())->count(),
                    'new'     => $this->mine($request)->whereNull('opened_at')->whereNull('completed_at')->count(),
                    'total'   => $this->mine($request)->count(),
                ],
            ],
        ]);
    }

    /** Detail + materi. Membuka detail = materi sudah dibuka (syarat mengerjakan kuis). */
    public function show(Request $request, string $id)
    {
        $found = $this->find($request, $id);
        if (!is_array($found)) return $found;
        [$training, $row] = $found;

        $training->load(['attachments', 'questions']);
        $this->service->open($row);
        $attempts = TrainingAttempt::where('training_assignment_id', $row->id)->latest()->limit(10)->get();

        $content = $training->isPdf()
            ? ['type' => 'pdf', 'blocks' => [], 'file_url' => route('mobile.training.file', $training->id), 'file_size' => $training->file_size, 'note' => null]
            : ['type' => 'blocks', 'blocks' => RichTextBlocks::convert($training->body), 'file_url' => null, 'file_size' => null,
               'note' => $training->content_type === 'file' ? 'Dikonversi dari file Word. Gambar dan tata letak khusus tidak ikut tampil.' : null];

        return response()->json([
            'success' => true,
            'data' => $this->summary($training, $row) + [
                'summary_text' => $training->summary,
                'content'      => $content,
                'attachments'  => $training->attachments->map(fn(TrainingAttachment $a) => [
                    'id'   => $a->id,
                    'name' => $a->display_name,
                    'kind' => $a->view_kind, // image | pdf | video | office | link
                    'size' => $a->size ?: null,
                    'url'  => match ($a->view_kind) {
                        'link'         => $a->url,
                        'image', 'pdf' => route('mobile.training.attachment', [$training->id, $a->id]),
                        default        => null, // video / office: minta tautan bertanda tangan (open-link)
                    },
                ])->values(),
                'attempts'     => $attempts->map(fn($a) => [
                    'id' => $a->id, 'score' => $a->score, 'passed' => $a->passed, 'correct' => $a->correct, 'total' => $a->total,
                    'at' => $a->created_at?->toIso8601String(),
                    'at_label' => $a->created_at?->timezone(config('app.timezone'))->locale('id')->translatedFormat('d M Y, H:i'),
                    'old_revision' => $a->revision_no !== $training->revision_no,
                ])->values(),
                // Pembahasan percobaan terakhir; kunci jawaban hanya setelah lulus
                'last_review'  => ($last = $attempts->first()) ? $this->service->review($training, $last->answers, $last->passed) : null,
            ],
        ]);
    }

    /** Soal kuis tanpa kunci jawaban (diacak kalau diatur). */
    public function quiz(Request $request, string $id)
    {
        $found = $this->find($request, $id);
        if (!is_array($found)) return $found;
        [$training, $row] = $found;
        $error = match (true) {
            !$training->hasQuiz()           => 'Training ini tidak punya kuis.',
            (bool) $row->completed_at       => 'Anda sudah lulus training ini.',
            !$row->opened_at                => 'Pelajari materinya dulu sebelum mengerjakan kuis.',
            $row->outOfAttempts($training)  => "Kesempatan mengerjakan sudah habis ({$training->max_attempts} kali). Hubungi HR untuk diberi kesempatan lagi.",
            default                         => null,
        };
        if ($error) return $this->fail($error, 'QUIZ_UNAVAILABLE', 422);

        return response()->json(['success' => true, 'data' => [
            'passing_score'      => $training->passing_score,
            'attempts_used'      => $row->attempts,
            'max_attempts'       => $training->max_attempts,
            'questions'          => $this->service->quizFor($training),
        ]]);
    }

    public function submit(Request $request, string $id)
    {
        $found = $this->find($request, $id);
        if (!is_array($found)) return $found;
        [$training, $row] = $found;
        $v = $request->validate(['answers' => 'nullable|array', 'answers.*' => 'integer|min:0|max:' . (TrainingQuestion::MAX_OPTIONS - 1)]);

        try {
            $result = $this->service->submit($row, $v['answers'] ?? [], 'mobile');
        } catch (ValidationException $e) {
            return $this->fail(collect($e->errors())->flatten()->first() ?? 'Kuis tidak bisa dikirim', 'QUIZ_UNAVAILABLE', 422);
        }
        $row->refresh();

        return response()->json([
            'success' => true,
            'message' => $result['passed'] ? "Lulus dengan nilai {$result['score']}. Training selesai." : "Nilai {$result['score']}, belum mencapai nilai lulus {$training->passing_score}.",
            'data' => [
                'score'          => $result['score'],
                'passed'         => $result['passed'],
                'correct'        => $result['attempt']->correct,
                'total'          => $result['attempt']->total,
                'passing_score'  => $training->passing_score,
                'attempts_used'  => $row->attempts,
                'attempts_left'  => $training->max_attempts ? max(0, $training->max_attempts - $row->attempts) : null,
                'review'         => $result['review'],
            ],
        ]);
    }

    /** Selesai tanpa kuis. */
    public function complete(Request $request, string $id)
    {
        $found = $this->find($request, $id);
        if (!is_array($found)) return $found;
        [$training, $row] = $found;
        $request->validate(['agree' => 'accepted'], ['agree.accepted' => 'Centang pernyataan bahwa Anda sudah mempelajari materinya.']);
        try {
            $this->service->complete($row, 'mobile');
        } catch (ValidationException $e) {
            return $this->fail(collect($e->errors())->flatten()->first() ?? 'Belum bisa diselesaikan', 'CANNOT_COMPLETE', 422);
        }

        return response()->json(['success' => true, 'message' => 'Training selesai. Terima kasih sudah mempelajarinya.']);
    }

    public function file(Request $request, string $id)
    {
        $found = $this->find($request, $id);
        if (!is_array($found)) return $found;
        [$training] = $found;
        if (!$training->isPdf() || !$training->file_path || !Storage::disk('s3')->exists($training->file_path)) {
            return $this->fail('File materi tidak ditemukan', 'NOT_FOUND', 404);
        }
        return $this->stream($training->file_path, 'application/pdf');
    }

    public function attachment(Request $request, string $id, string $attachmentId)
    {
        $found = $this->find($request, $id);
        if (!is_array($found)) return $found;
        [$training] = $found;
        $att = TrainingAttachment::where('training_id', $training->id)->where('kind', 'file')->find($attachmentId);
        if (!$att || !Storage::disk('s3')->exists($att->path)) {
            return $this->fail('Lampiran tidak ditemukan', 'NOT_FOUND', 404);
        }
        return $this->stream($att->path, $att->mime ?: 'application/octet-stream');
    }

    /** Tautan bertanda tangan (beberapa menit) untuk video / file Office, dibuka di browser HP. */
    public function openLink(Request $request, string $id, string $attachmentId)
    {
        $found = $this->find($request, $id);
        if (!is_array($found)) return $found;
        [$training] = $found;
        $att = TrainingAttachment::where('training_id', $training->id)->where('kind', 'file')->find($attachmentId);
        if (!$att) return $this->fail('Lampiran tidak ditemukan', 'NOT_FOUND', 404);

        return response()->json(['success' => true, 'data' => [
            'path' => URL::temporarySignedRoute('mobile.training.open-file', now()->addMinutes(self::LINK_MINUTES),
                ['id' => $att->id, 'user' => $request->user()->id], false),
        ]]);
    }

    /** File dari tautan bertanda tangan (tanpa token). Penerima diperiksa ulang. */
    public function openFile(Request $request, string $id, string $userId)
    {
        $message = fn(string $text, int $status) => response($text, $status)
            ->header('Content-Type', 'text/plain; charset=UTF-8')->header('Cache-Control', 'no-store');
        if (!$request->hasValidRelativeSignature()) {
            return $message('Tautan sudah kedaluwarsa. Buka training di aplikasi HRX lalu ketuk lampirannya lagi.', 403);
        }
        $user = User::find($userId);
        $att = TrainingAttachment::with('training')->find($id);
        if (!$user || !$att || !$att->path || !TrainingService::assignmentFor($att->training, $user->employee_id)) {
            return $message('Lampiran tidak ditemukan atau training tidak ditujukan kepada Anda.', 404);
        }
        if (!Storage::disk('s3')->exists($att->path)) return $message('File lampiran tidak ditemukan.', 404);

        return Storage::disk('s3')->response($att->path, $att->original_name ?: basename($att->path), [
            'Content-Type' => $att->mime ?: 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store',
        ], $att->isVideo() ? 'inline' : 'attachment');
    }

    private function summary(Training $training, TrainingAssignment $row): array
    {
        $label = fn($d) => $d ? Carbon::parse($d)->locale('id')->translatedFormat('d F Y') : null;
        $hasQuiz = isset($training->questions_count) ? $training->questions_count > 0 : $training->hasQuiz();
        $row->setRelation('training', $training);

        return [
            'id'               => $training->id,
            'code'             => $training->code,
            'title'            => $training->title,
            'category'         => $training->category,
            'duration_minutes' => $training->duration_minutes,
            'has_quiz'         => $hasQuiz,
            'question_count'   => $training->questions_count ?? $training->questions()->count(),
            'passing_score'    => $training->passing_score,
            'max_attempts'     => $training->max_attempts,
            'attempts_used'    => $row->attempts,
            'best_score'       => $row->best_score,
            'assigned_at'      => $row->assigned_at?->toIso8601String(),
            'due_date'         => $row->due_at?->toDateString(),
            'due_label'        => $label($row->due_at),
            'opened_at'        => $row->opened_at?->toIso8601String(),
            'completed_at'     => $row->completed_at?->toIso8601String(),
            'completed_label'  => $row->completed_at?->timezone(config('app.timezone'))->locale('id')->translatedFormat('d F Y, H:i'),
            // completed | failed | overdue | in_progress | new
            'state'            => $row->state,
            'state_label'      => TrainingAssignment::STATE_LABELS[$row->state] ?? $row->state,
            'is_new'           => !$row->opened_at && !$row->completed_at,
            'revision'         => $training->revision_no,
        ];
    }

    private function stream(string $path, string $mime)
    {
        return response(Storage::disk('s3')->get($path))
            ->header('Content-Type', $mime)
            ->header('Content-Disposition', 'inline')
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Cache-Control', 'no-store, private');
    }
}
