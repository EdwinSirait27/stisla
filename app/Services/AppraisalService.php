<?php

namespace App\Services;

use App\Models\Appraisal;
use App\Models\AppraisalApproval;
use App\Models\AppraisalCategory;
use App\Models\AppraisalGrade;
use App\Models\AppraisalPeriod;
use App\Models\AppraisalScore;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * Alur appraisal:
 *
 *   karyawan membuat (CreateAppraisal, selama periode dibuka) ─► atasan (approve.appraisal.manager)
 *        ─► HR (approve.appraisal.hr, siapa saja yang aktif) ─► direktur (approve.appraisal.director) ─► approved
 *
 * - Atasan = atasan aktif dari employee_atasans (utama dulu) yang punya approve.appraisal.manager.
 *   Tidak ada atasan seperti itu: langsung ke HR.
 * - Langkah pertama (atasan, atau HR kalau tanpa atasan) adalah PENILAI: mengisi nilai faktor,
 *   Bagian II, III dan V saat menyetujui. Karyawan mengisi Bagian IV saat membuat/merevisi.
 * - Dikembalikan (oleh langkah mana pun): status revision, revision_number +1, karyawan merevisi lalu
 *   mengajukan ulang; persetujuan dimulai lagi dari langkah pertama. Nilai yang sudah diisi tetap ada.
 * - Karyawan tidak bisa menyetujui appraisal miliknya sendiri di langkah HR / direktur.
 * - PDF hanya setelah approved.
 */
class AppraisalService
{
    public const STAGE_PERMISSIONS = [
        'manager'  => 'approve.appraisal.manager',
        'hr'       => 'approve.appraisal.hr',
        'director' => 'approve.appraisal.director',
    ];

    public function __construct(private UploadStorage $uploads)
    {
    }

    // ── Pengaturan & data pendukung ─────────────────────────────────────

    public static function openPeriod(): ?AppraisalPeriod
    {
        return AppraisalPeriod::open()->orderBy('end_date')->first();
    }

    /** Atasan aktif (utama dulu) yang punya approve.appraisal.manager; null kalau tidak ada. */
    public static function managerFor(Employee $employee): ?Employee
    {
        $candidates = $employee->atasanList()
            ->where('employees_tables.status', 'Active')
            ->where('employees_tables.id', '!=', $employee->id)
            ->orderByDesc('employee_atasans.is_primary')->orderBy('employee_atasans.created_at')
            ->with('users')
            ->get();

        return $candidates->first(fn(Employee $e) => self::userCan($e->users, self::STAGE_PERMISSIONS['manager']));
    }

    /** Karyawan aktif yang user-nya punya permission ini (lewat role atau langsung). */
    public static function employeeIdsWithPermission(string $permission): array
    {
        try {
            $ids = User::permission($permission)->whereNotNull('employee_id')->pluck('employee_id');
        } catch (PermissionDoesNotExist) {
            return [];
        }

        return Employee::whereIn('id', $ids)->where('status', 'Active')->pluck('id')->all();
    }

    /** Bawahan langsung (employee_atasans). */
    public static function subordinateIds(Employee $employee): array
    {
        return DB::table('employee_atasans')->where('atasan_id', $employee->id)->pluck('employee_id')->unique()->values()->all();
    }

    public static function positionName(Employee $employee): ?string
    {
        return $employee->position()
            ->orderByDesc('employee_positions.is_primary')->orderBy('employee_positions.created_at')
            ->value('position_tables.name')
            ?: Position::whereKey($employee->position_id)->value('name');
    }

    private static function userCan(?User $user, string $permission): bool
    {
        try {
            return (bool) $user?->hasPermissionTo($permission);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }

    // ── Hak akses ──────────────────────────────────────────────────────

    /** Tahap HR/direktur yang boleh disetujui user ini (tahap atasan ditentukan per appraisal). */
    public static function poolStages(User $user): array
    {
        return array_values(array_filter(['hr', 'director'], fn($s) => self::userCan($user, self::STAGE_PERMISSIONS[$s])));
    }

    public static function isApprover(User $user): bool
    {
        return collect(self::STAGE_PERMISSIONS)->contains(fn($p) => self::userCan($user, $p));
    }

    /**
     * Appraisal yang boleh dilihat: semua (ManageAppraisal), milik sendiri, bawahan
     * (ManageAttendanceMobileSPVManager), yang pernah/sedang ia setujui, dan yang sedang menunggu di
     * tahap HR/direktur kalau ia punya permission tahap itu.
     */
    public function visibleQuery(User $user, Employee $me): Builder
    {
        $query = Appraisal::query();
        if ($user->can('ManageAppraisal')) {
            return $query;
        }

        $subordinates = $user->can('ManageAttendanceMobileSPVManager') ? self::subordinateIds($me) : [];
        $stages = self::poolStages($user);

        return $query->where(function ($w) use ($me, $subordinates, $stages) {
            $w->where('employee_id', $me->id)
                ->orWhereHas('approvals', fn($a) => $a->where('employee_id', $me->id));
            if ($subordinates) {
                $w->orWhereIn('employee_id', $subordinates);
            }
            if ($stages) {
                $w->orWhere(fn($x) => $x->where('status', 'pending')->whereIn('current_stage', $stages));
            }
        });
    }

    /** Appraisal yang sedang menunggu tindakan saya. */
    public function awaitingQuery(User $user, Employee $me): Builder
    {
        $canManager = self::userCan($user, self::STAGE_PERMISSIONS['manager']);
        $stages = self::poolStages($user);

        return Appraisal::query()->where('status', 'pending')->where(function ($w) use ($me, $canManager, $stages) {
            $w->whereRaw('1 = 0');
            if ($canManager) {
                $w->orWhere(fn($x) => $x->where('current_stage', 'manager')
                    ->whereHas('approvals', fn($a) => $a->where('stage', 'manager')->where('status', 'pending')->where('employee_id', $me->id)));
            }
            if ($stages) {
                $w->orWhere(fn($x) => $x->whereIn('current_stage', $stages)->where('employee_id', '!=', $me->id));
            }
        });
    }

    public function canView(User $user, Employee $me, Appraisal $appraisal): bool
    {
        return $this->visibleQuery($user, $me)->whereKey($appraisal->id)->exists();
    }

    public function currentStep(Appraisal $appraisal): ?AppraisalApproval
    {
        return AppraisalApproval::where('appraisal_id', $appraisal->id)->where('status', 'pending')
            ->orderByDesc('revision_number')->orderBy('sequence')->first();
    }

    public function canAct(User $user, Employee $me, Appraisal $appraisal, ?AppraisalApproval $step = null): bool
    {
        $step ??= $this->currentStep($appraisal);
        if ($appraisal->status !== 'pending' || !$step || $me->status !== 'Active') {
            return false;
        }
        if (!self::userCan($user, self::STAGE_PERMISSIONS[$step->stage])) {
            return false;
        }

        return $step->stage === 'manager'
            ? $step->employee_id === $me->id
            : $appraisal->employee_id !== $me->id;
    }

    /** Langkah pertama tiap revisi adalah penilai (mengisi nilai, Bagian II, III, V). */
    public function isAssessorStep(AppraisalApproval $step): bool
    {
        return $step->sequence === 1;
    }

    // ── Alur ───────────────────────────────────────────────────────────

    /**
     * @param array{rated_position_name:?string,position_since:?string,career_target:?string,career_goal:?string,employee_comment:?string} $data
     */
    public function submit(Employee $employee, AppraisalPeriod $period, array $data, ?string $signatureDataUrl): Appraisal
    {
        if (!$period->isOpen()) {
            throw ValidationException::withMessages(['period' => 'Periode appraisal sedang tidak dibuka.']);
        }
        $this->ensureSignature($employee, $signatureDataUrl);
        $manager = self::managerFor($employee);
        $this->ensureApproversExist($employee);

        $appraisal = DB::transaction(function () use ($employee, $period, $data, $manager) {
            $exists = Appraisal::where('employee_id', $employee->id)->where('period_id', $period->id)
                ->where('status', '!=', 'cancelled')->lockForUpdate()->exists();
            if ($exists) {
                throw ValidationException::withMessages(['period' => 'Anda sudah punya appraisal di periode ini.']);
            }

            $employee->loadMissing('company');
            $appraisal = new Appraisal([
                'company_id'          => $employee->company_id,
                'employee_id'         => $employee->id,
                'period_id'           => $period->id,
                'revision_number'     => 0,
                'status'              => 'pending',
                'manager_id'          => $manager?->id,
                'position_name'       => self::positionName($employee),
                'last_appraisal_date' => Appraisal::where('employee_id', $employee->id)->where('status', 'approved')->max('appraisal_date'),
                'join_date'           => $employee->getRawOriginal('join_date') ?: null,
                'effective_date'      => $period->effective_date,
                'include_supervisor'  => DB::table('employee_atasans')->where('atasan_id', $employee->id)->exists(),
                'submitted_at'        => now(),
            ] + $this->employeeFields($data));
            $appraisal->document_number = Appraisal::nextDocumentNumber($employee->company);
            $appraisal->save();

            $this->snapshotFactors($appraisal);
            $this->createSteps($appraisal, $manager);

            return $appraisal;
        });

        $this->snapshotSubmitterSignature($appraisal, $employee);
        $this->record($appraisal, 'submitted', "{$employee->employee_name} mengajukan appraisal {$appraisal->document_number}, diteruskan ke "
            . ($manager ? "atasan ({$manager->employee_name})" : 'HR (tidak ada atasan dengan permission approve.appraisal.manager)'));

        return $appraisal;
    }

    /** Ajukan ulang setelah dikembalikan; persetujuan mulai lagi dari langkah pertama revisi ini. */
    public function resubmit(Appraisal $appraisal, Employee $employee, array $data, ?string $signatureDataUrl): Appraisal
    {
        $this->ensureSignature($employee, $signatureDataUrl);
        $manager = self::managerFor($employee);
        $this->ensureApproversExist($employee);

        DB::transaction(function () use ($appraisal, $employee, $data, $manager) {
            $row = Appraisal::whereKey($appraisal->id)->lockForUpdate()->firstOrFail();
            if ($row->status !== 'revision' || $row->employee_id !== $employee->id) {
                throw ValidationException::withMessages(['status' => 'Appraisal ini tidak sedang menunggu revisi Anda.']);
            }
            $row->update($this->employeeFields($data) + [
                'status'       => 'pending',
                'manager_id'   => $manager?->id,
                'submitted_at' => now(),
            ]);
            $this->createSteps($row, $manager);
        });

        $appraisal->refresh();
        $this->snapshotSubmitterSignature($appraisal, $employee);
        $this->record($appraisal, 'resubmitted', "{$employee->employee_name} mengajukan ulang appraisal {$appraisal->document_number} (revisi {$appraisal->revision_label}), persetujuan mulai lagi dari "
            . ($manager ? "atasan ({$manager->employee_name})" : 'HR'));

        return $appraisal;
    }

    /**
     * Menyetujui langkah yang sedang berjalan. $assessment wajib untuk penilai:
     * scores [score_id => 1..5], include_supervisor, improvement_areas, strengths, development_plan,
     * appraiser_comment, rated_position_name, effective_date.
     */
    public function approve(Appraisal $appraisal, User $user, Employee $me, ?array $assessment, ?string $signatureDataUrl, ?string $note): void
    {
        $step = $this->currentStep($appraisal);
        if (!$this->canAct($user, $me, $appraisal, $step)) {
            throw ValidationException::withMessages(['status' => 'Appraisal ini tidak sedang menunggu persetujuan Anda.']);
        }
        $this->ensureSignature($me, $signatureDataUrl);

        [$finished, $step, $next] = DB::transaction(function () use ($appraisal, $me, $assessment, $note) {
            $row = Appraisal::whereKey($appraisal->id)->lockForUpdate()->firstOrFail();
            $step = AppraisalApproval::where('appraisal_id', $row->id)->where('revision_number', $row->revision_number)
                ->where('status', 'pending')->lockForUpdate()->first();
            if ($row->status !== 'pending' || !$step) {
                throw ValidationException::withMessages(['status' => 'Appraisal ini sudah diproses orang lain.']);
            }

            if ($this->isAssessorStep($step)) {
                $this->applyAssessment($row, $assessment ?? []);
            }

            $step->update([
                'employee_id'    => $me->id,
                'status'         => 'approved',
                'position_name'  => self::positionName($me),
                'signature_path' => $this->copySignature($me->signature, $this->folder($row) . "/tanda-tangan/{$step->stage}-rev-{$row->revision_number}.png"),
                'note'           => $note ?: null,
                'acted_at'       => now(),
            ]);

            $next = AppraisalApproval::where('appraisal_id', $row->id)->where('revision_number', $row->revision_number)
                ->where('status', 'waiting')->orderBy('sequence')->first();
            if ($next) {
                $next->update(['status' => 'pending']);
                $row->update(['current_stage' => $next->stage]);
                return [false, $step, $next];
            }

            $row->update(['status' => 'approved', 'current_stage' => null, 'completed_at' => now()]);
            return [true, $step, null];
        });

        $appraisal->refresh();
        $this->record($appraisal, 'step_approved', "{$me->employee_name} menyetujui appraisal {$appraisal->document_number} sebagai {$step->stage_label}"
            . ($next ? ", diteruskan ke {$next->stage_label}" : '') . ($note ? ". Catatan: {$note}" : ''));
        if ($finished) {
            $this->record($appraisal, 'approved', "Appraisal {$appraisal->document_number} disetujui lengkap (nilai {$appraisal->overall_score}, {$appraisal->overall_grade})");
        }
    }

    public function returnForRevision(Appraisal $appraisal, User $user, Employee $me, string $note): void
    {
        $step = $this->currentStep($appraisal);
        if (!$this->canAct($user, $me, $appraisal, $step)) {
            throw ValidationException::withMessages(['status' => 'Appraisal ini tidak sedang menunggu persetujuan Anda.']);
        }

        $step = DB::transaction(function () use ($appraisal, $me, $note) {
            $row = Appraisal::whereKey($appraisal->id)->lockForUpdate()->firstOrFail();
            $step = AppraisalApproval::where('appraisal_id', $row->id)->where('revision_number', $row->revision_number)
                ->where('status', 'pending')->lockForUpdate()->first();
            if ($row->status !== 'pending' || !$step) {
                throw ValidationException::withMessages(['status' => 'Appraisal ini sudah diproses orang lain.']);
            }

            $step->update(['employee_id' => $me->id, 'status' => 'returned', 'position_name' => self::positionName($me), 'note' => $note, 'acted_at' => now()]);
            AppraisalApproval::where('appraisal_id', $row->id)->where('revision_number', $row->revision_number)
                ->where('status', 'waiting')->update(['status' => 'voided', 'updated_at' => now()]);
            // Dikembalikan: nomor revisi naik, langkah revisi berikutnya dibuat saat diajukan ulang
            $row->update(['status' => 'revision', 'current_stage' => null, 'revision_number' => $row->revision_number + 1]);

            return $step;
        });

        $appraisal->refresh();
        $this->record($appraisal, 'returned', "{$me->employee_name} ({$step->stage_label}) mengembalikan appraisal {$appraisal->document_number} untuk revisi {$appraisal->revision_label}. Alasan: {$note}");
    }

    public function cancel(Appraisal $appraisal, Employee $me): void
    {
        DB::transaction(function () use ($appraisal, $me) {
            $row = Appraisal::whereKey($appraisal->id)->lockForUpdate()->firstOrFail();
            if (!in_array($row->status, ['pending', 'revision'], true) || $row->employee_id !== $me->id) {
                throw ValidationException::withMessages(['status' => 'Appraisal ini tidak bisa dibatalkan.']);
            }
            AppraisalApproval::where('appraisal_id', $row->id)->whereIn('status', ['waiting', 'pending'])
                ->update(['status' => 'voided', 'updated_at' => now()]);
            $row->update(['status' => 'cancelled', 'current_stage' => null]);
        });

        $appraisal->refresh();
        $this->record($appraisal, 'cancelled', "{$me->employee_name} membatalkan appraisal {$appraisal->document_number}");
    }

    // ── internal ───────────────────────────────────────────────────────

    private function employeeFields(array $data): array
    {
        return [
            'rated_position_name' => $data['rated_position_name'] ?? null,
            'position_since'      => $data['position_since'] ?? null,
            'career_target'       => $data['career_target'] ?? null,
            'career_goal'         => $data['career_goal'] ?? null,
            'employee_comment'    => $data['employee_comment'] ?? null,
        ];
    }

    /** HR & direktur harus ada (selain karyawan itu sendiri), supaya appraisal tidak tertahan. */
    private function ensureApproversExist(Employee $employee): void
    {
        foreach (['hr' => 'HR (approve.appraisal.hr)', 'director' => 'direktur (approve.appraisal.director)'] as $stage => $label) {
            $ids = array_diff(self::employeeIdsWithPermission(self::STAGE_PERMISSIONS[$stage]), [$employee->id]);
            if (!$ids) {
                throw ValidationException::withMessages(['period' => "Belum ada approver {$label} yang aktif. Hubungi admin."]);
            }
        }
    }

    private function snapshotFactors(Appraisal $appraisal): void
    {
        $categories = AppraisalCategory::where('is_active', true)->orderBy('sort_order')->orderBy('name')
            ->with(['factors' => fn($q) => $q->where('is_active', true)])->get();

        $order = 0;
        foreach ($categories as $category) {
            foreach ($category->factors as $factor) {
                AppraisalScore::create([
                    'appraisal_id'    => $appraisal->id,
                    'factor_id'       => $factor->id,
                    'category_name'   => $category->name,
                    'supervisor_only' => $category->supervisor_only,
                    'factor_name'     => $factor->name,
                    'description'     => $factor->description,
                    'levels'          => $factor->levels(),
                    'weight'          => $factor->weight ?: 1,
                    'sort_order'      => ++$order,
                ]);
            }
        }

        if ($order === 0) {
            throw ValidationException::withMessages(['period' => 'Belum ada faktor appraisal yang aktif. Hubungi HR.']);
        }
    }

    private function createSteps(Appraisal $appraisal, ?Employee $manager): void
    {
        $stages = $manager ? ['manager', 'hr', 'director'] : ['hr', 'director'];
        foreach ($stages as $i => $stage) {
            AppraisalApproval::create([
                'appraisal_id'    => $appraisal->id,
                'stage'           => $stage,
                'sequence'        => $i + 1,
                'revision_number' => $appraisal->revision_number,
                'employee_id'     => $stage === 'manager' ? $manager->id : null,
                'status'          => $i === 0 ? 'pending' : 'waiting',
            ]);
        }
        $appraisal->update(['current_stage' => $stages[0]]);
    }

    private function applyAssessment(Appraisal $appraisal, array $a): void
    {
        $includeSupervisor = (bool) ($a['include_supervisor'] ?? $appraisal->include_supervisor);
        $scores = AppraisalScore::where('appraisal_id', $appraisal->id)->get();
        $input = $a['scores'] ?? [];

        $missing = [];
        $sum = 0.0;
        $weights = 0.0;
        foreach ($scores as $score) {
            $rated = !$score->supervisor_only || $includeSupervisor;
            $value = isset($input[$score->id]) ? (int) $input[$score->id] : null;
            if ($rated && ($value === null || $value < 1 || $value > 5)) {
                $missing[] = $score->factor_name;
                continue;
            }
            $score->update(['score' => $rated ? $value : null]);
            if ($rated) {
                $sum += $value * $score->weight;
                $weights += $score->weight;
            }
        }
        if ($missing) {
            throw ValidationException::withMessages(['scores' => 'Beri nilai 1-5 untuk semua faktor. Belum dinilai: ' . implode(', ', $missing) . '.']);
        }

        $overall = $weights > 0 ? round($sum / $weights, 2) : null;
        $appraisal->update([
            'include_supervisor'  => $includeSupervisor,
            'improvement_areas'   => $a['improvement_areas'] ?? null,
            'strengths'           => $a['strengths'] ?? null,
            'development_plan'    => $a['development_plan'] ?? null,
            'appraiser_comment'   => $a['appraiser_comment'] ?? null,
            'rated_position_name' => ($a['rated_position_name'] ?? null) ?: $appraisal->rated_position_name,
            'effective_date'      => ($a['effective_date'] ?? null) ?: $appraisal->effective_date,
            'appraisal_date'      => today(),
            'overall_score'       => $overall,
            'overall_grade'       => AppraisalGrade::labelFor($overall),
        ]);
    }

    /** Tanpa tanda tangan di profil: wajib menggambar, lalu disimpan ke profil. */
    private function ensureSignature(Employee $employee, ?string $signatureDataUrl): void
    {
        if ($employee->signature) return;
        if (!$signatureDataUrl) {
            throw ValidationException::withMessages(['signature' => 'Gambar tanda tangan Anda dulu.']);
        }
        $path = $this->uploads->putSignatureDataUrl($signatureDataUrl, 'employees-signatures-photos', $employee->employee_name . '-signature', 'signature');
        $employee->forceFill(['signature' => $path])->save();
    }

    /** Folder S3: documents/appraisal/{nomor dengan "/" diganti "-"}. */
    public function folder(Appraisal $appraisal): string
    {
        $number = trim(preg_replace('/[^A-Za-z0-9-]+/', '-', (string) $appraisal->document_number), '-') ?: $appraisal->id;
        return 'documents/appraisal/' . $number;
    }

    private function snapshotSubmitterSignature(Appraisal $appraisal, Employee $employee): void
    {
        $path = $this->copySignature($employee->fresh()->signature, $this->folder($appraisal) . "/tanda-tangan/karyawan-rev-{$appraisal->revision_number}.png");
        if ($path) {
            $appraisal->update(['submitter_signature_path' => $path]);
        }
    }

    private function copySignature(?string $source, string $target): ?string
    {
        if (!$source) return null;
        try {
            $disk = Storage::disk('s3');
            if ($disk->exists($source)) {
                $disk->copy($source, $target);
                return $target;
            }
        } catch (\Throwable $e) {
            report($e);
        }
        return $source; // cadangan: pakai path profil
    }

    private function record(Appraisal $appraisal, string $event, string $description): void
    {
        try {
            activity('appraisal')
                ->performedOn($appraisal)
                ->causedBy(auth()->user())
                ->event($event)
                ->withProperties(['document_number' => $appraisal->document_number, 'status' => $appraisal->status, 'revision' => $appraisal->revision_number])
                ->log($description);
        } catch (\Throwable $e) {
            Log::warning('Activity log appraisal gagal', ['appraisal_id' => $appraisal->id, 'event' => $event, 'error' => $e->getMessage()]);
        }
    }
}
