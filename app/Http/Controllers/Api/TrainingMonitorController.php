<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\TrainingController as WebTrainingController;
use App\Models\Position;
use App\Models\Training;
use App\Models\TrainingAssignment;
use App\Services\TrainingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Pemantauan training di aplikasi mobile (hanya baca), sama dengan tab "Semua training" dan halaman
 * detail di web untuk ViewTraining: semua training beserta progres penerimanya, lalu daftar penerima
 * per training. Akses: ManageTraining atau ViewTraining. Membuat, mengubah, dan menerbitkan tetap di web.
 */
class TrainingMonitorController extends Controller
{
    private const PER_PAGE = 20;
    private const PEOPLE_PER_PAGE = 30;

    public static function allowed($user): bool
    {
        return (bool) $user?->canAny(['ManageTraining', 'ViewTraining']);
    }

    private function denied()
    {
        return response()->json([
            'success' => false,
            'message' => 'Pemantauan training hanya untuk akun dengan permission ViewTraining atau ManageTraining.',
            'code'    => 'NO_ACCESS',
        ], 403);
    }

    private static function label($date, string $format = 'd M Y'): ?string
    {
        return $date ? Carbon::parse($date)->timezone(config('app.timezone'))->locale('id')->translatedFormat($format) : null;
    }

    private static function like(string $q): string
    {
        return '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
    }

    /** Daftar semua training + progres. status: published (default) | draft | archived | all. */
    public function index(Request $request)
    {
        if (!self::allowed($request->user())) return $this->denied();
        $validator = Validator::make($request->all(), [
            'status' => 'nullable|in:published,draft,archived,all',
            'search' => 'nullable|string|max:100',
            'page'   => 'nullable|integer|min:1|max:1000',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Filter tidak valid', 'errors' => $validator->errors()], 422);
        }
        $status = $request->input('status', 'published');
        $search = trim((string) $request->input('search'));
        $page = (int) $request->input('page', 1);

        $query = Training::withCount('questions')
            ->when($status !== 'all', fn($x) => $x->where('status', $status))
            ->when($search !== '', fn($x) => $x->where(fn($w) => $w->where('title', 'like', self::like($search))
                ->orWhere('code', 'like', self::like($search))->orWhere('category', 'like', self::like($search))));
        $total = (clone $query)->count();
        $rows = $query->orderByRaw("FIELD(status, 'published', 'draft', 'archived')")->orderByDesc('updated_at')
            ->skip(($page - 1) * self::PER_PAGE)->take(self::PER_PAGE + 1)->get();

        $published = fn() => TrainingAssignment::active()->whereHas('training', fn($t) => $t->where('status', 'published'));

        return response()->json([
            'success' => true,
            'data' => [
                'items'    => $rows->take(self::PER_PAGE)->map(fn(Training $t) => $this->item($t))->values(),
                'page'     => $page,
                'has_more' => $rows->count() > self::PER_PAGE,
                'total'    => $total,
                // Ringkasan sama dengan kartu di web (tab Semua training)
                'counts'   => [
                    'published'    => Training::where('status', 'published')->count(),
                    'draft'        => Training::where('status', 'draft')->count(),
                    'archived'     => Training::where('status', 'archived')->count(),
                    'overdue'      => $published()->whereNull('completed_at')->where('due_at', '<', today())->count(),
                    'completed_30' => TrainingAssignment::active()->where('completed_at', '>=', now()->subDays(30))->count(),
                ],
            ],
        ]);
    }

    private function item(Training $t): array
    {
        return [
            'id'             => $t->id,
            'code'           => $t->code,
            'title'          => $t->title,
            'category'       => $t->category,
            'status'         => $t->status,
            'status_label'   => Training::STATUS_LABELS[$t->status] ?? $t->status,
            'has_quiz'       => $t->questions_count > 0,
            'question_count' => (int) $t->questions_count,
            'passing_score'  => $t->passing_score,
            'due_days'       => $t->due_days,
            'published_label'=> self::label($t->published_at),
            'updated_label'  => self::label($t->updated_at),
            'progress'       => $t->status === 'draft' ? null : TrainingService::summary($t->id),
        ];
    }

    /**
     * Detail satu training: info, sasaran, progres, dan daftar penerima.
     * state: '' (semua aktif) | completed | open | overdue | unopened | failed | removed.
     */
    public function show(Request $request, string $id)
    {
        if (!self::allowed($request->user())) return $this->denied();
        $training = Training::withCount('questions')->with('scopes')->find($id);
        if (!$training) {
            return response()->json(['success' => false, 'message' => 'Training tidak ditemukan atau sudah dihapus', 'code' => 'NOT_FOUND'], 404);
        }
        $validator = Validator::make($request->all(), [
            'state'  => 'nullable|in:completed,open,overdue,unopened,failed,removed',
            'search' => 'nullable|string|max:100',
            'page'   => 'nullable|integer|min:1|max:1000',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Filter tidak valid', 'errors' => $validator->errors()], 422);
        }
        $state = (string) $request->input('state');
        $search = trim((string) $request->input('search'));
        $page = (int) $request->input('page', 1);

        // Filter sama dengan halaman detail training di web
        $query = TrainingAssignment::with(['employee:id,employee_name,employee_pengenal,position_id'])
            ->where('training_id', $training->id)
            ->when($state !== 'removed', fn($x) => $x->active(), fn($x) => $x->whereNotNull('removed_at'))
            ->when($search !== '', fn($x) => $x->whereHas('employee', fn($e) => $e->where(fn($w) => $w
                ->where('employee_name', 'like', self::like($search))->orWhere('employee_pengenal', 'like', self::like($search)))))
            ->when($state === 'completed', fn($x) => $x->whereNotNull('completed_at'))
            ->when($state === 'open', fn($x) => $x->whereNull('completed_at'))
            ->when($state === 'overdue', fn($x) => $x->whereNull('completed_at')->where('due_at', '<', today()))
            ->when($state === 'unopened', fn($x) => $x->whereNull('completed_at')->whereNull('opened_at')->where('attempts', 0))
            ->when($state === 'failed', fn($x) => $training->max_attempts
                ? $x->whereNull('completed_at')->where('attempts', '>=', $training->max_attempts)
                : $x->whereRaw('1 = 0'));
        $total = (clone $query)->count();
        $rows = $query->orderByRaw('completed_at IS NOT NULL')->orderByRaw('due_at IS NULL')->orderBy('due_at')
            ->skip(($page - 1) * self::PEOPLE_PER_PAGE)->take(self::PEOPLE_PER_PAGE + 1)->get();
        $rows->each(fn($r) => $r->setRelation('training', $training));
        $positions = Position::whereIn('id', $rows->pluck('employee.position_id')->filter()->unique())->pluck('name', 'id');
        $scope = WebTrainingController::scopeText($training->scopes);

        return response()->json([
            'success' => true,
            'data' => $this->item($training) + [
                'summary_text' => $training->summary,
                'duration_minutes' => $training->duration_minutes,
                'max_attempts' => $training->max_attempts,
                'scope'        => ['include' => $scope['include'], 'exclude' => $scope['exclude']],
                'progress'     => TrainingService::summary($training->id),
                'people'       => [
                    'items'    => $rows->take(self::PEOPLE_PER_PAGE)->map(fn(TrainingAssignment $r) => [
                        'id'              => $r->id,
                        'employee_name'   => $r->employee?->employee_name ?? '(karyawan dihapus)',
                        'nip'             => $r->employee?->employee_pengenal,
                        'position'        => $positions[$r->employee?->position_id] ?? null,
                        'state'           => $r->removed_at ? 'removed' : $r->state,
                        'state_label'     => $r->removed_at ? 'Dikeluarkan' : (TrainingAssignment::STATE_LABELS[$r->state] ?? $r->state),
                        'due_label'       => self::label($r->due_at),
                        'opened_label'    => self::label($r->opened_at, 'd M Y, H:i'),
                        'completed_label' => self::label($r->completed_at, 'd M Y, H:i'),
                        'best_score'      => $r->best_score,
                        'attempts'        => (int) $r->attempts,
                    ])->values(),
                    'page'     => $page,
                    'has_more' => $rows->count() > self::PEOPLE_PER_PAGE,
                    'total'    => $total,
                ],
            ],
        ]);
    }
}
