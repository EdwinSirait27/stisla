<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Kpi;
use App\Models\KpiApproval;
use App\Models\KpiItem;
use App\Models\KpiPeriod;
use App\Models\KpiScale;
use App\Models\KpiTemplate;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * Alur KPI:
 *
 *   karyawan membuat (CreateKpi, periode dibuka) ─► draf: isi target & realisasi ─► ajukan
 *        ─► atasan (approve.kpi.manager) ─► HR (approve.kpi.hr, siapa saja yang aktif) ─► approved
 *
 * - Indikator diambil dari template position karyawan (bobot tetap, target bisa disesuaikan).
 * - Capaian per indikator: makin tinggi makin baik = realisasi / target; makin rendah makin baik =
 *   target / realisasi; dibatasi achievement_cap periode. Skor 1-5 dari kpi_scales.
 *   Nilai akhir = rata-rata skor tertimbang bobot; label dari skala dengan skor terdekat.
 * - Atasan = atasan aktif (employee_atasans, utama dulu) yang punya approve.kpi.manager; tanpa itu langsung HR.
 * - Dikembalikan: status revision, revision_number +1, karyawan memperbaiki lalu mengajukan ulang dari langkah pertama.
 * - Karyawan tidak bisa menyetujui KPI miliknya sendiri. PDF hanya setelah approved.
 */
class KpiService
{
    public const STAGE_PERMISSIONS = [
        'manager' => 'approve.kpi.manager',
        'hr'      => 'approve.kpi.hr',
    ];

    public function __construct(private UploadStorage $uploads)
    {
    }

    // ── Data pendukung ─────────────────────────────────────────────────

    public static function openPeriods()
    {
        return KpiPeriod::open()->orderBy('end_date')->get();
    }

    /** Position utama karyawan (pivot is_primary dulu, lalu kolom position_id). */
    public static function positionId(Employee $employee): ?string
    {
        return DB::table('employee_positions')->where('employee_id', $employee->id)
            ->orderByDesc('is_primary')->orderBy('created_at')->value('position_id')
            ?: $employee->position_id;
    }

    public static function templateFor(Employee $employee): ?KpiTemplate
    {
        $positionId = self::positionId($employee);
        return $positionId ? KpiTemplate::with('items')->where('position_id', $positionId)->where('is_active', true)->first() : null;
    }

    public static function managerFor(Employee $employee): ?Employee
    {
        return $employee->atasanList()
            ->where('employees_tables.status', 'Active')
            ->where('employees_tables.id', '!=', $employee->id)
            ->orderByDesc('employee_atasans.is_primary')->orderBy('employee_atasans.created_at')
            ->with('users')->get()
            ->first(fn(Employee $e) => self::userCan($e->users, self::STAGE_PERMISSIONS['manager']));
    }

    private static function userCan(?User $user, string $permission): bool
    {
        try {
            return (bool) $user?->hasPermissionTo($permission);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }

    // ── Perhitungan ────────────────────────────────────────────────────

    /** Capaian % satu indikator, dibatasi 0..cap. Null kalau target/realisasi belum diisi. */
    public static function achievement(string $direction, ?float $target, ?float $actual, int $cap): ?float
    {
        if ($target === null || $actual === null) return null;

        if ($direction === 'higher') {
            $value = $target > 0 ? $actual / $target * 100 : ($actual > 0 ? $cap : 100);
        } else {
            // Makin rendah makin baik: realisasi 0 = capaian maksimal
            $value = $actual > 0 ? $target / $actual * 100 : $cap;
        }

        return round(min(max($value, 0), $cap), 2);
    }

    public static function scoreFor(?float $achievement, $scales): ?int
    {
        if ($achievement === null) return null;
        return $scales->first(fn($s) => $achievement >= $s->min_achievement)?->score ?? $scales->last()?->score;
    }

    /** Hitung ulang capaian & skor semua indikator dan nilai akhir KPI. */
    public function calculate(Kpi $kpi): void
    {
        $scales = KpiScale::ordered();
        $cap = $kpi->period?->achievement_cap ?: 120;
        $sum = 0.0;
        $weights = 0.0;
        $complete = true;

        foreach ($kpi->items()->get() as $item) {
            $achievement = self::achievement($item->direction, $item->target, $item->actual, $cap);
            $score = self::scoreFor($achievement, $scales);
            $item->update(['achievement' => $achievement, 'score' => $score]);
            if ($score === null) {
                $complete = false;
                continue;
            }
            $sum += $score * $item->weight;
            $weights += $item->weight;
        }

        $total = $complete && $weights > 0 ? round($sum / $weights, 2) : null;
        $kpi->update([
            'total_score' => $total,
            'grade'       => $total === null ? null : $scales->sortBy(fn($s) => abs($s->score - $total))->first()?->label,
        ]);
    }

    // ── Hak akses ──────────────────────────────────────────────────────

    public static function poolStages(User $user): array
    {
        return self::userCan($user, self::STAGE_PERMISSIONS['hr']) ? ['hr'] : [];
    }

    public static function isApprover(User $user): bool
    {
        return collect(self::STAGE_PERMISSIONS)->contains(fn($p) => self::userCan($user, $p));
    }

    /**
     * KPI yang boleh dilihat: semua (ManageKpi), milik sendiri, bawahan langsung (ManageKpiSPVManager),
     * yang pernah/sedang ia setujui, dan yang menunggu tahap HR kalau ia punya approve.kpi.hr.
     * Draf hanya terlihat oleh pemiliknya dan ManageKpi.
     */
    public function visibleQuery(User $user, Employee $me): Builder
    {
        $query = Kpi::query();
        if ($user->can('ManageKpi')) {
            return $query;
        }

        $subordinates = $user->can('ManageKpiSPVManager') ? AppraisalService::subordinateIds($me) : [];
        $stages = self::poolStages($user);

        return $query->where(function ($w) use ($me, $subordinates, $stages) {
            $w->where('employee_id', $me->id)
                ->orWhereHas('approvals', fn($a) => $a->where('employee_id', $me->id));
            if ($subordinates) {
                $w->orWhere(fn($x) => $x->whereIn('employee_id', $subordinates)->where('status', '!=', 'draft'));
            }
            if ($stages) {
                $w->orWhere(fn($x) => $x->where('status', 'pending')->whereIn('current_stage', $stages));
            }
        });
    }

    public function awaitingQuery(User $user, Employee $me): Builder
    {
        $canManager = self::userCan($user, self::STAGE_PERMISSIONS['manager']);
        $stages = self::poolStages($user);

        return Kpi::query()->where('status', 'pending')->where(function ($w) use ($me, $canManager, $stages) {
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

    public function canView(User $user, Employee $me, Kpi $kpi): bool
    {
        return $this->visibleQuery($user, $me)->whereKey($kpi->id)->exists();
    }

    public function currentStep(Kpi $kpi): ?KpiApproval
    {
        return KpiApproval::where('kpi_id', $kpi->id)->where('status', 'pending')
            ->orderByDesc('revision_number')->orderBy('sequence')->first();
    }

    public function canAct(User $user, Employee $me, Kpi $kpi, ?KpiApproval $step = null): bool
    {
        $step ??= $this->currentStep($kpi);
        if ($kpi->status !== 'pending' || !$step || $me->status !== 'Active') return false;
        if (!self::userCan($user, self::STAGE_PERMISSIONS[$step->stage])) return false;

        return $step->stage === 'manager' ? $step->employee_id === $me->id : $kpi->employee_id !== $me->id;
    }

    // ── Alur ───────────────────────────────────────────────────────────

    /** Buat draf KPI dari template position karyawan. */
    public function create(Employee $employee, KpiPeriod $period): Kpi
    {
        if (!$period->isOpen()) {
            throw ValidationException::withMessages(['period_id' => 'Periode KPI ini sedang tidak dibuka.']);
        }
        $template = self::templateFor($employee);
        if (!$template || $template->items->isEmpty()) {
            throw ValidationException::withMessages(['period_id' => 'Position Anda belum punya template KPI. Hubungi HR.']);
        }

        $kpi = DB::transaction(function () use ($employee, $period, $template) {
            $exists = Kpi::where('employee_id', $employee->id)->where('period_id', $period->id)
                ->where('status', '!=', 'cancelled')->lockForUpdate()->exists();
            if ($exists) {
                throw ValidationException::withMessages(['period_id' => 'Anda sudah punya KPI di periode ini.']);
            }

            $employee->loadMissing('company');
            $kpi = new Kpi([
                'company_id'    => $employee->company_id,
                'employee_id'   => $employee->id,
                'period_id'     => $period->id,
                'position_id'   => $template->position_id,
                'position_name' => AppraisalService::positionName($employee),
                'status'        => 'draft',
            ]);
            $kpi->document_number = Kpi::nextDocumentNumber($employee->company);
            $kpi->save();

            foreach ($template->items as $i => $t) {
                KpiItem::create([
                    'kpi_id'           => $kpi->id,
                    'template_item_id' => $t->id,
                    'name'             => $t->name,
                    'description'      => $t->description,
                    'unit'             => $t->unit,
                    'direction'        => $t->direction,
                    'weight'           => $t->weight,
                    'target'           => $t->default_target,
                    'sort_order'       => $i + 1,
                ]);
            }

            return $kpi;
        });

        $this->record($kpi, 'created', "{$employee->employee_name} membuat draf KPI {$kpi->document_number} periode {$period->name}");

        return $kpi;
    }

    /**
     * Simpan isian karyawan (draf atau revisi).
     * @param array{items: array<string, array{target:?string, actual:?string, note:?string}>, employee_note:?string} $data
     */
    public function save(Kpi $kpi, Employee $employee, array $data): void
    {
        DB::transaction(function () use ($kpi, $employee, $data) {
            $row = Kpi::whereKey($kpi->id)->lockForUpdate()->firstOrFail();
            if (!$row->isEditable() || $row->employee_id !== $employee->id) {
                throw ValidationException::withMessages(['status' => 'KPI ini tidak bisa diubah.']);
            }
            foreach ($row->items()->get() as $item) {
                $in = $data['items'][$item->id] ?? null;
                if (!$in) continue;
                $item->update([
                    'target' => self::number($in['target'] ?? null),
                    'actual' => self::number($in['actual'] ?? null),
                    'note'   => trim((string) ($in['note'] ?? '')) ?: null,
                ]);
            }
            $row->update(['employee_note' => trim((string) ($data['employee_note'] ?? '')) ?: null]);
            $this->calculate($row);
        });
    }

    /** Ajukan (dari draf) atau ajukan ulang (dari revisi). */
    public function submit(Kpi $kpi, Employee $employee, array $data, ?string $signatureDataUrl): Kpi
    {
        $kpi->loadMissing('period');
        if ($kpi->status === 'draft' && !$kpi->period->isOpen()) {
            throw ValidationException::withMessages(['status' => 'Batas pengisian KPI periode ini sudah lewat.']);
        }
        $this->save($kpi, $employee, $data);

        $missing = $kpi->items()->where(fn($q) => $q->whereNull('target')->orWhereNull('actual'))->pluck('name');
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages(['items' => 'Isi target dan realisasi semua indikator. Belum lengkap: ' . $missing->implode(', ') . '.']);
        }
        $this->ensureSignature($employee, $signatureDataUrl);
        $hr = array_diff(AppraisalService::employeeIdsWithPermission(self::STAGE_PERMISSIONS['hr']), [$employee->id]);
        if (!$hr) {
            throw ValidationException::withMessages(['status' => 'Belum ada approver HR (approve.kpi.hr) yang aktif. Hubungi admin.']);
        }
        $manager = self::managerFor($employee);
        $resubmit = $kpi->status === 'revision';

        DB::transaction(function () use ($kpi, $employee, $manager) {
            $row = Kpi::whereKey($kpi->id)->lockForUpdate()->firstOrFail();
            if (!$row->isEditable() || $row->employee_id !== $employee->id) {
                throw ValidationException::withMessages(['status' => 'KPI ini tidak bisa diajukan.']);
            }
            $stages = $manager ? ['manager', 'hr'] : ['hr'];
            foreach ($stages as $i => $stage) {
                KpiApproval::create([
                    'kpi_id'          => $row->id,
                    'stage'           => $stage,
                    'sequence'        => $i + 1,
                    'revision_number' => $row->revision_number,
                    'employee_id'     => $stage === 'manager' ? $manager->id : null,
                    'status'          => $i === 0 ? 'pending' : 'waiting',
                ]);
            }
            $row->update(['status' => 'pending', 'current_stage' => $stages[0], 'manager_id' => $manager?->id, 'submitted_at' => now()]);
        });

        $kpi->refresh();
        $path = $this->copySignature($employee->fresh()->signature, $this->folder($kpi) . "/tanda-tangan/karyawan-rev-{$kpi->revision_number}.png");
        if ($path) $kpi->update(['submitter_signature_path' => $path]);

        $this->record($kpi, $resubmit ? 'resubmitted' : 'submitted',
            "{$employee->employee_name} " . ($resubmit ? "mengajukan ulang KPI {$kpi->document_number} (revisi {$kpi->revision_label})" : "mengajukan KPI {$kpi->document_number}")
            . ' ke ' . ($manager ? "atasan ({$manager->employee_name})" : 'HR (tidak ada atasan dengan approve.kpi.manager)')
            . ", nilai {$kpi->total_score} ({$kpi->grade})");

        return $kpi;
    }

    public function approve(Kpi $kpi, User $user, Employee $me, ?string $signatureDataUrl, ?string $note): void
    {
        $step = $this->currentStep($kpi);
        if (!$this->canAct($user, $me, $kpi, $step)) {
            throw ValidationException::withMessages(['status' => 'KPI ini tidak sedang menunggu persetujuan Anda.']);
        }
        $this->ensureSignature($me, $signatureDataUrl);

        [$finished, $step, $next] = DB::transaction(function () use ($kpi, $me, $note) {
            $row = Kpi::whereKey($kpi->id)->lockForUpdate()->firstOrFail();
            $step = KpiApproval::where('kpi_id', $row->id)->where('revision_number', $row->revision_number)
                ->where('status', 'pending')->lockForUpdate()->first();
            if ($row->status !== 'pending' || !$step) {
                throw ValidationException::withMessages(['status' => 'KPI ini sudah diproses orang lain.']);
            }
            $step->update([
                'employee_id'    => $me->id,
                'status'         => 'approved',
                'position_name'  => AppraisalService::positionName($me),
                'signature_path' => $this->copySignature($me->signature, $this->folder($row) . "/tanda-tangan/{$step->stage}-rev-{$row->revision_number}.png"),
                'note'           => $note ?: null,
                'acted_at'       => now(),
            ]);
            $next = KpiApproval::where('kpi_id', $row->id)->where('revision_number', $row->revision_number)
                ->where('status', 'waiting')->orderBy('sequence')->first();
            if ($next) {
                $next->update(['status' => 'pending']);
                $row->update(['current_stage' => $next->stage]);
                return [false, $step, $next];
            }
            $row->update(['status' => 'approved', 'current_stage' => null, 'completed_at' => now()]);
            return [true, $step, null];
        });

        $kpi->refresh();
        $this->record($kpi, 'step_approved', "{$me->employee_name} menyetujui KPI {$kpi->document_number} sebagai {$step->stage_label}"
            . ($next ? ", diteruskan ke {$next->stage_label}" : '') . ($note ? ". Catatan: {$note}" : ''));
        if ($finished) {
            $this->record($kpi, 'approved', "KPI {$kpi->document_number} disetujui lengkap (nilai {$kpi->total_score}, {$kpi->grade})");
        }
    }

    public function returnForRevision(Kpi $kpi, User $user, Employee $me, string $note): void
    {
        $step = $this->currentStep($kpi);
        if (!$this->canAct($user, $me, $kpi, $step)) {
            throw ValidationException::withMessages(['status' => 'KPI ini tidak sedang menunggu persetujuan Anda.']);
        }

        $step = DB::transaction(function () use ($kpi, $me, $note) {
            $row = Kpi::whereKey($kpi->id)->lockForUpdate()->firstOrFail();
            $step = KpiApproval::where('kpi_id', $row->id)->where('revision_number', $row->revision_number)
                ->where('status', 'pending')->lockForUpdate()->first();
            if ($row->status !== 'pending' || !$step) {
                throw ValidationException::withMessages(['status' => 'KPI ini sudah diproses orang lain.']);
            }
            $step->update(['employee_id' => $me->id, 'status' => 'returned', 'position_name' => AppraisalService::positionName($me), 'note' => $note, 'acted_at' => now()]);
            KpiApproval::where('kpi_id', $row->id)->where('revision_number', $row->revision_number)
                ->where('status', 'waiting')->update(['status' => 'voided', 'updated_at' => now()]);
            $row->update(['status' => 'revision', 'current_stage' => null, 'revision_number' => $row->revision_number + 1]);
            return $step;
        });

        $kpi->refresh();
        $this->record($kpi, 'returned', "{$me->employee_name} ({$step->stage_label}) mengembalikan KPI {$kpi->document_number} untuk revisi {$kpi->revision_label}. Alasan: {$note}");
    }

    public function cancel(Kpi $kpi, Employee $me): void
    {
        DB::transaction(function () use ($kpi, $me) {
            $row = Kpi::whereKey($kpi->id)->lockForUpdate()->firstOrFail();
            if (!in_array($row->status, ['draft', 'pending', 'revision'], true) || $row->employee_id !== $me->id) {
                throw ValidationException::withMessages(['status' => 'KPI ini tidak bisa dibatalkan.']);
            }
            KpiApproval::where('kpi_id', $row->id)->whereIn('status', ['waiting', 'pending'])->update(['status' => 'voided', 'updated_at' => now()]);
            $row->update(['status' => 'cancelled', 'current_stage' => null]);
        });

        $kpi->refresh();
        $this->record($kpi, 'cancelled', "{$me->employee_name} membatalkan KPI {$kpi->document_number}");
    }

    // ── PDF ────────────────────────────────────────────────────────────

    public function pdf(Kpi $kpi): \Barryvdh\DomPDF\PDF
    {
        $kpi->load(['items', 'approvals.employee', 'employee', 'company', 'period']);

        $image = function (?string $path): ?string {
            try {
                if (!$path || !Storage::disk('s3')->exists($path)) return null;
                return 'data:image/png;base64,' . base64_encode(Storage::disk('s3')->get($path));
            } catch (\Throwable $e) {
                report($e);
                return null;
            }
        };
        $steps = $kpi->approvals->where('revision_number', $kpi->revision_number)->where('status', 'approved')
            ->sortBy('sequence')->values()->map(function ($s) use ($image) {
                $s->signatureData = $image($s->signature_path);
                return $s;
            });
        $logo = $kpi->company?->foto && is_file(public_path('storage/' . $kpi->company->foto))
            ? public_path('storage/' . $kpi->company->foto) : null;

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('documents.kpi', [
            'kpi'               => $kpi,
            'company'           => $kpi->company,
            'logo'              => $logo,
            'steps'             => $steps,
            'scales'            => KpiScale::ordered(),
            'employeeSignature' => $image($kpi->submitter_signature_path) ?? $image($kpi->employee?->signature),
        ])->setPaper('a4');
    }

    // ── internal ───────────────────────────────────────────────────────

    /** 1500000.5 → "1.500.000,5"; null → "-". Untuk tampilan dan isi awal input. */
    public static function fmt($value, string $empty = '-'): string
    {
        if ($value === null || $value === '') return $empty;
        $s = number_format((float) $value, 2, ',', '.');
        return rtrim(rtrim($s, '0'), ',');
    }

    /** "1.500.000", "1500000", "95,5" → float; kosong → null. */
    public static function number($value): ?float
    {
        $value = trim((string) $value);
        if ($value === '') return null;
        // Format Indonesia: titik ribuan, koma desimal
        if (preg_match('/^-?[\d.]+(,\d+)?$/', $value) && (str_contains($value, ',') || substr_count($value, '.') > 1 || preg_match('/\.\d{3}$/', $value))) {
            $value = str_replace(['.', ','], ['', '.'], $value);
        }
        return is_numeric($value) ? (float) $value : null;
    }

    private function ensureSignature(Employee $employee, ?string $signatureDataUrl): void
    {
        if ($employee->signature) return;
        if (!$signatureDataUrl) {
            throw ValidationException::withMessages(['signature' => 'Gambar tanda tangan Anda dulu.']);
        }
        $path = $this->uploads->putSignatureDataUrl($signatureDataUrl, 'employees-signatures-photos', $employee->employee_name . '-signature', 'signature');
        $employee->forceFill(['signature' => $path])->save();
    }

    public function folder(Kpi $kpi): string
    {
        $number = trim(preg_replace('/[^A-Za-z0-9-]+/', '-', (string) $kpi->document_number), '-') ?: $kpi->id;
        return 'documents/kpi/' . $number;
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
        return $source;
    }

    private function record(Kpi $kpi, string $event, string $description): void
    {
        try {
            activity('kpi')->performedOn($kpi)->causedBy(auth()->user())->event($event)
                ->withProperties(['document_number' => $kpi->document_number, 'status' => $kpi->status, 'revision' => $kpi->revision_number])
                ->log($description);
        } catch (\Throwable $e) {
            Log::warning('Activity log KPI gagal', ['kpi_id' => $kpi->id, 'event' => $event, 'error' => $e->getMessage()]);
        }
    }
}
