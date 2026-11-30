<?php

namespace App\Services;

use App\Mail\SkLetterApprovalMail;
use App\Models\Contract;
use App\Models\Employee;
use App\Models\EmployeeDepartment;
use App\Models\EmployeePosition;
use App\Models\EmployeeSalary;
use App\Models\EmployeeStore;
use App\Models\SkKeputusan;
use App\Models\SkLetter;
use App\Models\SkLetterApproval;
use App\Models\SkLetterEmployee;
use App\Models\SkMengingat;
use App\Models\SkMenimbang;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Surat Keputusan (SK).
 *
 * Alur (persetujuan berurutan seperti Berita Acara):
 *   Draft (pemegang ManageSkLetters + SubmitSkLetters menyusun & mengubah)
 *     → diajukan (SubmitSkLetters): pengaju tercatat sebagai approver_1 (tanda tangan HR), putaran baru,
 *       approver pertama mendapat giliran (status Pending)
 *     → approver ke-1 → ke-2 → … (urutan dipilih di form, 1–10 orang) → Approved (sah)
 *   Approver yang mendapat giliran bisa mengembalikan (alasan wajib) → Revision; setelah diperbaiki,
 *   diajukan ulang sebagai putaran baru dan persetujuan dimulai lagi dari approver pertama.
 *   Pemegang SubmitSkLetters bisa membatalkan selama belum sah.
 *   Approver yang mendapat giliran dikirimi email (company_email) lewat queue, tanpa nominal gaji.
 *
 * Setelah sah, perubahan per karyawan diterapkan sesuai flag jenis SK:
 * - affects_salary   : baris Employee Salary baru berlaku mulai tanggal efektif SK
 *                      (tunjangan lain & BPJS disalin dari gaji yang berlaku sebelum tanggal itu;
 *                      DW hanya daily rate, selain DW gaji pokok + tunjangan jabatan, seperti Employee Salary).
 * - affects_position : jabatan, departemen, lokasi, grading, group baru (pivot utama + kolom karyawan).
 * - affects_status   : jenis karyawan baru; SK kategori Termination menjadikan karyawan Resign.
 * Penempatan & status diterapkan pada tanggal efektif: langsung kalau sudah tiba, selain itu oleh
 * command sk:apply-effective (harian). Gaji langsung dicatat karena Employee Salary punya tanggal berlaku.
 */
class SkLetterService
{
    private const PLACEMENT = [
        // kolom SK => [model pivot, FK pivot, kolom di employees_tables]
        'new_position_id'   => [EmployeePosition::class, 'position_id', 'position_id'],
        'new_department_id' => [EmployeeDepartment::class, 'department_id', 'department_id'],
        'new_store_id'      => [EmployeeStore::class, 'store_id', 'store_id'],
    ];

    private ?string $mailNotice = null;

    /** Keterangan email dari aksi terakhir (diantrekan ke siapa, atau kenapa tidak terkirim). */
    public function lastMailNotice(): ?string { return $this->mailNotice; }

    private function header(array $data): array
    {
        return [
            'title'           => $data['title'] ?? null,
            'approver_ids'    => array_values(array_unique($data['approvers'] ?? [])),
            'effective_date'  => $data['effective_date'],
            'inactive_date'   => $data['inactive_date'] ?? null,
            'location'        => $data['location'] ?? '',
            'menetapkan_text' => $data['menetapkan_text'] ?? null,
            'notes'           => $data['notes'] ?? null,
        ];
    }

    public function store(array $data): SkLetter
    {
        return DB::transaction(function () use ($data) {
            $sk = SkLetter::create($this->header($data) + [
                'sk_type_id' => $data['sk_type_id'],
                'company_id' => $data['company_id'],
                'status'     => 'Draft',
            ]);

            $this->syncEmployees($sk, $data['employees']);
            $this->syncClauses($sk, $data);

            return $sk;
        });
    }

    /**
     * Ubah SK Draft / dikembalikan. Draft: jenis & perusahaan boleh diganti (nomor dibuat ulang karena memuat
     * singkatan jenis dan perusahaan). Dikembalikan: jenis, perusahaan, dan nomor tetap.
     */
    public function update(SkLetter $skLetter, array $data): SkLetter
    {
        DB::transaction(function () use ($skLetter, $data) {
            $sk = SkLetter::whereKey($skLetter->id)->lockForUpdate()->firstOrFail();
            if (!$sk->isEditable()) {
                throw ValidationException::withMessages(['status' => 'SK yang sedang diajukan atau sudah sah tidak dapat diubah.']);
            }

            $values = $this->header($data);
            if ($sk->status === 'Draft') {
                $renumber = $data['sk_type_id'] !== $sk->sk_type_id || $data['company_id'] !== $sk->company_id;
                $values += ['sk_type_id' => $data['sk_type_id'], 'company_id' => $data['company_id']];
                if ($renumber) {
                    $values['sk_number'] = SkLetter::nextNumber($data['company_id'], $data['sk_type_id'], $sk->id);
                }
            }
            $sk->update($values);

            $this->syncEmployees($sk, $data['employees']);
            $this->syncClauses($sk, $data);
        });

        return $skLetter->fresh();
    }

    /** Karyawan: hapus yang dikeluarkan, perbarui yang tetap (snapshot lama dipertahankan), tambah yang baru. */
    private function syncEmployees(SkLetter $sk, array $employees): void
    {
        $keepIds = collect($employees)->pluck('employee_id')->all();
        SkLetterEmployee::where('sk_letter_id', $sk->id)->whereNotIn('employee_id', $keepIds)->delete();

        foreach ($employees as $emp) {
            $values = [];
            foreach (['new_position_id', 'new_department_id', 'new_store_id', 'new_grading_id', 'new_group_id', 'new_status_employee',
                      'basic_salary', 'positional_allowance', 'daily_rate', 'notes'] as $field) {
                $v = $emp[$field] ?? null;
                $values[$field] = $v === '' ? null : $v;
            }

            // Gaji mengikuti aturan Employee Salary: DW hanya daily rate, selain DW gaji pokok + tunjangan jabatan
            // (jenis karyawan baru dari SK ini, kalau diisi, menentukan)
            $status = strtoupper((string) ($values['new_status_employee'] ?: Employee::whereKey($emp['employee_id'])->value('status_employee')));
            if ($status === 'DW') {
                $values['basic_salary'] = null;
                $values['positional_allowance'] = null;
            } else {
                $values['daily_rate'] = null;
            }

            $row = SkLetterEmployee::where('sk_letter_id', $sk->id)->where('employee_id', $emp['employee_id'])->first();
            if ($row) {
                $row->update($values);
                continue;
            }

            // Snapshot kondisi sekarang (tercetak sebagai "dari" dan dipakai riwayat)
            $employee = Employee::findOrFail($emp['employee_id']);
            SkLetterEmployee::create($values + [
                'sk_letter_id'             => $sk->id,
                'employee_id'              => $employee->id,
                'previous_structure_id'    => $employee->structure_id,
                'position_id'              => $employee->primaryPosition()->value('position_tables.id') ?? $employee->position_id,
                'department_id'            => $employee->primaryDepartment()->value('departments_tables.id') ?? $employee->department_id,
                'previous_store_id'        => $employee->primaryStore()->value('stores_tables.id') ?? $employee->store_id,
                'grading_id'               => $employee->grading_id,
                'group_id'                 => $employee->group_id,
                'previous_status_employee' => $employee->status_employee,
            ]);
        }
    }

    /** Menimbang / mengingat / keputusan ditulis ulang sesuai urutan di form (baris kosong dilewati). */
    private function syncClauses(SkLetter $sk, array $data): void
    {
        foreach ([
            'menimbang' => [SkMenimbang::class, 'content_menimbang'],
            'mengingat' => [SkMengingat::class, 'content_mengingat'],
            'keputusan' => [SkKeputusan::class, 'content_keputusan'],
        ] as $key => [$model, $column]) {
            $model::where('sk_letter_id', $sk->id)->delete();
            $order = 0;
            foreach ((array) ($data[$key] ?? []) as $text) {
                if (trim((string) $text) === '') continue;
                $model::create(['sk_letter_id' => $sk->id, $column => $text, 'order_no' => ++$order]);
            }
        }
    }

    // ─────────────────────────────────────────
    // Persetujuan berurutan
    // ─────────────────────────────────────────

    /** Ajukan (pertama kali atau ulang setelah dikembalikan): putaran baru, approver pertama mendapat giliran. */
    public function submit(SkLetter $skLetter, Employee $hr): SkLetter
    {
        $sk = activity()->withoutLogs(fn() => DB::transaction(function () use ($skLetter, $hr) {
            $sk = SkLetter::whereKey($skLetter->id)->lockForUpdate()->firstOrFail();
            if (!$sk->isEditable()) {
                throw ValidationException::withMessages(['status' => 'SK ini sudah diajukan.']);
            }
            $chain = array_values(array_unique($sk->approver_ids ?? []));
            if (!$chain) {
                throw ValidationException::withMessages(['approvers' => 'Pilih minimal satu approver lewat Ubah dulu.']);
            }
            if (in_array($hr->id, $chain, true)) {
                throw ValidationException::withMessages(['approvers' => 'Anda yang mengajukan tidak boleh menjadi approver. Ubah daftar approver dulu.']);
            }
            $inactive = Employee::whereIn('id', $chain)->where(fn($q) => $q->where('status', '!=', 'Active')->orWhereNotNull('deleted_at'))->pluck('employee_name');
            if ($inactive->isNotEmpty()) {
                throw ValidationException::withMessages(['approvers' => 'Approver sudah tidak aktif: ' . $inactive->implode(', ') . '. Ubah daftar approver dulu.']);
            }
            if (!SkLetterEmployee::where('sk_letter_id', $sk->id)->exists()) {
                throw ValidationException::withMessages(['employees' => 'SK belum berisi karyawan.']);
            }

            $round = $sk->round + 1;
            // Sisa langkah putaran lama (kalau ada) tidak berlaku lagi
            SkLetterApproval::where('sk_letter_id', $sk->id)->whereIn('status', ['waiting', 'pending'])->update(['status' => 'voided', 'updated_at' => now()]);
            foreach ($chain as $i => $employeeId) {
                SkLetterApproval::create([
                    'sk_letter_id' => $sk->id, 'employee_id' => $employeeId,
                    'sequence' => $i + 1, 'round' => $round, 'status' => $i === 0 ? 'pending' : 'waiting',
                ]);
            }
            $sk->update([
                'status'               => 'Pending',
                'round'                => $round,
                'approver_1'           => $hr->id,
                'approver_1_at'        => now(),
                'approver_1_signature' => $this->snapshotSignature($sk, $hr, "pengaju-putaran-{$round}"),
                'returned_note'        => null,
                'returned_by'          => null,
                'returned_at'          => null,
                'completed_at'         => null,
            ]);

            return $sk;
        }));

        $sk = $sk->fresh();
        $this->record($sk, 'submitted', $hr, ($sk->round > 1 ? "diajukan ulang (pengajuan ke-{$sk->round})" : 'diajukan')
            . " oleh {$hr->employee_name}, persetujuan berurutan: " . $this->chainText($sk->approver_ids));
        $this->notifyCurrentApprover($sk);

        return $sk;
    }

    /** Approver yang sedang mendapat giliran menyetujui; approver terakhir membuat SK sah. */
    public function approve(SkLetter $skLetter, Employee $approver, ?string $note = null): SkLetter
    {
        [$sk, $step, $next, $total] = activity()->withoutLogs(fn() => DB::transaction(function () use ($skLetter, $approver, $note) {
            $sk = SkLetter::whereKey($skLetter->id)->lockForUpdate()->firstOrFail();
            $step = $sk->currentStep();
            if (!$step || $step->employee_id !== $approver->id) {
                throw ValidationException::withMessages(['status' => 'SK ini tidak sedang menunggu persetujuan Anda.']);
            }
            $step->update([
                'status' => 'approved', 'note' => $note ?: null, 'acted_at' => now(),
                'signature_path' => $this->snapshotSignature($sk, $approver, "approver-putaran-{$step->round}-ke-{$step->sequence}"),
            ]);
            $next = SkLetterApproval::where('sk_letter_id', $sk->id)->where('round', $step->round)
                ->where('status', 'waiting')->orderBy('sequence')->first();
            $total = SkLetterApproval::where('sk_letter_id', $sk->id)->where('round', $step->round)->count();

            if ($next) {
                $next->update(['status' => 'pending']);
            } else {
                $sk->update(['status' => SkLetter::FINAL_STATUS, 'completed_at' => now()]);
            }

            return [$sk, $step, $next, $total];
        }));

        $sk = $sk->fresh();
        $this->record($sk, 'step_approved', $approver, "disetujui oleh {$approver->employee_name} sebagai approver ke-{$step->sequence} dari {$total}"
            . ($next ? ', diteruskan ke ' . ($next->employee?->employee_name ?? 'approver berikutnya') : '')
            . ($note ? ". Catatan: {$note}" : ''));

        if ($next) {
            $this->notifyCurrentApprover($sk);
        } else {
            $this->record($sk, 'approved', $approver, "sah setelah disetujui semua approver ({$total} orang)");
            try {
                $this->applyApproved($sk);
            } catch (\Throwable $e) {
                // SK tetap sah; penerapan dicoba lagi oleh sk:apply-effective (penempatan) atau diperiksa manual (gaji)
                report($e);
                $this->record($sk, 'apply_failed', $approver, 'gagal diterapkan ke data karyawan: ' . $e->getMessage());
            }
        }

        return $sk;
    }

    /** Dikembalikan untuk diperbaiki; setelah diajukan ulang persetujuan dimulai lagi dari approver pertama. */
    public function returnToDraft(SkLetter $skLetter, Employee $approver, string $note): SkLetter
    {
        [$sk, $step, $total] = activity()->withoutLogs(fn() => DB::transaction(function () use ($skLetter, $approver, $note) {
            $sk = SkLetter::whereKey($skLetter->id)->lockForUpdate()->firstOrFail();
            $step = $sk->currentStep();
            if (!$step || $step->employee_id !== $approver->id) {
                throw ValidationException::withMessages(['status' => 'SK ini tidak sedang menunggu persetujuan Anda.']);
            }
            $total = SkLetterApproval::where('sk_letter_id', $sk->id)->where('round', $step->round)->count();
            $step->update(['status' => 'returned', 'note' => $note, 'acted_at' => now()]);
            SkLetterApproval::where('sk_letter_id', $sk->id)->where('round', $step->round)->where('status', 'waiting')
                ->update(['status' => 'voided', 'updated_at' => now()]);
            $sk->update(['status' => 'Revision', 'returned_note' => $note, 'returned_by' => $approver->id, 'returned_at' => now()]);

            return [$sk, $step, $total];
        }));

        $sk = $sk->fresh();
        $this->record($sk, 'returned', $approver, "dikembalikan oleh {$approver->employee_name} untuk diperbaiki di langkah ke-{$step->sequence} dari {$total}. Alasan: {$note}");

        return $sk;
    }

    public function cancel(SkLetter $skLetter, ?Employee $by = null): SkLetter
    {
        $from = activity()->withoutLogs(fn() => DB::transaction(function () use ($skLetter) {
            $sk = SkLetter::whereKey($skLetter->id)->lockForUpdate()->firstOrFail();
            if (in_array($sk->status, [SkLetter::FINAL_STATUS, 'Cancelled'], true)) {
                throw ValidationException::withMessages(['status' => 'SK yang sudah sah atau dibatalkan tidak bisa dibatalkan.']);
            }
            $from = SkLetter::STATUS_LABELS[$sk->status] ?? $sk->status;
            SkLetterApproval::where('sk_letter_id', $sk->id)->whereIn('status', ['waiting', 'pending'])->update(['status' => 'voided', 'updated_at' => now()]);
            $sk->update(['status' => 'Cancelled']);
            return $from;
        }));

        $sk = $skLetter->fresh();
        $this->record($sk, 'cancelled', $by, 'dibatalkan' . ($by ? " oleh {$by->employee_name}" : '') . " (sebelumnya: {$from})");

        return $sk;
    }

    /**
     * Email ke approver yang sedang mendapat giliran, lewat queue (dipanggil setelah transaksi selesai).
     * Tanpa company_email yang valid: dilewati dan dicatat; gagal antre tidak menggagalkan alur persetujuan.
     */
    private function notifyCurrentApprover(SkLetter $sk): void
    {
        $this->mailNotice = null;
        $step = $sk->currentStep();
        if (!$step) return;
        $to = $step->employee;
        $email = trim((string) $to?->company_email);
        if (!$to || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Log::info('SK: email approver dilewati, company_email kosong / tidak valid', ['sk_letter_id' => $sk->id, 'employee_id' => $step->employee_id]);
            $this->mailNotice = ($to?->employee_name ?? 'Approver berikutnya') . ' tidak punya email kantor yang valid, jadi tidak dikirimi email. Beri tahu secara langsung.';
            return;
        }
        try {
            $total = SkLetterApproval::where('sk_letter_id', $sk->id)->where('round', $step->round)->count();
            Mail::to($email)->queue(new SkLetterApprovalMail($sk->id, $to->employee_name, $step->sequence, $total));
            $this->mailNotice = "Email permintaan persetujuan dikirim ke {$to->employee_name} ({$email}).";
        } catch (\Throwable $e) {
            report($e);
            $this->mailNotice = "Email ke {$to->employee_name} gagal diantrekan. Beri tahu secara langsung.";
        }
    }

    private function record(SkLetter $sk, string $event, ?Employee $actor, string $what): void
    {
        activity('SkLetter')->performedOn($sk)->causedBy(auth()->user())->event($event)
            ->withProperties(['round' => $sk->round, 'status' => $sk->status, 'actor' => $actor?->employee_name])
            ->log("SK {$sk->sk_number} {$what}");
    }

    private function chainText(?array $ids): string
    {
        $ids = array_values($ids ?? []);
        $names = Employee::whereIn('id', $ids)->pluck('employee_name', 'id');
        return collect($ids)->map(fn($id, $i) => ($i + 1) . '. ' . ($names[$id] ?? '-'))->implode(', ');
    }

    /** Salinan tanda tangan profil saat mengajukan / menyetujui, supaya PDF tidak berubah kalau tanda tangan diganti. */
    private function snapshotSignature(SkLetter $sk, Employee $employee, string $name): ?string
    {
        $source = $employee->signature;
        if (!$source) return null;
        $disk = Storage::disk('s3');
        try {
            if ($disk->exists($source)) {
                $target = "sk-letters/signatures/{$sk->id}/{$name}.png";
                $disk->copy($source, $target);
                return $target;
            }
        } catch (\Throwable $e) {
            report($e);
        }
        return $source;
    }

    // ─────────────────────────────────────────
    // Penerapan ke data karyawan
    // ─────────────────────────────────────────

    /** Dipanggil saat SK disetujui penuh. */
    public function applyApproved(SkLetter $sk): void
    {
        $sk->loadMissing('sktype');

        if ($sk->sktype?->affects_salary) {
            foreach (SkLetterEmployee::where('sk_letter_id', $sk->id)->whereNull('salary_id')->get() as $row) {
                $this->applySalary($sk, $row);
            }
        }

        if ($sk->effective_date && $sk->effective_date->copy()->startOfDay()->lte(today())) {
            $this->applyPlacement($sk);
        }
    }

    /** Penempatan & status untuk SK final yang tanggal efektifnya sudah tiba (dipanggil juga oleh scheduler). */
    public function applyPlacement(SkLetter $sk): int
    {
        $sk->loadMissing('sktype');
        $type = $sk->sktype;
        if (!$type || (!$type->affects_position && !$type->affects_status)) {
            SkLetterEmployee::where('sk_letter_id', $sk->id)->whereNull('applied_at')->update(['applied_at' => now()]);
            return 0;
        }

        $done = 0;
        foreach (SkLetterEmployee::where('sk_letter_id', $sk->id)->whereNull('applied_at')->get() as $row) {
            DB::transaction(function () use ($sk, $type, $row) {
                $employee = Employee::whereKey($row->employee_id)->lockForUpdate()->first();
                if (!$employee) return;

                $updates = [];
                if ($type->affects_position) {
                    foreach (self::PLACEMENT as $field => [$pivotClass, $fk, $column]) {
                        if (!$row->{$field}) continue;
                        $pivotClass::where('employee_id', $employee->id)->where('is_primary', true)
                            ->where($fk, '!=', $row->{$field})->update(['is_primary' => false]);
                        $pivot = $pivotClass::where('employee_id', $employee->id)->where($fk, $row->{$field})->first();
                        $pivot ? $pivot->update(['is_primary' => true])
                               : $pivotClass::create(['employee_id' => $employee->id, $fk => $row->{$field}, 'is_primary' => true]);
                        $updates[$column] = $row->{$field};
                    }
                    if ($row->new_grading_id) $updates['grading_id'] = $row->new_grading_id;
                    if ($row->new_group_id)   $updates['group_id'] = $row->new_group_id;
                }
                if ($type->affects_status) {
                    if ($type->categories === 'Termination') {
                        $updates['status'] = 'Resign';
                        $updates['end_date'] = $sk->effective_date;
                    } elseif ($row->new_status_employee) {
                        $updates['status_employee'] = $row->new_status_employee;
                    }
                }

                if ($updates) {
                    $employee->update($updates);
                }
                $row->update(['applied_at' => now()]);
            });
            $done++;
        }

        return $done;
    }

    /**
     * Gaji baru berlaku mulai tanggal efektif SK. Komponen lain (tunjangan makan/transport/rumah, BPJS) disalin dari
     * gaji yang berlaku sebelum tanggal itu. Mengikuti aturan Employee Salary: DW hanya daily rate,
     * selain DW gaji pokok + tunjangan jabatan (jenis karyawan baru dari SK ini ikut diperhitungkan).
     */
    private function applySalary(SkLetter $sk, SkLetterEmployee $row): void
    {
        if ($row->basic_salary === null && $row->positional_allowance === null && $row->daily_rate === null) {
            return;
        }

        $date = $sk->effective_date->toDateString();
        $previous = EmployeeSalary::where('employee_id', $row->employee_id)->whereDate('effective_date', '<', $date)
            ->orderByDesc('effective_date')->first();
        $status = strtoupper((string) ($row->new_status_employee ?: Employee::whereKey($row->employee_id)->value('status_employee')));
        $isDW = $status === 'DW';

        $salary = EmployeeSalary::updateOrCreate(
            ['employee_id' => $row->employee_id, 'effective_date' => $date],
            [
                'basic_salary'         => $isDW ? 0 : ($row->basic_salary ?? $previous?->basic_salary ?? 0),
                'position_allowance'   => $isDW ? 0 : ($row->positional_allowance ?? $previous?->position_allowance ?? 0),
                'daily_rate'           => $isDW ? ($row->daily_rate ?? $previous?->daily_rate ?? 0) : 0,
                'meal_allowance'       => $previous?->meal_allowance ?? 0,
                'transport_allowance'  => $previous?->transport_allowance ?? 0,
                'house_allowance'      => $previous?->house_allowance ?? 0,
                'bpjs_ketenagakerjaan' => $previous?->bpjs_ketenagakerjaan ?? 0,
                'bpjs_kesehatan'       => $previous?->bpjs_kesehatan ?? 0,
                'created_by'           => auth()->user()?->employee_id,
            ]
        );
        $row->update(['salary_id' => $salary->id]);
        // Nominal tidak ditulis ke log (sensitif)
        Log::info('SK: gaji baru dicatat', ['sk_letter_id' => $sk->id, 'employee_id' => $row->employee_id, 'effective_date' => $date]);
    }

    // ─────────────────────────────────────────
    // Generate Contract dari SK (belum ada tombolnya di UI)
    // ─────────────────────────────────────────

    public function generateContract(SkLetter $skLetter, array $data): Contract
    {
        if (!$skLetter->isFinal()) {
            throw new \Exception('Contract hanya dapat dibuat setelah SK disetujui penuh.');
        }

        $employee = Employee::findOrFail($data['employee_id']);
        $pivot = SkLetterEmployee::where('sk_letter_id', $skLetter->id)->where('employee_id', $employee->id)->firstOrFail();

        if (Contract::where('sk_letter_id', $skLetter->id)->where('employee_id', $employee->id)->exists()) {
            throw new \Exception('Contract untuk karyawan ini sudah pernah dibuat dari SK yang sama.');
        }

        return DB::transaction(fn() => Contract::create([
            'employee_id'          => $employee->id,
            'sk_letter_id'         => $skLetter->id,
            'issuer_company_id'    => $skLetter->company_id,
            'structure_id'         => $pivot->new_structure_id,
            // Penempatan BARU dari SK (dulu keliru memakai snapshot lama)
            'position_id'          => $pivot->new_position_id ?? $pivot->position_id,
            'group_id'             => $pivot->new_group_id ?? $pivot->group_id,
            'grading_id'           => $pivot->new_grading_id ?? $pivot->grading_id,
            'company_id'           => $employee->company_id,
            'department_id'        => $pivot->new_department_id ?? $pivot->department_id,
            'basic_salary'         => $pivot->basic_salary,
            'positional_allowance' => $pivot->positional_allowance,
            'daily_rate'           => $pivot->daily_rate,
            'contract_type'        => $data['contract_type'],
            'start_date'           => $data['start_date'] ?? $skLetter->effective_date,
            'end_date'             => $data['end_date'] ?? null,
            'contract_status'      => 'Active',
            'notes'                => $data['notes'] ?? null,
        ]));
    }
}
