<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Sop;
use App\Models\SopApproval;
use App\Models\SopAttachment;
use App\Models\SopCategory;
use App\Models\SopReference;
use App\Models\SopScope;
use App\Models\SopVersion;
use App\Models\User;
use App\Support\DocxToHtml;
use App\Support\RichText;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Alur SOP (approval berurutan seperti SK / berita acara):
 *
 *   draf ─ajukan─► pending ─approver 1..n setuju─► approved ─terbitkan (ManageSop)─► published
 *                    │ kembalikan                                                   │ revisi baru terbit
 *                    ▼                                                              ▼
 *                 revision ─ajukan ulang (round naik, mulai approver 1)─►        superseded
 *
 * - Satu SOP hanya punya satu versi terbuka (draf / pending / revision / approved).
 * - Approver dipilih pengaju (1..MAX_APPROVERS orang, berurutan). Setiap persetujuan menyimpan
 *   SALINAN tanda tangan approver ke folder SOP.
 * - Saat terbit: versi berlaku sebelumnya menjadi superseded, distribusi dibuat dari scope
 *   (SopDistributionService), PDF arsip dibuat untuk isi editor / Word.
 * - File di S3: sop/{nomor}/rev-NN/ (isi, lampiran/, tanda-tangan/, pdf).
 * - Setiap langkah dicatat ke activity log (log_name "sop", subject = Sop).
 */
class SopService
{
    public const MAX_APPROVERS = 10;
    public const MAX_ATTACHMENTS = 10;
    public const BODY_MAX_CHARS = 100000;

    public function __construct(private UploadStorage $uploads, private SopDistributionService $distribution)
    {
    }

    public static function folder(Sop $sop, ?SopVersion $version = null): string
    {
        $code = trim(preg_replace('/[^A-Za-z0-9-]+/', '-', (string) $sop->code), '-') ?: $sop->id;
        return 'sop/' . $code . ($version ? '/rev-' . str_pad((string) $version->revision_no, 2, '0', STR_PAD_LEFT) : '');
    }

    // ── Draf ─────────────────────────────────────────────────────────────

    /**
     * Buat SOP baru beserta versi pertamanya (Rev. 00, draf).
     * $data: master (title, sop_category_id, company_id, owner_department_id, owner_employee_id,
     * review_cycle_months, code?) + isi versi (lihat saveVersion).
     */
    public function create(array $data, User $user): SopVersion
    {
        $version = DB::transaction(function () use ($data, $user) {
            $category = !empty($data['sop_category_id']) ? SopCategory::find($data['sop_category_id']) : null;
            $sop = Sop::create($this->masterFields($data) + [
                'code'       => !empty($data['code']) ? strtoupper(trim($data['code'])) : Sop::nextCode($category),
                'status'     => 'draft',
                'created_by' => $user->id,
            ]);

            return SopVersion::create([
                'sop_id'       => $sop->id,
                'revision_no'  => 0,
                'content_type' => $data['content_type'] ?? 'editor',
                'status'       => 'draft',
                'created_by'   => $user->id,
            ]);
        });

        try {
            $this->saveVersion($version, $data, $user, true);
        } catch (\Throwable $e) {
            // Upload / konversi gagal: SOP yang baru dibuat dibuang lagi supaya nomornya tidak menggantung
            $this->purge($version->sop);
            throw $e;
        }
        $this->record($version->sop, 'created', "{$this->actor($user)} membuat SOP {$version->sop->code} {$version->sop->title}", ['version' => $version->revision_label]);

        return $version->refresh();
    }

    /**
     * Simpan isi versi yang masih draf / revisi.
     * $data: content_type, body, change_summary, effective_date, requires_ack, ack_due_days,
     * approvers[], scopes[], references[], external_refs[], remove_attachments[]; file & attachments dari request.
     */
    public function saveVersion(SopVersion $version, array $data, User $user, bool $fresh = false): SopVersion
    {
        if (!$version->isEditable()) {
            throw ValidationException::withMessages(['status' => 'Versi ini sudah diajukan atau terbit, isinya tidak bisa diubah.']);
        }
        $sop = $version->sop;
        $contentType = ($data['content_type'] ?? $version->content_type) === 'file' ? 'file' : 'editor';

        // File isi & lampiran diunggah di luar transaksi
        $contentFile = $data['content_file'] ?? null;
        $newContent = null;
        if ($contentType === 'file' && $contentFile instanceof UploadedFile) {
            $newContent = $this->storeContentFile($contentFile, $sop, $version);
        }
        if ($contentType === 'file' && !$newContent && !$version->file_path) {
            throw ValidationException::withMessages(['content_file' => 'Unggah file SOP (PDF atau Word .docx).']);
        }
        $storedAttachments = $this->storeAttachments($data['attachments'] ?? [], $sop, $version);

        try {
            DB::transaction(function () use ($version, $sop, $data, $contentType, $newContent, $storedAttachments, $fresh) {
                $v = SopVersion::whereKey($version->id)->lockForUpdate()->firstOrFail();
                if (!$v->isEditable()) {
                    throw ValidationException::withMessages(['status' => 'Versi ini sudah diajukan atau terbit, isinya tidak bisa diubah.']);
                }

                if (!$fresh) {
                    $sop->update($this->masterFields($data));
                }

                $fields = [
                    'content_type'   => $contentType,
                    'change_summary' => $data['change_summary'] ?? null,
                    'effective_date' => $data['effective_date'] ?? null,
                    'requires_ack'   => (bool) ($data['requires_ack'] ?? true),
                    'ack_due_days'   => $data['ack_due_days'] ?? null,
                    'approver_ids'   => array_values($data['approvers'] ?? []),
                ];
                if ($contentType === 'editor') {
                    $fields['body'] = RichText::sanitize($data['body'] ?? '');
                    $old = [$v->file_path];
                    $fields += ['file_path' => null, 'file_name' => null, 'file_mime' => null, 'file_size' => 0];
                    DB::afterCommit(fn() => $this->deleteUnused($old));
                } elseif ($newContent) {
                    $old = [$v->file_path];
                    $fields += $newContent;
                    DB::afterCommit(fn() => $this->deleteUnused($old));
                }
                $v->update($fields);

                $this->syncScopes($v, $data['scopes'] ?? []);
                $this->syncReferences($sop, $data['references'] ?? [], $data['external_refs'] ?? []);

                if (!empty($data['remove_attachments'])) {
                    $gone = $v->attachments()->whereIn('id', $data['remove_attachments'])->get();
                    SopAttachment::whereIn('id', $gone->pluck('id'))->delete();
                    DB::afterCommit(fn() => $this->deleteUnused($gone->pluck('path')->all()));
                }
                $order = (int) $v->attachments()->max('sort_order');
                foreach ($storedAttachments as $a) {
                    SopAttachment::create($a + ['sop_version_id' => $v->id, 'sort_order' => ++$order]);
                }
                if ($v->attachments()->count() > self::MAX_ATTACHMENTS) {
                    throw ValidationException::withMessages(['attachments' => 'Maksimal ' . self::MAX_ATTACHMENTS . ' lampiran per versi.']);
                }
            });
        } catch (\Throwable $e) {
            // File yang sempat terunggah tidak dipakai
            $this->deleteUnused(array_filter([$newContent['file_path'] ?? null, ...array_column($storedAttachments, 'path')]));
            throw $e;
        }

        return $version->refresh();
    }

    private function masterFields(array $data): array
    {
        return [
            'title'               => trim((string) ($data['title'] ?? '')),
            'sop_category_id'     => $data['sop_category_id'] ?? null,
            'company_id'          => $data['company_id'] ?? null,
            'owner_department_id' => $data['owner_department_id'] ?? null,
            'owner_employee_id'   => $data['owner_employee_id'] ?? null,
            'review_cycle_months' => $data['review_cycle_months'] ?? null,
        ];
    }

    /** $rows: [['scope_type' => ..., 'scope_id' => ..., 'scope_value' => ..., 'is_exclude' => bool], ...] */
    private function syncScopes(SopVersion $version, array $rows): void
    {
        $version->scopes()->delete();
        $seen = [];
        foreach ($rows as $r) {
            $key = implode('|', [$r['scope_type'], $r['scope_id'] ?? '', $r['scope_value'] ?? '', (int) ($r['is_exclude'] ?? 0)]);
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            SopScope::create([
                'sop_version_id' => $version->id,
                'scope_type'     => $r['scope_type'],
                'scope_id'       => $r['scope_id'] ?? null,
                'scope_value'    => $r['scope_value'] ?? null,
                'is_exclude'     => (bool) ($r['is_exclude'] ?? false),
            ]);
        }
    }

    private function syncReferences(Sop $sop, array $relatedIds, array $external): void
    {
        $sop->references()->delete();
        foreach (array_unique(array_filter($relatedIds)) as $id) {
            if ($id === $sop->id) continue;
            SopReference::create(['sop_id' => $sop->id, 'related_sop_id' => $id]);
        }
        foreach ($external as $ref) {
            $title = trim((string) ($ref['title'] ?? ''));
            if ($title === '') continue;
            SopReference::create(['sop_id' => $sop->id, 'external_title' => $title, 'external_url' => $ref['url'] ?? null]);
        }
    }

    // ── Approval ─────────────────────────────────────────────────────────

    /** Ajukan draf / revisi ke approver berurutan. Putaran baru, mulai approver pertama. */
    public function submit(SopVersion $version, User $user): void
    {
        $approverIds = $this->validChain($version);
        $this->assertSubmittable($version);

        $round = DB::transaction(function () use ($version, $approverIds) {
            $v = SopVersion::whereKey($version->id)->lockForUpdate()->firstOrFail();
            if (!$v->isEditable()) {
                throw ValidationException::withMessages(['status' => 'Versi ini sudah diajukan.']);
            }
            $round = $v->round + 1;
            SopApproval::where('sop_version_id', $v->id)->whereIn('status', ['waiting', 'pending', 'approved'])
                ->update(['status' => 'voided', 'updated_at' => now()]);
            foreach ($approverIds as $i => $employeeId) {
                SopApproval::create([
                    'sop_version_id' => $v->id, 'employee_id' => $employeeId, 'sequence' => $i + 1,
                    'round' => $round, 'status' => $i === 0 ? 'pending' : 'waiting',
                ]);
            }
            $v->update(['status' => 'pending', 'round' => $round, 'submitted_at' => now(), 'approved_at' => null]);

            return $round;
        });

        $sop = $version->sop;
        $this->record($sop, $round > 1 ? 'resubmitted' : 'submitted',
            "{$this->actor($user)} " . ($round > 1 ? "mengajukan ulang (pengajuan ke-{$round})" : 'mengajukan') . " SOP {$sop->code} {$version->refresh()->revision_label} ke " . $this->chainText($approverIds),
            ['version' => $version->revision_label, 'round' => $round, 'approvers' => $this->names($approverIds)]);
    }

    /** Approver yang sedang mendapat giliran menyetujui. */
    public function approve(SopVersion $version, Employee $approver, ?string $signatureDataUrl, ?string $note): bool
    {
        $this->assertTurn($version, $approver);

        if (!$approver->signature) {
            if (!$signatureDataUrl) {
                throw ValidationException::withMessages(['signature' => 'Gambar tanda tangan Anda dulu.']);
            }
            $path = $this->uploads->putSignatureDataUrl($signatureDataUrl, 'employees-signatures-photos', $approver->employee_name . '-signature', 'signature');
            $approver->forceFill(['signature' => $path])->save();
        }

        [$finished, $step, $next, $total] = DB::transaction(function () use ($version, $approver, $note) {
            $v = SopVersion::whereKey($version->id)->lockForUpdate()->firstOrFail();
            $step = $v->currentStep();
            if ($v->status !== 'pending' || !$step || $step->employee_id !== $approver->id) {
                throw ValidationException::withMessages(['status' => 'SOP ini tidak sedang menunggu persetujuan Anda.']);
            }
            $step->update([
                'status'         => 'approved',
                'signature_path' => $this->copySignature($approver->signature, self::folder($v->sop, $v) . "/tanda-tangan/putaran-{$step->round}-ke-{$step->sequence}.png"),
                'note'           => $note ?: null,
                'acted_at'       => now(),
            ]);
            $next = SopApproval::with('employee')->where('sop_version_id', $v->id)->where('round', $step->round)
                ->where('status', 'waiting')->orderBy('sequence')->first();
            $total = SopApproval::where('sop_version_id', $v->id)->where('round', $step->round)->count();
            if ($next) {
                $next->update(['status' => 'pending']);
                return [false, $step, $next, $total];
            }
            $v->update(['status' => 'approved', 'approved_at' => now()]);
            return [true, $step, null, $total];
        });

        $sop = $version->sop;
        $this->record($sop, 'step_approved',
            "{$approver->employee_name} menyetujui SOP {$sop->code} {$version->revision_label} sebagai approver ke-{$step->sequence} dari {$total}"
                . ($next ? ', diteruskan ke ' . ($next->employee?->employee_name ?? 'approver berikutnya') : '')
                . ($note ? ". Catatan: {$note}" : ''),
            ['version' => $version->revision_label, 'round' => $step->round, 'sequence' => $step->sequence, 'note' => $note ?: null]);
        if ($finished) {
            $this->record($sop, 'approved', "SOP {$sop->code} {$version->revision_label} disetujui semua approver ({$total} orang), menunggu diterbitkan HR", ['version' => $version->revision_label]);
        }

        return $finished;
    }

    public function returnForRevision(SopVersion $version, Employee $approver, string $note): void
    {
        $step = DB::transaction(function () use ($version, $approver, $note) {
            $v = SopVersion::whereKey($version->id)->lockForUpdate()->firstOrFail();
            $step = $v->currentStep();
            if ($v->status !== 'pending' || !$step || $step->employee_id !== $approver->id) {
                throw ValidationException::withMessages(['status' => 'SOP ini tidak sedang menunggu persetujuan Anda.']);
            }
            $step->update(['status' => 'returned', 'note' => $note, 'acted_at' => now()]);
            SopApproval::where('sop_version_id', $v->id)->where('round', $step->round)->where('status', 'waiting')
                ->update(['status' => 'voided', 'updated_at' => now()]);
            $v->update(['status' => 'revision']);
            return $step;
        });

        $sop = $version->sop;
        $this->record($sop, 'returned', "{$approver->employee_name} mengembalikan SOP {$sop->code} {$version->revision_label} untuk revisi di langkah ke-{$step->sequence}. Alasan: {$note}",
            ['version' => $version->revision_label, 'round' => $step->round, 'sequence' => $step->sequence, 'note' => $note]);
    }

    /** Batalkan versi yang belum terbit. Versi pertama yang dibatalkan membuat SOP ikut dicabut. */
    public function cancel(SopVersion $version, User $user): void
    {
        DB::transaction(function () use ($version) {
            $v = SopVersion::whereKey($version->id)->lockForUpdate()->firstOrFail();
            if (!in_array($v->status, ['draft', 'pending', 'revision', 'approved'], true)) {
                throw ValidationException::withMessages(['status' => 'Versi ini tidak bisa dibatalkan.']);
            }
            SopApproval::where('sop_version_id', $v->id)->whereIn('status', ['waiting', 'pending'])
                ->update(['status' => 'voided', 'updated_at' => now()]);
            $v->update(['status' => 'cancelled']);
        });

        $sop = $version->sop;
        $this->record($sop, 'cancelled', "{$this->actor($user)} membatalkan SOP {$sop->code} {$version->revision_label}", ['version' => $version->revision_label]);
    }

    // ── Terbit, revisi, cabut ────────────────────────────────────────────

    /** Terbitkan versi yang sudah disetujui semua approver (ManageSop). Mengembalikan jumlah penerima. */
    public function publish(SopVersion $version, User $user, string $effectiveDate, bool $requiresAck, ?int $ackDueDays): int
    {
        [$previous, $sop] = DB::transaction(function () use ($version, $user, $effectiveDate, $requiresAck, $ackDueDays) {
            $v = SopVersion::whereKey($version->id)->lockForUpdate()->firstOrFail();
            if ($v->status !== 'approved') {
                throw ValidationException::withMessages(['status' => 'Hanya versi yang sudah disetujui semua approver yang bisa diterbitkan.']);
            }
            $sop = Sop::whereKey($v->sop_id)->lockForUpdate()->firstOrFail();
            if ($sop->status === 'obsolete') {
                throw ValidationException::withMessages(['status' => 'SOP ini sudah dicabut.']);
            }

            $previous = $sop->current_version_id ? SopVersion::find($sop->current_version_id) : null;
            if ($previous && $previous->id !== $v->id) {
                $previous->update(['status' => 'superseded', 'superseded_at' => now()]);
            }

            $v->update([
                'status' => 'published', 'published_at' => now(), 'published_by' => $user->id,
                'effective_date' => $effectiveDate, 'requires_ack' => $requiresAck, 'ack_due_days' => $requiresAck ? $ackDueDays : null,
            ]);
            $sop->update([
                'status' => 'active',
                'current_version_id' => $v->id,
                'next_review_at' => $sop->review_cycle_months ? \Carbon\Carbon::parse($effectiveDate)->addMonthsNoOverflow($sop->review_cycle_months) : null,
            ]);

            return [$previous, $sop];
        });

        $version->refresh();
        $count = $this->distribution->distribute($version, $user);
        $this->storeArchivePdf($version);

        $this->record($sop, 'published',
            "{$this->actor($user)} menerbitkan SOP {$sop->code} {$version->revision_label}, berlaku mulai " . $version->effective_date->locale('id')->translatedFormat('j F Y')
                . ", didistribusikan ke {$count} karyawan" . ($previous && $previous->id !== $version->id ? " (menggantikan {$previous->revision_label})" : ''),
            ['version' => $version->revision_label, 'recipients' => $count]);

        return $count;
    }

    /** Revisi baru dari versi yang berlaku: isi, scope, lampiran, dan approver disalin ke draf. */
    public function newRevision(Sop $sop, User $user): SopVersion
    {
        $version = DB::transaction(function () use ($sop, $user) {
            $s = Sop::whereKey($sop->id)->lockForUpdate()->firstOrFail();
            if ($s->status !== 'active' || !$s->current_version_id) {
                throw ValidationException::withMessages(['status' => 'Revisi baru hanya bisa dibuat dari SOP yang sedang berlaku.']);
            }
            if (SopVersion::where('sop_id', $s->id)->whereIn('status', SopVersion::OPEN)->exists()) {
                throw ValidationException::withMessages(['status' => 'SOP ini sudah punya revisi yang sedang dikerjakan.']);
            }
            $current = SopVersion::with(['scopes', 'attachments'])->findOrFail($s->current_version_id);
            $max = (int) SopVersion::where('sop_id', $s->id)->max('revision_no');

            $new = SopVersion::create([
                'sop_id' => $s->id, 'revision_no' => $max + 1, 'content_type' => $current->content_type,
                'body' => $current->body, 'file_path' => $current->file_path, 'file_name' => $current->file_name,
                'file_mime' => $current->file_mime, 'file_size' => $current->file_size,
                'status' => 'draft', 'approver_ids' => $current->approver_ids,
                'requires_ack' => $current->requires_ack, 'ack_due_days' => $current->ack_due_days, 'created_by' => $user->id,
            ]);
            foreach ($current->scopes as $sc) {
                SopScope::create($sc->only(['scope_type', 'scope_id', 'scope_value', 'is_exclude']) + ['sop_version_id' => $new->id]);
            }
            foreach ($current->attachments as $a) {
                SopAttachment::create($a->only(['title', 'path', 'original_name', 'mime', 'size', 'sort_order']) + ['sop_version_id' => $new->id]);
            }

            return $new;
        });

        $this->record($sop, 'revision_created', "{$this->actor($user)} membuat draf {$version->revision_label} untuk SOP {$sop->code}", ['version' => $version->revision_label]);

        return $version;
    }

    /** Cabut SOP: versi berlaku tidak lagi dibaca karyawan, versi terbuka dibatalkan. */
    public function obsolete(Sop $sop, User $user, string $reason): void
    {
        DB::transaction(function () use ($sop, $user, $reason) {
            $s = Sop::whereKey($sop->id)->lockForUpdate()->firstOrFail();
            if ($s->status === 'obsolete') {
                throw ValidationException::withMessages(['status' => 'SOP ini sudah dicabut.']);
            }
            SopVersion::where('sop_id', $s->id)->where('status', 'published')->update(['status' => 'superseded', 'superseded_at' => now()]);
            $open = SopVersion::where('sop_id', $s->id)->whereIn('status', SopVersion::OPEN)->pluck('id');
            SopApproval::whereIn('sop_version_id', $open)->whereIn('status', ['waiting', 'pending'])->update(['status' => 'voided', 'updated_at' => now()]);
            SopVersion::whereIn('id', $open)->update(['status' => 'cancelled']);
            $s->update(['status' => 'obsolete', 'obsoleted_at' => now(), 'obsoleted_by' => $user->id, 'obsolete_reason' => $reason, 'next_review_at' => null]);
        });

        $this->record($sop, 'obsoleted', "{$this->actor($user)} mencabut SOP {$sop->code}. Alasan: {$reason}");
    }

    // ── PDF ──────────────────────────────────────────────────────────────

    /**
     * PDF SOP. $copyFor diisi untuk salinan terkendali (nama penerima & waktu tercetak di setiap halaman).
     * Hanya untuk isi editor / Word (PDF upload memakai file aslinya).
     */
    public function pdf(SopVersion $version, ?string $copyFor = null)
    {
        $version->loadMissing(['sop.category', 'sop.company', 'sop.ownerDepartment', 'sop.owner', 'approvals.employee']);
        $image = function (?string $path): ?string {
            if (!$path) return null;
            try {
                if (!Storage::disk('s3')->exists($path)) return null;
                return 'data:image/png;base64,' . base64_encode(Storage::disk('s3')->get($path));
            } catch (\Throwable $e) {
                return null;
            }
        };
        $steps = $version->approvals->where('round', $version->round)->where('status', 'approved')->sortBy('sequence')->values()
            ->map(function ($s) use ($image) { $s->signatureData = $image($s->signature_path); return $s; });

        return Pdf::loadView('pages.Sop.pdf', [
            'version' => $version,
            'sop'     => $version->sop,
            'steps'   => $steps,
            'copyFor' => $copyFor,
        ])->setPaper('a4');
    }

    /**
     * Unduhan untuk pembaca (web / aplikasi), tercatat di riwayat SOP. Hak akses dicek pemanggil
     * (SopAccess::download). PDF upload → file aslinya; isi editor / Word → PDF salinan terkendali
     * dengan nama & NIP pengunduh serta waktu unduh di setiap halaman.
     */
    public function downloadFor(SopVersion $version, User $user, string $channel = 'web')
    {
        $version->loadMissing('sop');
        $sop = $version->sop;
        $who = $this->actor($user);
        $name = self::downloadName($version) . '.pdf';
        $via = $channel === 'mobile' ? ' lewat aplikasi' : '';
        $props = ['version' => $version->revision_label, 'channel' => $channel];

        if ($version->isPdf()) {
            abort_unless($version->file_path && Storage::disk('s3')->exists($version->file_path), 404, 'File SOP tidak ditemukan.');
            $this->record($sop, 'downloaded', "{$who} mengunduh file SOP {$sop->code} {$version->revision_label}{$via}", $props, $user);

            return response(Storage::disk('s3')->get($version->file_path))
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'attachment; filename="' . $name . '"')
                ->header('X-Content-Type-Options', 'nosniff')
                ->header('Cache-Control', 'no-store, private');
        }

        abort_unless($version->hasReadableBody(), 404, 'SOP ini belum punya isi untuk diunduh.');
        $nip = $user->employee?->employee_pengenal;
        $copyFor = $who . ($nip ? " ({$nip})" : '') . ', ' . now()->locale('id')->translatedFormat('j F Y H:i');
        $this->record($sop, 'downloaded', "{$who} mengunduh salinan terkendali SOP {$sop->code} {$version->revision_label}{$via}", $props, $user);

        return $this->pdf($version, $copyFor)->download($name)->header('Cache-Control', 'no-store, private');
    }

    /** Nama file unduhan tanpa ekstensi, mis. SOP-HR-001-Rev-02. */
    public static function downloadName(SopVersion $version): string
    {
        $version->loadMissing('sop');
        $raw = $version->sop->code . '-' . $version->revision_label;
        return trim(preg_replace('/[^A-Za-z0-9_-]+/', '-', $raw), '-') ?: 'sop';
    }

    private function storeArchivePdf(SopVersion $version): void
    {
        if ($version->isPdf()) {
            $version->update(['pdf_path' => $version->file_path]);
            return;
        }
        try {
            $path = self::folder($version->sop, $version) . '/' . self::folderCode($version->sop) . '-' . strtolower(str_replace([' ', '.'], '', $version->revision_label)) . '.pdf';
            Storage::disk('s3')->put($path, $this->pdf($version)->output(), ['ContentType' => 'application/pdf']);
            $version->update(['pdf_path' => $path]);
        } catch (\Throwable $e) {
            // PDF arsip gagal tidak membatalkan penerbitan; bisa diunduh ulang dari halaman SOP
            Log::warning('PDF arsip SOP gagal dibuat', ['sop_version_id' => $version->id, 'error' => $e->getMessage()]);
        }
    }

    private static function folderCode(Sop $sop): string
    {
        return trim(preg_replace('/[^A-Za-z0-9-]+/', '-', (string) $sop->code), '-') ?: 'sop';
    }

    // ── File ─────────────────────────────────────────────────────────────

    /** PDF disimpan apa adanya; Word .docx juga dikonversi ke HTML untuk dibaca. */
    private function storeContentFile(UploadedFile $file, Sop $sop, SopVersion $version): array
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

        $path = $this->uploads->put($file, self::folder($sop, $version), 'isi-' . $sop->code, ['pdf', 'docx'], 's3', false, 'content_file');

        return [
            'file_path' => $path,
            'file_name' => mb_substr(basename($file->getClientOriginalName()), 0, 200),
            'file_mime' => $ext === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'file_size' => (int) $file->getSize(),
            'body'      => $body,
        ];
    }

    private function storeAttachments(array $files, Sop $sop, SopVersion $version): array
    {
        $out = [];
        foreach ($files as $file) {
            if (!$file instanceof UploadedFile) continue;
            $path = $this->uploads->put($file, self::folder($sop, $version) . '/lampiran', 'lampiran',
                array_merge(UploadStorage::IMAGES, ['pdf']), 's3', false, 'attachments');
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $out[] = [
                'path' => $path,
                'original_name' => mb_substr(basename($file->getClientOriginalName()), 0, 200),
                'mime' => ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'][$ext] ?? 'application/octet-stream',
                'size' => (int) (Storage::disk('s3')->size($path) ?: $file->getSize()),
            ];
        }
        return $out;
    }

    /** Hapus file yang tidak lagi dipakai versi mana pun (revisi menyalin path, bukan file). */
    private function deleteUnused(array $paths): void
    {
        foreach (array_unique(array_filter($paths)) as $path) {
            $used = SopVersion::where('file_path', $path)->orWhere('pdf_path', $path)->exists()
                || SopAttachment::where('path', $path)->exists();
            if ($used) continue;
            try {
                Storage::disk('s3')->delete($path);
            } catch (\Throwable $e) {
                report($e);
            }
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
        return $source;
    }

    /** SOP baru yang gagal disimpan: hapus beserta filenya. */
    private function purge(Sop $sop): void
    {
        try {
            Storage::disk('s3')->deleteDirectory(self::folder($sop));
        } catch (\Throwable $e) {
            report($e);
        }
        DB::transaction(function () use ($sop) {
            $ids = SopVersion::where('sop_id', $sop->id)->pluck('id');
            SopAttachment::whereIn('sop_version_id', $ids)->delete();
            SopScope::whereIn('sop_version_id', $ids)->delete();
            SopReference::where('sop_id', $sop->id)->delete();
            Sop::whereKey($sop->id)->update(['current_version_id' => null]);
            SopVersion::whereIn('id', $ids)->delete();
            Sop::whereKey($sop->id)->delete();
        });
    }

    // ── Pembantu ─────────────────────────────────────────────────────────

    /** Approver valid: 1..MAX karyawan aktif, unik, bukan pembuat versi. */
    private function validChain(SopVersion $version): array
    {
        $ids = array_values(array_unique(array_filter((array) $version->approver_ids, 'is_string')));
        if (!$ids || count($ids) > self::MAX_APPROVERS) {
            throw ValidationException::withMessages(['approvers' => 'Pilih 1 sampai ' . self::MAX_APPROVERS . ' approver sebelum mengajukan.']);
        }
        $active = Employee::where('status', 'Active')->whereIn('id', $ids)->pluck('id')->all();
        $inactive = array_diff($ids, $active);
        if ($inactive) {
            throw ValidationException::withMessages(['approvers' => 'Ada approver yang sudah tidak aktif. Ganti di form SOP lalu ajukan lagi.']);
        }
        $creatorEmployee = $version->creator?->employee_id;
        if ($creatorEmployee && in_array($creatorEmployee, $ids, true)) {
            throw ValidationException::withMessages(['approvers' => 'Pembuat SOP tidak bisa menjadi approver.']);
        }
        return $ids;
    }

    /** Syarat isi sebelum diajukan. */
    private function assertSubmittable(SopVersion $version): void
    {
        $sop = $version->sop;
        $errors = [];
        if (trim((string) $sop->title) === '') $errors['title'] = 'Judul SOP wajib diisi.';
        if ($version->content_type === 'editor' && !$version->hasReadableBody()) $errors['body'] = 'Isi SOP masih kosong.';
        if ($version->content_type === 'file' && !$version->file_path) $errors['content_file'] = 'File SOP belum diunggah.';
        if (!$version->scopes()->where('is_exclude', false)->exists()) $errors['scopes'] = 'Tentukan siapa yang wajib menjalankan SOP ini (scope).';
        if ($version->revision_no > 0 && trim((string) $version->change_summary) === '') $errors['change_summary'] = 'Tulis ringkasan perubahan dari revisi sebelumnya.';
        if ($errors) throw ValidationException::withMessages($errors);
    }

    private function assertTurn(SopVersion $version, Employee $approver): void
    {
        $step = $version->currentStep();
        if ($version->status !== 'pending' || !$step || $step->employee_id !== $approver->id) {
            throw ValidationException::withMessages(['status' => 'SOP ini tidak sedang menunggu persetujuan Anda.']);
        }
    }

    public function record(Sop $sop, string $event, string $description, array $properties = [], ?User $causer = null): void
    {
        try {
            activity('sop')->performedOn($sop)->causedBy($causer ?? auth()->user())->event($event)
                ->withProperties($properties + ['code' => $sop->code])->log($description);
        } catch (\Throwable $e) {
            Log::warning('Activity log SOP gagal', ['sop_id' => $sop->id, 'event' => $event, 'error' => $e->getMessage()]);
        }
    }

    private function actor(User $user): string
    {
        return $user->employee?->employee_name ?? $user->username ?? 'Pengguna';
    }

    private function names(array $ids): array
    {
        $names = Employee::whereIn('id', $ids)->pluck('employee_name', 'id');
        return array_values(array_map(fn($id) => $names[$id] ?? '-', $ids));
    }

    private function chainText(array $ids): string
    {
        return collect($this->names($ids))->map(fn($n, $i) => ($i + 1) . ". {$n}")->implode(', ');
    }
}
