<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Training;
use App\Models\TrainingAssignment;
use App\Models\TrainingAttachment;
use App\Models\TrainingAttempt;
use App\Models\TrainingQuestion;
use App\Models\TrainingScope;
use App\Models\User;
use App\Support\DocxToHtml;
use App\Support\RichText;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Alur Training (tanpa approval):
 *
 *   draf ─terbitkan─► published ─arsipkan─► archived ─aktifkan lagi─► published
 *
 * - Saat terbit, karyawan dalam scope mendapat training (training_assignments) dan notifikasi.
 *   Setiap malam (training:sync-assignments) karyawan baru / mutasi yang masuk scope ikut mendapat.
 * - Materi yang sudah terbit boleh diubah. Kalau HR mencentang "minta mengulang", revision_no naik
 *   dan semua penerima yang sudah selesai harus mengerjakan lagi (riwayat percobaan tetap ada).
 * - Kuis dinilai di server: soal dikirim tanpa kunci jawaban. Lulus = nilai >= passing_score.
 *   Tanpa soal, karyawan cukup menekan "Sudah mempelajari" setelah membuka materi.
 * - File di S3: training/{nomor}/ (isi, lampiran/).
 * - Setiap langkah dicatat ke activity log (log_name "training", subject = Training).
 */
class TrainingService
{
    public const MAX_ATTACHMENTS = 15;
    public const MAX_QUESTIONS = 50;
    public const BODY_MAX_CHARS = 100000;

    public function __construct(private UploadStorage $uploads, private SopScopeResolver $resolver)
    {
    }

    public static function folder(Training $training): string
    {
        return 'training/' . preg_replace('/[^A-Za-z0-9._-]/', '-', $training->code);
    }

    // ── Simpan materi ───────────────────────────────────────────────

    /**
     * Buat atau ubah training. $data sudah divalidasi controller.
     * Mengembalikan training; kalau $data['retake'] dan sudah terbit, semua penerima diminta mengulang.
     */
    public function save(?Training $training, array $data, User $user): Training
    {
        $isNew = !$training;
        if ($isNew) {
            $training = DB::transaction(fn() => Training::create([
                'code'       => Training::nextCode(),
                'title'      => $data['title'],
                'status'     => 'draft',
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]));
        } elseif ($training->status === 'archived') {
            throw ValidationException::withMessages(['status' => 'Training yang diarsipkan tidak bisa diubah. Aktifkan lagi dulu.']);
        }

        $contentType = ($data['content_type'] ?? 'editor') === 'file' ? 'file' : 'editor';
        $newContent = null;
        if ($contentType === 'file' && ($data['content_file'] ?? null) instanceof UploadedFile) {
            $newContent = $this->storeContentFile($data['content_file'], $training);
        }
        if ($contentType === 'file' && !$newContent && !$training->file_path) {
            if ($isNew) $training->delete();
            throw ValidationException::withMessages(['content_file' => 'Unggah file materi (PDF atau Word .docx).']);
        }
        $stored = $this->storeAttachments($data['attachments'] ?? [], $training);

        try {
            $retook = DB::transaction(function () use ($training, $data, $user, $contentType, $newContent, $stored) {
                $t = Training::whereKey($training->id)->lockForUpdate()->firstOrFail();
                $fields = [
                    'title'            => $data['title'],
                    'category'         => $data['category'] ?? null,
                    'summary'          => $data['summary'] ?? null,
                    'content_type'     => $contentType,
                    'passing_score'    => (int) ($data['passing_score'] ?? 70),
                    'max_attempts'     => $data['max_attempts'] ?? null,
                    'shuffle'          => (bool) ($data['shuffle'] ?? false),
                    'due_days'         => $data['due_days'] ?? null,
                    'duration_minutes' => $data['duration_minutes'] ?? null,
                    'updated_by'       => $user->id,
                ];
                $oldFiles = [];
                if ($contentType === 'editor') {
                    $fields['body'] = RichText::sanitize($data['body'] ?? '');
                    $oldFiles[] = $t->file_path;
                    $fields += ['file_path' => null, 'file_name' => null, 'file_mime' => null, 'file_size' => 0];
                } elseif ($newContent) {
                    $oldFiles[] = $t->file_path;
                    $fields += $newContent;
                }
                $t->update($fields);

                $this->syncScopes($t, $data['scopes'] ?? []);
                $this->syncQuestions($t, $data['questions'] ?? []);

                if (!empty($data['remove_attachments'])) {
                    $gone = $t->attachments()->whereIn('id', $data['remove_attachments'])->get();
                    TrainingAttachment::whereIn('id', $gone->pluck('id'))->delete();
                    $oldFiles = array_merge($oldFiles, $gone->pluck('path')->all());
                }
                $order = (int) $t->attachments()->max('sort_order');
                foreach ($stored as $a) {
                    TrainingAttachment::create($a + ['training_id' => $t->id, 'kind' => 'file', 'sort_order' => ++$order]);
                }
                foreach ($data['links'] ?? [] as $link) {
                    TrainingAttachment::create(['training_id' => $t->id, 'kind' => 'link', 'title' => $link['title'] ?: null, 'url' => $link['url'], 'sort_order' => ++$order]);
                }
                if ($t->attachments()->count() > self::MAX_ATTACHMENTS) {
                    throw ValidationException::withMessages(['attachments' => 'Maksimal ' . self::MAX_ATTACHMENTS . ' lampiran dan tautan per training.']);
                }
                DB::afterCommit(fn() => $this->deleteFiles($oldFiles));

                // Materi berubah dan HR meminta semua mengulang
                $retook = 0;
                if ($t->status === 'published' && !empty($data['retake'])) {
                    $t->increment('revision_no');
                    $retook = TrainingAssignment::where('training_id', $t->id)->active()->whereNotNull('completed_at')->count();
                    TrainingAssignment::where('training_id', $t->id)->active()->update([
                        'completed_at' => null, 'completed_via' => null, 'best_score' => null, 'attempts' => 0,
                        'due_at' => $t->due_days ? today()->addDays($t->due_days)->toDateString() : null, 'reminded_at' => null,
                    ]);
                }
                return $retook;
            });
        } catch (\Throwable $e) {
            $this->deleteFiles(array_filter([$newContent['file_path'] ?? null, ...array_column($stored, 'path')]));
            if ($isNew) {
                Training::whereKey($training->id)->delete();
            }
            throw $e;
        }

        $training->refresh();
        $this->record($training, $isNew ? 'created' : 'updated', ($isNew ? 'Training dibuat' : 'Training diubah') . ($retook ? "; {$retook} penerima yang sudah selesai diminta mengulang (revisi {$training->revision_no})" : ''), ['retake' => (bool) ($data['retake'] ?? false)], $user);

        if (!empty($data['retake']) && $training->status === 'published') {
            $this->notify($training, $this->activeEmployeeIds($training), 'training_updated', 'Training diperbarui',
                "Materi \"{$training->title}\" diperbarui. Pelajari lagi dan selesaikan ulang" . ($training->due_days ? " dalam {$training->due_days} hari." : '.'));
        }

        return $training;
    }

    /** Terbitkan: bagikan ke semua karyawan dalam scope. Mengembalikan jumlah penerima. */
    public function publish(Training $training, User $user): int
    {
        $training->loadMissing('scopes');
        if ($training->status === 'archived') {
            throw ValidationException::withMessages(['status' => 'Training ini diarsipkan. Aktifkan lagi untuk membagikannya.']);
        }
        $this->assertPublishable($training);
        $ids = $this->resolver->employeeIds($training->scopes);
        if (!$ids) {
            throw ValidationException::withMessages(['scopes' => 'Scope belum mencakup karyawan aktif mana pun. Periksa bagian "Wajib diikuti oleh".']);
        }

        DB::transaction(function () use ($training, $user) {
            $training->update(['status' => 'published', 'published_at' => $training->published_at ?? now(), 'published_by' => $user->id, 'archived_at' => null]);
        });
        $added = $this->insertMissing($training, $ids, 'scope', $user);
        $total = TrainingAssignment::where('training_id', $training->id)->active()->count();

        $this->record($training, 'published', "Training diterbitkan ke {$total} karyawan", ['added' => count($added)], $user);
        $this->notify($training, $added, 'training_assigned', 'Training baru untuk Anda',
            "\"{$training->title}\"" . ($training->due_days ? " wajib diselesaikan dalam {$training->due_days} hari." : ' wajib Anda ikuti.'));

        return $total;
    }

    public function archive(Training $training, User $user): void
    {
        $training->update(['status' => 'archived', 'archived_at' => now(), 'updated_by' => $user->id]);
        $this->record($training, 'archived', 'Training diarsipkan', [], $user);
    }

    public function restore(Training $training, User $user): int
    {
        $training->update(['status' => 'draft', 'archived_at' => null]);
        return $this->publish($training->refresh(), $user);
    }

    /** Hapus draf yang belum pernah terbit (beserta filenya). */
    public function deleteDraft(Training $training, User $user): void
    {
        if ($training->status !== 'draft' || $training->published_at) {
            throw ValidationException::withMessages(['status' => 'Hanya draf yang belum pernah terbit yang bisa dihapus. Training lain diarsipkan.']);
        }
        $files = array_filter([$training->file_path, ...$training->attachments()->pluck('path')->all()]);
        $this->record($training, 'deleted', "Draf training {$training->code} dihapus", [], $user);
        $training->delete();
        $this->deleteFiles($files);
    }

    // ── Penerima ────────────────────────────────────────────────────

    /** @return array{added:int, removed:int, restored:int} */
    public function sync(Training $training, ?User $user = null): array
    {
        if ($training->status !== 'published') return ['added' => 0, 'removed' => 0, 'restored' => 0];
        $inScope = array_flip($this->resolver->employeeIds($training->scopes()->get()));
        $rows = TrainingAssignment::where('training_id', $training->id)->get(['id', 'employee_id', 'source', 'removed_at']);
        $existing = $rows->keyBy('employee_id');

        $remove = $rows->filter(fn($r) => !$r->removed_at && $r->source !== 'manual' && !isset($inScope[$r->employee_id]))->pluck('id');
        $restore = $rows->filter(fn($r) => $r->removed_at && isset($inScope[$r->employee_id]))->pluck('id');
        $new = array_values(array_filter(array_keys($inScope), fn($id) => !$existing->has($id)));

        DB::transaction(function () use ($remove, $restore) {
            if ($remove->isNotEmpty()) TrainingAssignment::whereIn('id', $remove)->update(['removed_at' => now()]);
            if ($restore->isNotEmpty()) TrainingAssignment::whereIn('id', $restore)->update(['removed_at' => null]);
        });
        $added = $this->insertMissing($training, $new, 'auto', $user);
        if ($added) {
            $this->notify($training, $added, 'training_assigned', 'Training baru untuk Anda',
                "\"{$training->title}\"" . ($training->due_days ? " wajib diselesaikan dalam {$training->due_days} hari." : ' wajib Anda ikuti.'));
        }

        return ['added' => count($added), 'removed' => $remove->count(), 'restored' => $restore->count()];
    }

    /** Tambah karyawan di luar scope. Mengembalikan jumlah yang benar-benar baru. */
    public function addManual(Training $training, array $employeeIds, User $user): int
    {
        $ids = Employee::where('status', 'Active')->whereIn('id', $employeeIds)->pluck('id')->all();
        $restored = TrainingAssignment::where('training_id', $training->id)->whereIn('employee_id', $ids)->whereNotNull('removed_at')
            ->update(['removed_at' => null, 'source' => 'manual']);
        $added = $this->insertMissing($training, $ids, 'manual', $user);
        $this->notify($training, $added, 'training_assigned', 'Training baru untuk Anda', "\"{$training->title}\" wajib Anda ikuti.");
        $this->record($training, 'assigned', 'Karyawan ditambahkan manual: ' . (count($added) + $restored), [], $user);

        return count($added) + $restored;
    }

    public function removeAssignment(TrainingAssignment $row, User $user): void
    {
        $row->update(['removed_at' => now()]);
        $this->record($row->training, 'unassigned', 'Dikeluarkan dari training: ' . ($row->employee?->employee_name ?? $row->employee_id), [], $user);
    }

    /** HR memberi kesempatan lagi: percobaan dikosongkan (riwayat tetap). */
    public function resetAttempts(TrainingAssignment $row, User $user): void
    {
        $row->update(['attempts' => 0, 'completed_at' => null, 'completed_via' => null, 'best_score' => null]);
        $this->record($row->training, 'reset', 'Percobaan kuis diulang untuk ' . ($row->employee?->employee_name ?? $row->employee_id), [], $user);
    }

    // ── Belajar & kuis ──────────────────────────────────────────────

    /** Training yang sedang berjalan untuk karyawan ini, atau null. */
    public static function assignmentFor(Training $training, ?string $employeeId): ?TrainingAssignment
    {
        if (!$employeeId || $training->status !== 'published') return null;
        return TrainingAssignment::where('training_id', $training->id)->where('employee_id', $employeeId)->active()->first();
    }

    public function open(TrainingAssignment $row): TrainingAssignment
    {
        if (!$row->opened_at) $row->update(['opened_at' => now()]);
        return $row;
    }

    /** Selesai tanpa kuis (konfirmasi sudah mempelajari). */
    public function complete(TrainingAssignment $row, string $via): void
    {
        $training = $row->training;
        if ($training->hasQuiz()) {
            throw ValidationException::withMessages(['quiz' => 'Training ini diselesaikan dengan mengerjakan kuis.']);
        }
        if (!$row->opened_at) {
            throw ValidationException::withMessages(['opened' => 'Buka dan pelajari materinya dulu.']);
        }
        if ($row->completed_at) return;
        $row->update(['completed_at' => now(), 'completed_via' => $via, 'completed_revision' => $training->revision_no]);
    }

    /**
     * Soal untuk dikerjakan, tanpa kunci jawaban. Urutan soal & pilihan diacak kalau shuffle aktif;
     * setiap pilihan membawa indeks aslinya (i) supaya jawaban dinilai terhadap options di database.
     */
    public function quizFor(Training $training): array
    {
        $questions = $training->questions()->get();
        if ($training->shuffle) $questions = $questions->shuffle();

        return $questions->values()->map(function (TrainingQuestion $q, $n) use ($training) {
            $options = collect($q->options)->map(fn($text, $i) => ['i' => $i, 'text' => $text]);
            if ($training->shuffle) $options = $options->shuffle();
            return ['id' => $q->id, 'no' => $n + 1, 'question' => $q->question, 'options' => $options->values()->all()];
        })->all();
    }

    /**
     * Nilai satu pengerjaan. $answers: [question_id => option index asli]. Soal yang tidak dijawab = salah.
     * @return array{attempt: TrainingAttempt, passed: bool, score: int, review: array}
     */
    public function submit(TrainingAssignment $row, array $answers, string $via): array
    {
        return DB::transaction(function () use ($row, $answers, $via) {
            $row = TrainingAssignment::whereKey($row->id)->lockForUpdate()->firstOrFail();
            $training = $row->training()->with('questions')->first();

            if ($training->status !== 'published' || $row->removed_at) {
                throw ValidationException::withMessages(['quiz' => 'Training ini sudah tidak berjalan.']);
            }
            if ($training->questions->isEmpty()) {
                throw ValidationException::withMessages(['quiz' => 'Training ini tidak punya kuis.']);
            }
            if (!$row->opened_at) {
                throw ValidationException::withMessages(['quiz' => 'Pelajari materinya dulu sebelum mengerjakan kuis.']);
            }
            if ($row->completed_at) {
                throw ValidationException::withMessages(['quiz' => 'Anda sudah lulus training ini.']);
            }
            if ($row->outOfAttempts($training)) {
                throw ValidationException::withMessages(['quiz' => "Kesempatan mengerjakan sudah habis ({$training->max_attempts} kali). Hubungi HR untuk diberi kesempatan lagi."]);
            }

            $correct = 0;
            $log = [];
            foreach ($training->questions as $q) {
                $chosen = array_key_exists($q->id, $answers) && is_numeric($answers[$q->id]) ? (int) $answers[$q->id] : null;
                $ok = $chosen !== null && $chosen === $q->correct_index;
                $correct += $ok ? 1 : 0;
                $log[] = ['q' => $q->id, 'chosen' => $chosen, 'correct' => $ok];
            }
            $total = $training->questions->count();
            $score = (int) round($correct / $total * 100);
            $passed = $score >= $training->passing_score;

            $attempt = TrainingAttempt::create([
                'training_assignment_id' => $row->id, 'revision_no' => $training->revision_no, 'score' => $score,
                'correct' => $correct, 'total' => $total, 'passed' => $passed, 'answers' => $log, 'via' => $via,
            ]);
            $row->update(array_filter([
                'attempts'   => $row->attempts + 1,
                'best_score' => max((int) $row->best_score, $score),
                'completed_at' => $passed ? now() : null,
                'completed_via' => $passed ? $via : null,
                'completed_revision' => $passed ? $training->revision_no : null,
            ], fn($v) => $v !== null));

            return ['attempt' => $attempt, 'passed' => $passed, 'score' => $score, 'review' => $this->review($training, $log, $passed)];
        });
    }

    /**
     * Pembahasan satu pengerjaan. Kunci jawaban & penjelasan hanya ditampilkan setelah lulus,
     * supaya kuis tidak bisa diulang hanya dengan menyalin jawaban yang benar.
     */
    public function review(Training $training, array $log, bool $reveal): array
    {
        $questions = $training->relationLoaded('questions') ? $training->questions : $training->questions()->get();
        $byId = collect($log)->keyBy('q');

        return $questions->values()->map(function (TrainingQuestion $q, $n) use ($byId, $reveal) {
            $a = $byId->get($q->id);
            return [
                'no'          => $n + 1,
                'question'    => $q->question,
                'chosen'      => isset($a['chosen']) && isset($q->options[$a['chosen']]) ? $q->options[$a['chosen']] : null,
                'correct'     => (bool) ($a['correct'] ?? false),
                'answer'      => $reveal ? ($q->options[$q->correct_index] ?? null) : null,
                'explanation' => $reveal ? $q->explanation : null,
            ];
        })->all();
    }

    // ── Laporan ─────────────────────────────────────────────────────

    /** Ringkasan penerima satu training. */
    public static function summary(string $trainingId): array
    {
        $today = today()->toDateString();
        $r = DB::table('training_assignments')->where('training_id', $trainingId)->whereNull('removed_at')
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('SUM(completed_at IS NOT NULL) AS completed')
            ->selectRaw('SUM(completed_at IS NULL AND (opened_at IS NOT NULL OR attempts > 0)) AS in_progress')
            ->selectRaw('SUM(completed_at IS NULL AND opened_at IS NULL AND attempts = 0) AS unopened')
            ->selectRaw('SUM(completed_at IS NULL AND due_at < ?) AS overdue', [$today])
            ->selectRaw('AVG(best_score) AS avg_score')
            ->first();

        return [
            'total'       => (int) $r->total,
            'completed'   => (int) $r->completed,
            'in_progress' => (int) $r->in_progress,
            'unopened'    => (int) $r->unopened,
            'overdue'     => (int) $r->overdue,
            'avg_score'   => $r->avg_score !== null ? (int) round($r->avg_score) : null,
        ];
    }

    /** Kirim pengingat: batas besok, atau lewat batas (sekali per 3 hari). Mengembalikan jumlah orang. */
    public function remind(): int
    {
        $rows = TrainingAssignment::with('training:id,title,status')->active()->whereNull('completed_at')->whereNotNull('due_at')
            ->whereHas('training', fn($q) => $q->where('status', 'published'))
            ->where(fn($q) => $q->whereDate('due_at', today()->addDay())
                ->orWhere(fn($o) => $o->whereDate('due_at', '<', today())->where(fn($r) => $r->whereNull('reminded_at')->orWhere('reminded_at', '<', now()->subDays(3)))))
            ->where(fn($q) => $q->whereNull('reminded_at')->orWhere('reminded_at', '<', now()->subHours(20)))
            ->get();

        foreach ($rows->groupBy('training_id') as $group) {
            $t = $group->first()->training;
            foreach ($group->groupBy(fn($r) => $r->due_at->lt(today()) ? 'late' : 'soon') as $kind => $items) {
                $this->notify($t, $items->pluck('employee_id')->all(), 'training_reminder',
                    $kind === 'late' ? 'Training lewat batas' : 'Training berakhir besok',
                    $kind === 'late' ? "\"{$t->title}\" sudah lewat batas. Segera selesaikan." : "\"{$t->title}\" harus diselesaikan paling lambat besok.");
            }
            TrainingAssignment::whereIn('id', $group->pluck('id'))->update(['reminded_at' => now()]);
        }

        return $rows->count();
    }

    // ── Bantuan internal ───────────────────────────────────────────

    private function assertPublishable(Training $training): void
    {
        $errors = [];
        if ($training->content_type === 'editor' && !$training->hasReadableBody() && $training->attachments()->doesntExist()) {
            $errors['body'] = 'Materi masih kosong. Tulis isi, unggah file, atau tambahkan lampiran sebelum diterbitkan.';
        }
        if ($training->content_type === 'file' && !$training->file_path) {
            $errors['content_file'] = 'File materi belum diunggah.';
        }
        if ($training->scopes()->where('is_exclude', false)->doesntExist()) {
            $errors['scopes'] = 'Pilih siapa yang wajib mengikuti training ini.';
        }
        if ($errors) throw ValidationException::withMessages($errors);
    }

    /** @return string[] employee_id yang baru ditambahkan */
    private function insertMissing(Training $training, array $employeeIds, string $source, ?User $user): array
    {
        if (!$employeeIds) return [];
        $have = TrainingAssignment::where('training_id', $training->id)->whereIn('employee_id', $employeeIds)->pluck('employee_id')->flip();
        $now = now();
        $due = $training->due_days ? today()->addDays($training->due_days)->toDateString() : null;
        $rows = [];
        foreach (array_unique($employeeIds) as $id) {
            if ($have->has($id)) continue;
            $rows[] = [
                'id' => (string) Str::orderedUuid(), 'training_id' => $training->id, 'employee_id' => $id, 'source' => $source,
                'assigned_at' => $now, 'due_at' => $due, 'attempts' => 0, 'created_by' => $source === 'manual' ? $user?->id : null,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            TrainingAssignment::insertOrIgnore($chunk);
        }
        return array_column($rows, 'employee_id');
    }

    private function activeEmployeeIds(Training $training): array
    {
        return TrainingAssignment::where('training_id', $training->id)->active()->pluck('employee_id')->all();
    }

    private function notify(Training $training, iterable $employeeIds, string $type, string $title, string $body): void
    {
        try {
            PushNotifier::queue($employeeIds, $type, "{$type}:{$training->id}:{$training->revision_no}", $title, $body,
                ['url' => '/training/' . $training->id, 'training_id' => $training->id]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function syncScopes(Training $training, array $rows): void
    {
        TrainingScope::where('training_id', $training->id)->delete();
        foreach ($rows as $r) {
            TrainingScope::create([
                'training_id' => $training->id, 'scope_type' => $r['scope_type'], 'scope_id' => $r['scope_id'] ?? null,
                'scope_value' => $r['scope_value'] ?? null, 'is_exclude' => (bool) ($r['is_exclude'] ?? false),
            ]);
        }
    }

    /** Soal diganti seluruhnya; soal yang id-nya dikirim ulang tetap memakai id lama (riwayat jawaban tetap terbaca). */
    private function syncQuestions(Training $training, array $questions): void
    {
        $keep = [];
        foreach (array_values($questions) as $n => $q) {
            $attrs = [
                'training_id' => $training->id, 'question' => $q['question'], 'options' => array_values($q['options']),
                'correct_index' => (int) $q['correct'], 'explanation' => $q['explanation'] ?? null, 'sort_order' => $n + 1,
            ];
            $existing = !empty($q['id']) ? TrainingQuestion::where('training_id', $training->id)->find($q['id']) : null;
            if ($existing) {
                $existing->update($attrs);
                $keep[] = $existing->id;
            } else {
                $keep[] = TrainingQuestion::create($attrs)->id;
            }
        }
        TrainingQuestion::where('training_id', $training->id)->whereNotIn('id', $keep ?: ['-'])->delete();
    }

    private function storeContentFile(UploadedFile $file, Training $training): array
    {
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $body = null;
        if ($ext === 'docx') {
            try {
                $body = RichText::sanitize(DocxToHtml::convert($file->getRealPath()));
            } catch (\Throwable $e) {
                throw ValidationException::withMessages(['content_file' => 'File Word tidak bisa dibaca: ' . $e->getMessage()]);
            }
            if (trim(RichText::plain($body)) === '') {
                throw ValidationException::withMessages(['content_file' => 'File Word tidak berisi teks yang bisa ditampilkan.']);
            }
        }
        $path = $this->uploads->put($file, self::folder($training), 'materi', ['pdf', 'docx'], 's3', false, 'content_file');

        return [
            'file_path' => $path,
            'file_name' => mb_substr(basename($file->getClientOriginalName()), 0, 200),
            'file_mime' => $ext === 'pdf' ? 'application/pdf' : TrainingAttachment::MIMES['docx'],
            'file_size' => (int) $file->getSize(),
            'body'      => $body,
        ];
    }

    private function storeAttachments(array $files, Training $training): array
    {
        $out = [];
        foreach ($files as $file) {
            if (!$file instanceof UploadedFile) continue;
            $path = $this->uploads->put($file, self::folder($training) . '/lampiran', 'lampiran', array_keys(TrainingAttachment::MIMES), 's3', false, 'attachments');
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $out[] = [
                'path' => $path,
                'original_name' => mb_substr(basename($file->getClientOriginalName()), 0, 200),
                'mime' => TrainingAttachment::MIMES[$ext] ?? 'application/octet-stream',
                'size' => (int) (Storage::disk('s3')->size($path) ?: $file->getSize()),
            ];
        }
        return $out;
    }

    private function deleteFiles(array $paths): void
    {
        foreach (array_unique(array_filter($paths)) as $path) {
            if (Training::where('file_path', $path)->exists() || TrainingAttachment::where('path', $path)->exists()) continue;
            try {
                Storage::disk('s3')->delete($path);
            } catch (\Throwable $e) {
                Log::warning('Gagal menghapus file training', ['path' => $path, 'error' => $e->getMessage()]);
            }
        }
    }

    public function record(Training $training, string $event, string $description, array $properties = [], ?User $causer = null): void
    {
        try {
            activity('training')->performedOn($training)->causedBy($causer ?? auth()->user())->event($event)
                ->withProperties($properties + ['code' => $training->code])->log($description);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
