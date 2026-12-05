<?php

namespace App\Services;

use App\Mail\MemoExternalMail;
use App\Mail\MemoMail;
use App\Models\Employee;
use App\Models\Memo;
use App\Models\MemoApproval;
use App\Models\MemoExternalRecipient;
use App\Models\MemoRecipient;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Alur memo (sama dengan berita acara):
 *
 *   ajukan (pending) ─► approver 1 ─► approver 2 ... (in_review) ─► semua setuju ─► approved
 *                 │ kembalikan
 *                 ▼
 *         revision ─► pengaju memperbaiki ─► ajukan ulang (putaran baru, mulai approver 1)
 *
 * - Approver dipilih & diurutkan sendiri oleh pengaju (tanpa atasan otomatis), bukan dirinya sendiri.
 * - Email lewat queue ke company_email: approver saat gilirannya, pengaju saat dikembalikan/disetujui.
 *   Setelah disetujui semua: internal memo dikirim ke Kepada + Tembusan; external memo dikirim ke alamat
 *   email luar (PDF terlampir) dan tembusan karyawan.
 * - Penerima (kepada/tembusan) baru bisa membuka memo setelah disetujui semua.
 */
class MemoService
{
    public const MAX_APPROVERS = 10;
    public const MAX_TO = 50;
    public const MAX_CC = 20;
    public const MAX_EXTERNAL = 20;

    public function __construct(private UploadStorage $uploads)
    {
    }

    // ── Hak akses ──────────────────────────────────────────────────────

    public static function canCreate(User $user, string $type): bool
    {
        return $user->can(Memo::TYPES[$type]['create']);
    }

    public static function canManage(User $user, string $type): bool
    {
        return $user->can(Memo::TYPES[$type]['manage']);
    }

    /** Pengaju, approver (semua putaran), pemegang Manage*, atau penerima setelah memo disetujui. */
    public function canView(User $user, Employee $me, Memo $memo): bool
    {
        return $memo->employee_id === $me->id
            || self::canManage($user, $memo->type)
            || $memo->approvals()->where('employee_id', $me->id)->exists()
            || ($memo->status === 'approved' && $memo->recipients()->where('employee_id', $me->id)->exists());
    }

    public function currentStep(Memo $memo): ?MemoApproval
    {
        return MemoApproval::where('memo_id', $memo->id)->where('status', 'pending')
            ->orderByDesc('round')->orderBy('sequence')->first();
    }

    // ── Alur ───────────────────────────────────────────────────────────

    /**
     * @param array{subject:string,to_text:?string,body:string} $content
     * @param array{approvers:string[],to:string[],cc:string[],external:string[]} $people
     */
    public function submit(string $type, Employee $submitter, array $content, array $people): Memo
    {
        $people = $this->normalize($type, $submitter, $people);

        $memo = DB::transaction(function () use ($type, $submitter, $content, $people) {
            $submitter->loadMissing('company');
            $memo = new Memo($content + [
                'type'         => $type,
                'company_id'   => $submitter->company_id,
                'employee_id'  => $submitter->id,
                'status'       => 'pending',
                'round'        => 1,
                'submitted_at' => now(),
            ]);
            $memo->document_number = Memo::nextDocumentNumber($type, $submitter->company);
            $memo->save();

            $this->createApprovals($memo, $people['approvers'], 1);
            $this->syncRecipients($memo, $people);

            return $memo;
        });

        $this->snapshotSubmitterSignature($memo, $submitter);
        $this->record($memo, 'submitted', "{$submitter->employee_name} mengajukan {$memo->type_label} {$memo->document_number} ke " . $this->chainText($people['approvers']));
        $this->notifyCurrentApprover($memo);

        return $memo;
    }

    public function resubmit(Memo $memo, Employee $submitter, array $content, array $people): Memo
    {
        $people = $this->normalize($memo->type, $submitter, $people);

        $round = DB::transaction(function () use ($memo, $submitter, $content, $people) {
            $row = Memo::whereKey($memo->id)->lockForUpdate()->firstOrFail();
            if ($row->status !== 'revision' || $row->employee_id !== $submitter->id) {
                throw ValidationException::withMessages(['status' => 'Memo ini tidak sedang menunggu revisi Anda.']);
            }
            $round = $row->round + 1;
            MemoApproval::where('memo_id', $row->id)->whereIn('status', ['waiting', 'pending', 'approved'])
                ->update(['status' => 'voided', 'updated_at' => now()]);
            $row->update($content + ['round' => $round, 'status' => 'pending', 'submitted_at' => now(), 'completed_at' => null]);
            $this->createApprovals($row, $people['approvers'], $round);
            $this->syncRecipients($row, $people);

            return $round;
        });

        $memo->refresh();
        $this->snapshotSubmitterSignature($memo, $submitter);
        $this->record($memo, 'resubmitted', "{$submitter->employee_name} mengajukan ulang {$memo->type_label} {$memo->document_number} (pengajuan ke-{$round}), persetujuan mulai lagi dari " . $this->chainText($people['approvers']));
        $this->notifyCurrentApprover($memo);

        return $memo;
    }

    public function approve(Memo $memo, Employee $approver, ?string $signatureDataUrl, ?string $note): void
    {
        $this->assertTurn($memo, $approver);

        if (!$approver->signature) {
            if (!$signatureDataUrl) {
                throw ValidationException::withMessages(['signature' => 'Gambar tanda tangan Anda dulu.']);
            }
            $path = $this->uploads->putSignatureDataUrl($signatureDataUrl, 'employees-signatures-photos', $approver->employee_name . '-signature', 'signature');
            $approver->forceFill(['signature' => $path])->save();
        }

        [$finished, $step, $next, $total] = DB::transaction(function () use ($memo, $approver, $note) {
            $row = Memo::whereKey($memo->id)->lockForUpdate()->firstOrFail();
            $step = $this->currentStep($row);
            if (!in_array($row->status, Memo::IN_APPROVAL, true) || !$step || $step->employee_id !== $approver->id) {
                throw ValidationException::withMessages(['status' => 'Memo ini tidak sedang menunggu persetujuan Anda.']);
            }

            $step->update([
                'status'         => 'approved',
                'signature_path' => $this->copySignature($approver->signature, $this->folder($row) . "/tanda-tangan/approver-putaran-{$step->round}-ke-{$step->sequence}.png"),
                'note'           => $note ?: null,
                'acted_at'       => now(),
            ]);

            $next = MemoApproval::where('memo_id', $row->id)->where('round', $step->round)->where('status', 'waiting')->orderBy('sequence')->first();
            $total = MemoApproval::where('memo_id', $row->id)->where('round', $step->round)->count();
            if ($next) {
                $next->update(['status' => 'pending']);
                $row->update(['status' => 'in_review']);
                return [false, $step, $next, $total];
            }

            $row->update(['status' => 'approved', 'completed_at' => now()]);
            return [true, $step, null, $total];
        });

        $memo->refresh();
        $this->record($memo, 'step_approved', "{$approver->employee_name} menyetujui {$memo->type_label} {$memo->document_number} sebagai approver ke-{$step->sequence} dari {$total}"
            . ($next ? ', diteruskan ke ' . ($next->employee?->employee_name ?? 'approver berikutnya') : '') . ($note ? ". Catatan: {$note}" : ''));

        if ($finished) {
            $this->record($memo, 'approved', "{$memo->type_label} {$memo->document_number} disetujui semua approver ({$total} orang) dan dikirim ke penerima");
            $this->notifyApproved($memo);
        } else {
            $this->notifyCurrentApprover($memo);
        }
    }

    public function returnForRevision(Memo $memo, Employee $approver, string $note): void
    {
        [$step, $total] = DB::transaction(function () use ($memo, $approver, $note) {
            $row = Memo::whereKey($memo->id)->lockForUpdate()->firstOrFail();
            $step = $this->currentStep($row);
            if (!in_array($row->status, Memo::IN_APPROVAL, true) || !$step || $step->employee_id !== $approver->id) {
                throw ValidationException::withMessages(['status' => 'Memo ini tidak sedang menunggu persetujuan Anda.']);
            }
            $total = MemoApproval::where('memo_id', $row->id)->where('round', $step->round)->count();
            $step->update(['status' => 'returned', 'note' => $note, 'acted_at' => now()]);
            MemoApproval::where('memo_id', $row->id)->where('round', $step->round)->where('status', 'waiting')
                ->update(['status' => 'voided', 'updated_at' => now()]);
            $row->update(['status' => 'revision']);

            return [$step, $total];
        });

        $memo->refresh();
        $this->record($memo, 'returned', "{$approver->employee_name} mengembalikan {$memo->type_label} {$memo->document_number} untuk revisi di langkah ke-{$step->sequence} dari {$total}. Alasan: {$note}");
        $this->mail($memo->employee, 'returned', $memo, $note);
    }

    public function cancel(Memo $memo, Employee $submitter): void
    {
        DB::transaction(function () use ($memo, $submitter) {
            $row = Memo::whereKey($memo->id)->lockForUpdate()->firstOrFail();
            if (!in_array($row->status, [...Memo::IN_APPROVAL, 'revision'], true) || $row->employee_id !== $submitter->id) {
                throw ValidationException::withMessages(['status' => 'Memo ini tidak bisa dibatalkan.']);
            }
            MemoApproval::where('memo_id', $row->id)->whereIn('status', ['waiting', 'pending'])->update(['status' => 'voided', 'updated_at' => now()]);
            $row->update(['status' => 'cancelled']);
        });

        $memo->refresh();
        $this->record($memo, 'cancelled', "{$submitter->employee_name} membatalkan {$memo->type_label} {$memo->document_number}");
    }

    // ── PDF ────────────────────────────────────────────────────────────

    /** PDF memo yang sudah disetujui (dipakai unduhan dan lampiran email external memo). */
    public function pdf(Memo $memo): \Barryvdh\DomPDF\PDF
    {
        $memo->loadMissing(['approvals.employee', 'recipients.employee', 'externalRecipients', 'employee', 'company']);

        $image = function (?string $path): ?string {
            try {
                if (!$path || !Storage::disk('s3')->exists($path)) return null;
                $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'][strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'image/png';
                return "data:{$mime};base64," . base64_encode(Storage::disk('s3')->get($path));
            } catch (\Throwable $e) {
                report($e);
                return null;
            }
        };

        $steps = $memo->approvals->where('round', $memo->round)->where('status', 'approved')->sortBy('sequence')->values()
            ->map(function ($s) use ($image) {
                $s->signatureData = $image($s->signature_path);
                return $s;
            });

        $ids = array_merge([$memo->employee_id], $steps->pluck('employee_id')->all(), $memo->recipients->pluck('employee_id')->all());
        $logo = $memo->company?->foto && is_file(public_path('storage/' . $memo->company->foto)) ? public_path('storage/' . $memo->company->foto) : null;

        return Pdf::loadView('documents.memo', [
            'memo'      => $memo,
            'company'   => $memo->company,
            'logo'      => $logo,
            'steps'     => $steps,
            'to'        => $memo->recipients->where('role', 'to')->values(),
            'cc'        => $memo->recipients->where('role', 'cc')->values(),
            'titles'    => self::titles($ids),
            'submitterSignature' => $image($memo->submitter_signature_path) ?? $image($memo->employee?->signature),
        ])->setPaper('a4');
    }

    public static function pdfFilename(Memo $memo): string
    {
        return str_replace('/', '-', $memo->document_number) . '.pdf';
    }

    /** Jabatan saat ini per karyawan: [employee_id => nama jabatan]. */
    public static function titles(array $employeeIds): array
    {
        return DB::table('employees_tables as e')
            ->leftJoin('position_tables as p', 'p.id', '=', 'e.position_id')
            ->whereIn('e.id', $employeeIds ?: ['-'])->pluck('p.name', 'e.id')->all();
    }

    // ── internal ───────────────────────────────────────────────────────

    /**
     * Approver urut sesuai pilihan pengaju; kepada & tembusan tanpa duplikat; batas jumlah; external memo
     * wajib punya minimal satu email luar, internal memo minimal satu karyawan tujuan.
     */
    private function normalize(string $type, Employee $submitter, array $people): array
    {
        $approvers = array_values(array_unique(array_filter($people['approvers'] ?? [], 'is_string')));
        $to = $type === 'internal' ? array_values(array_unique(array_filter($people['to'] ?? [], 'is_string'))) : [];
        $cc = array_values(array_diff(array_unique(array_filter($people['cc'] ?? [], 'is_string')), $to));
        $external = $type === 'external'
            ? array_values(array_unique(array_map(fn($e) => strtolower(trim($e)), array_filter($people['external'] ?? [], 'is_string'))))
            : [];

        $errors = [];
        if (!$approvers || count($approvers) > self::MAX_APPROVERS) $errors['approvers'] = 'Approver harus 1 sampai ' . self::MAX_APPROVERS . ' orang.';
        if (in_array($submitter->id, $approvers, true)) $errors['approvers'] = 'Anda tidak bisa menjadi approver memo Anda sendiri.';
        if ($type === 'internal' && !$to) $errors['to'] = 'Pilih minimal satu karyawan tujuan (Kepada).';
        if (count($to) > self::MAX_TO) $errors['to'] = 'Maksimal ' . self::MAX_TO . ' karyawan tujuan.';
        if (count($cc) > self::MAX_CC) $errors['cc'] = 'Maksimal ' . self::MAX_CC . ' tembusan.';
        if ($type === 'external' && !$external) $errors['external'] = 'Isi minimal satu alamat email tujuan.';
        if (count($external) > self::MAX_EXTERNAL) $errors['external'] = 'Maksimal ' . self::MAX_EXTERNAL . ' alamat email.';
        foreach ($external as $email) {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['external'] = "Alamat email tidak valid: {$email}";
        }
        if ($errors) throw ValidationException::withMessages($errors);

        return ['approvers' => $approvers, 'to' => $to, 'cc' => $cc, 'external' => $external];
    }

    private function createApprovals(Memo $memo, array $approverIds, int $round): void
    {
        foreach (array_values($approverIds) as $i => $employeeId) {
            MemoApproval::create([
                'memo_id'     => $memo->id,
                'employee_id' => $employeeId,
                'sequence'    => $i + 1,
                'round'       => $round,
                'status'      => $i === 0 ? 'pending' : 'waiting',
            ]);
        }
    }

    private function syncRecipients(Memo $memo, array $people): void
    {
        $wanted = collect($people['to'])->mapWithKeys(fn($id) => [$id => 'to'])
            ->union(collect($people['cc'])->mapWithKeys(fn($id) => [$id => 'cc']));
        $memo->recipients()->whereNotIn('employee_id', $wanted->keys()->all() ?: ['-'])->delete();
        foreach ($wanted as $employeeId => $role) {
            MemoRecipient::updateOrCreate(['memo_id' => $memo->id, 'employee_id' => $employeeId], ['role' => $role]);
        }

        $memo->externalRecipients()->whereNotIn('email', $people['external'] ?: ['-'])->delete();
        foreach ($people['external'] as $email) {
            MemoExternalRecipient::firstOrCreate(['memo_id' => $memo->id, 'email' => $email]);
        }
    }

    private function assertTurn(Memo $memo, Employee $approver): void
    {
        $step = $this->currentStep($memo);
        if (!in_array($memo->status, Memo::IN_APPROVAL, true) || !$step || $step->employee_id !== $approver->id) {
            throw ValidationException::withMessages(['status' => 'Memo ini tidak sedang menunggu persetujuan Anda.']);
        }
    }

    /** Folder S3: documents/memo/{nomor dengan "/" diganti "-"}. */
    public function folder(Memo $memo): string
    {
        $number = trim(preg_replace('/[^A-Za-z0-9-]+/', '-', (string) $memo->document_number), '-') ?: $memo->id;
        return 'documents/memo/' . $number;
    }

    private function snapshotSubmitterSignature(Memo $memo, Employee $submitter): void
    {
        $path = $this->copySignature($submitter->signature, $this->folder($memo) . "/tanda-tangan/pengaju-putaran-{$memo->round}.png");
        if ($path) {
            $memo->update(['submitter_signature_path' => $path]);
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

    private function chainText(array $employeeIds): string
    {
        $names = Employee::whereIn('id', $employeeIds)->pluck('employee_name', 'id');
        return collect($employeeIds)->map(fn($id, $i) => ($i + 1) . '. ' . ($names[$id] ?? '-'))->implode(', ');
    }

    private function record(Memo $memo, string $event, string $description): void
    {
        try {
            activity('memo')->performedOn($memo)->causedBy(auth()->user())->event($event)
                ->withProperties(['document_number' => $memo->document_number, 'type' => $memo->type, 'status' => $memo->status, 'round' => $memo->round])
                ->log($description);
        } catch (\Throwable $e) {
            Log::warning('Activity log memo gagal', ['memo_id' => $memo->id, 'event' => $event, 'error' => $e->getMessage()]);
        }
    }

    private function notifyCurrentApprover(Memo $memo): void
    {
        $step = $this->currentStep($memo);
        if (!$step) return;
        $step->loadMissing('employee');
        $this->mail($step->employee, 'approval_needed', $memo);
        $step->update(['notified_at' => now()]);
    }

    /** Disetujui semua: beri tahu pengaju, kirim ke penerima karyawan, dan (external) ke email luar dengan PDF. */
    private function notifyApproved(Memo $memo): void
    {
        $this->mail($memo->employee, 'approved', $memo);
        foreach ($memo->recipients()->with('employee')->get() as $r) {
            $this->mail($r->employee, $r->role === 'to' ? 'received' : 'cc', $memo);
            $r->update(['notified_at' => now()]);
        }

        if ($memo->type === 'external') {
            foreach ($memo->externalRecipients as $ext) {
                try {
                    Mail::to($ext->email)->queue(new MemoExternalMail($memo->id));
                    $ext->update(['queued_at' => now()]);
                } catch (\Throwable $e) {
                    report($e); // email gagal tidak boleh menggagalkan persetujuan
                }
            }
        }
    }

    private function mail(?Employee $to, string $event, Memo $memo, ?string $note = null): void
    {
        $email = trim((string) $to?->company_email);
        if (!$to || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Log::info('Memo: email dilewati, company_email kosong', ['employee_id' => $to?->id, 'event' => $event, 'memo_id' => $memo->id]);
            return;
        }
        try {
            Mail::to($email)->queue(new MemoMail($memo->id, $to->employee_name, $event, $note));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
