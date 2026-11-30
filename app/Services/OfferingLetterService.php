<?php

namespace App\Services;

use App\Mail\OfferingLetterApprovalMail;
use App\Mail\OfferingLetterCandidateMail;
use App\Models\Company;
use App\Mail\WelcomeEmployeeMail;
use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Models\OfferingLetter;
use App\Models\OfferingLetterApproval;
use App\Models\Position;
use App\Models\SkLetter;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Offering letter untuk kandidat (belum menjadi karyawan), dengan approval bertingkat seperti Berita Acara:
 *   Draft → diajukan (pembuat hanya menyusun & mengajukan, tidak tanda tangan) → approver ke-1 → ke-2 → … → Issued (terbit).
 *   Approver yang mendapat giliran bisa mengembalikan (alasan wajib) → Revision; setelah diperbaiki,
 *   diajukan ulang sebagai putaran baru, persetujuan mulai lagi dari approver pertama.
 *   Batal selama belum terbit.
 * Karena kandidat belum ada di data karyawan, terbitnya surat tidak mengubah data karyawan maupun gaji.
 * Setiap langkah tercatat di riwayat aktivitas (tanpa nominal gaji).
 * Approver yang mendapat giliran (saat diajukan, dan setelah approver sebelumnya menyetujui) dikirimi email
 * ke company_email lewat queue. Hasilnya untuk pesan di layar: lastMailNotice().
 */
class OfferingLetterService
{
    public const TYPES = ['DW', 'On Job Training'];
    public const MAX_APPROVERS = 10;
    /** Folder S3 untuk PDF bertanda tangan yang diunggah: offering-letter/{nomor surat}/. */
    public const SIGNED_DIR = 'offering-letter';

    private ?string $mailNotice = null;

    /** Keterangan email dari aksi terakhir (diantrekan ke siapa, atau kenapa tidak terkirim). */
    public function lastMailNotice(): ?string { return $this->mailNotice; }

    private function code(string $type): string
    {
        return $type === 'DW' ? 'DW' : 'OJT';
    }

    /** Nomor berikutnya untuk perusahaan & tahun ini (dipanggil di dalam transaksi). */
    private function nextNumber(string $companyId, string $type, ?string $exceptId = null): string
    {
        $year = now()->year;
        $nick = strtoupper(Company::find($companyId)?->nickname ?: 'PT');
        $last = OfferingLetter::where('company_id', $companyId)->whereYear('created_at', $year)
            ->when($exceptId, fn($q) => $q->where('id', '!=', $exceptId))->lockForUpdate()
            ->pluck('letter_number')->map(fn($n) => (int) explode('/', $n)[0])->max() ?? 0;

        return str_pad($last + 1, 3, '0', STR_PAD_LEFT) . '/OL-' . $this->code($type) . "-{$nick}/" . SkLetter::getRomanMonth(now()->month) . "/{$year}";
    }

    /**
     * Hanya nominal yang sesuai jenis disimpan: DW = daily rate; On Job Training = gaji pokok + tunjangan jabatan.
     * Komponen tambahan (lembur, transportasi, dst.) disimpan berurutan untuk kedua jenis.
     */
    private function salaryFor(string $type, array $data): array
    {
        $components = collect($data['wage_components'] ?? [])
            ->map(fn($c) => [
                'name'   => trim((string) ($c['name'] ?? '')),
                'amount' => isset($c['amount']) && $c['amount'] !== '' && $c['amount'] !== null ? (int) $c['amount'] : null,
                'unit'   => $c['unit'] ?? ($type === 'DW' ? 'hari' : 'bulan'),
            ])
            ->filter(fn($c) => $c['name'] !== '')->values()->all();

        return ($type === 'DW'
            ? ['daily_rate' => $data['daily_rate'], 'basic_salary' => null, 'position_allowance' => null]
            : ['basic_salary' => $data['basic_salary'], 'position_allowance' => $data['position_allowance'] ?? 0, 'daily_rate' => null])
            + ['wage_components' => $components ?: null];
    }

    private function contentFrom(array $data): array
    {
        return [
            'letter_type'       => $data['letter_type'],
            'candidate_name'    => $data['candidate_name'],
            'candidate_email'   => $data['candidate_email'] ?? null,
            'candidate_phone'   => $data['candidate_phone'] ?? null,
            'candidate_address' => $data['candidate_address'] ?? null,
            'candidate_date_of_birth' => $data['candidate_date_of_birth'] ?? null,
            'join_date'         => $data['join_date'],
            'point_of_hire'     => $data['point_of_hire'],
            'grading_id'        => $data['grading_id'] ?? null,
            'position_ids'      => array_values(array_unique($data['position_ids'] ?? [])),
            'department_ids'    => array_values(array_unique($data['department_ids'] ?? [])),
            'store_ids'         => array_values(array_unique($data['store_ids'] ?? [])),
            'approver_ids'      => array_values(array_unique($data['approvers'] ?? [])),
            'notes'             => $data['notes'] ?? null,
        ] + $this->salaryFor($data['letter_type'], $data);
    }

    public function store(array $data, Employee $creator): OfferingLetter
    {
        return DB::transaction(fn() => OfferingLetter::create([
            'letter_number' => $this->nextNumber($data['company_id'], $data['letter_type']),
            'company_id'    => $data['company_id'],
            'status'        => 'Draft',
            'created_by'    => $creator->id,
        ] + $this->contentFrom($data)));
    }

    public function update(OfferingLetter $letter, array $data): OfferingLetter
    {
        DB::transaction(function () use ($letter, $data) {
            $l = OfferingLetter::whereKey($letter->id)->lockForUpdate()->firstOrFail();
            if (!in_array($l->status, OfferingLetter::EDITABLE, true)) {
                throw ValidationException::withMessages(['status' => 'Offering letter yang sedang diajukan atau sudah terbit tidak bisa diubah.']);
            }
            if ($l->status === 'Draft') {
                // Masih Draft: semua field bisa diubah. Kalau perusahaan / jenis berubah, nomor surat dibuat ulang
                // (nomor memuat kode jenis dan perusahaan, dan urutannya per perusahaan).
                $companyId = $data['company_id'] ?? $l->company_id;
                $type = $data['letter_type'] ?? $l->letter_type;
                $renumber = $companyId !== $l->company_id || $type !== $l->letter_type;
                $l->update(array_merge(
                    ['company_id' => $companyId],
                    $renumber ? ['letter_number' => $this->nextNumber($companyId, $type, $l->id)] : [],
                    $this->contentFrom(['letter_type' => $type] + $data),
                ));
                return;
            }
            // Dikembalikan (sudah pernah diajukan): perusahaan, jenis, dan nomor surat tetap
            $l->update($this->contentFrom(['letter_type' => $l->letter_type] + $data));
        });

        return $letter->fresh();
    }

    /** Ajukan (pertama kali atau ulang setelah dikembalikan): putaran baru, approver pertama mendapat giliran. */
    public function submit(OfferingLetter $letter, Employee $by): OfferingLetter
    {
        $l = activity()->withoutLogs(fn() => DB::transaction(function () use ($letter, $by) {
            $l = OfferingLetter::whereKey($letter->id)->lockForUpdate()->firstOrFail();
            if (!in_array($l->status, OfferingLetter::EDITABLE, true)) {
                throw ValidationException::withMessages(['status' => 'Offering letter ini sudah diajukan.']);
            }
            // Dibutuhkan setelah terbit: email untuk mengirim PDF, tanggal lahir sebagai password PDF
            $missing = array_filter([
                !$l->candidate_date_of_birth ? 'tanggal lahir kandidat' : null,
                !filter_var(trim((string) $l->candidate_email), FILTER_VALIDATE_EMAIL) ? 'email kandidat' : null,
            ]);
            if ($missing) {
                throw ValidationException::withMessages(['candidate' => 'Lengkapi dulu ' . implode(' dan ', $missing) . ' lewat Ubah. Email dipakai untuk mengirim PDF setelah terbit, tanggal lahir sebagai password PDF.']);
            }
            $chain = array_values(array_unique($l->approver_ids ?? []));
            if (!$chain) {
                throw ValidationException::withMessages(['approvers' => 'Pilih minimal satu approver sebelum mengajukan.']);
            }
            if (in_array($by->id, $chain, true)) {
                throw ValidationException::withMessages(['approvers' => 'Anda yang mengajukan tidak boleh menjadi approver. Ubah daftar approver dulu.']);
            }
            $noPermission = Employee::whereIn('id', array_diff($chain, self::approverEmployeeIds()))->pluck('employee_name');
            if ($noPermission->isNotEmpty()) {
                throw ValidationException::withMessages(['approvers' => 'Tidak punya permission ApprovalOfferingLetter: ' . $noPermission->implode(', ') . '. Ubah daftar approver dulu atau minta admin memberi permission.']);
            }
            $inactive = Employee::whereIn('id', $chain)->where(fn($q) => $q->where('status', '!=', 'Active')->orWhereNotNull('deleted_at'))->pluck('employee_name');
            if ($inactive->isNotEmpty()) {
                throw ValidationException::withMessages(['approvers' => 'Approver sudah tidak aktif: ' . $inactive->implode(', ') . '. Ubah daftar approver dulu.']);
            }

            $round = $l->round + 1;
            foreach ($chain as $i => $employeeId) {
                OfferingLetterApproval::create([
                    'offering_letter_id' => $l->id, 'employee_id' => $employeeId,
                    'sequence' => $i + 1, 'round' => $round, 'status' => $i === 0 ? 'pending' : 'waiting',
                ]);
            }
            $l->update([
                'status' => 'Pending', 'round' => $round,
                'submitted_by' => $by->id, 'submitted_at' => now(),
            ]);

            return $l;
        }));

        $l = $l->fresh();
        $this->record($l, 'submitted', $by, ($l->round > 1 ? "diajukan ulang (pengajuan ke-{$l->round})" : 'diajukan')
            . " oleh {$by->employee_name}, persetujuan berurutan: " . $this->chainText($l->approver_ids));
        $this->notifyCurrentApprover($l);

        return $l;
    }

    public function approve(OfferingLetter $letter, Employee $approver, ?string $note = null): OfferingLetter
    {
        [$l, $step, $next, $total] = activity()->withoutLogs(fn() => DB::transaction(function () use ($letter, $approver, $note) {
            $l = OfferingLetter::whereKey($letter->id)->lockForUpdate()->firstOrFail();
            $step = $l->currentStep();
            if (!$step || $step->employee_id !== $approver->id) {
                throw ValidationException::withMessages(['status' => 'Offering letter ini tidak sedang menunggu persetujuan Anda.']);
            }
            $step->update([
                'status' => 'approved', 'note' => $note ?: null, 'acted_at' => now(),
                'signature_path' => $this->snapshotSignature($l, $approver, "approver-putaran-{$step->round}-ke-{$step->sequence}"),
            ]);
            $next = OfferingLetterApproval::where('offering_letter_id', $l->id)->where('round', $step->round)
                ->where('status', 'waiting')->orderBy('sequence')->first();
            $total = OfferingLetterApproval::where('offering_letter_id', $l->id)->where('round', $step->round)->count();

            if ($next) {
                $next->update(['status' => 'pending']);
            } else {
                $l->update(['status' => 'Issued', 'issued_at' => now()]);
            }

            return [$l, $step, $next, $total];
        }));

        $l = $l->fresh();
        $this->record($l, 'step_approved', $approver, "disetujui oleh {$approver->employee_name} sebagai approver ke-{$step->sequence} dari {$total}"
            . ($next ? ', diteruskan ke ' . ($next->employee?->employee_name ?? 'approver berikutnya') : '')
            . ($note ? ". Catatan: {$note}" : ''));
        if (!$next) {
            $this->record($l, 'issued', $approver, "terbit setelah disetujui semua approver ({$total} orang)");
        } else {
            $this->notifyCurrentApprover($l);
        }

        return $l;
    }

    public function returnForRevision(OfferingLetter $letter, Employee $approver, string $note): OfferingLetter
    {
        [$l, $step, $total] = activity()->withoutLogs(fn() => DB::transaction(function () use ($letter, $approver, $note) {
            $l = OfferingLetter::whereKey($letter->id)->lockForUpdate()->firstOrFail();
            $step = $l->currentStep();
            if (!$step || $step->employee_id !== $approver->id) {
                throw ValidationException::withMessages(['status' => 'Offering letter ini tidak sedang menunggu persetujuan Anda.']);
            }
            $total = OfferingLetterApproval::where('offering_letter_id', $l->id)->where('round', $step->round)->count();
            $step->update(['status' => 'returned', 'note' => $note, 'acted_at' => now()]);
            OfferingLetterApproval::where('offering_letter_id', $l->id)->where('round', $step->round)->where('status', 'waiting')
                ->update(['status' => 'voided', 'updated_at' => now()]);
            $l->update(['status' => 'Revision']);

            return [$l, $step, $total];
        }));

        $this->record($l->fresh(), 'returned', $approver, "dikembalikan oleh {$approver->employee_name} untuk diperbaiki di langkah ke-{$step->sequence} dari {$total}. Alasan: {$note}");

        return $l->fresh();
    }

    public function cancel(OfferingLetter $letter, Employee $by): OfferingLetter
    {
        $from = activity()->withoutLogs(fn() => DB::transaction(function () use ($letter) {
            $l = OfferingLetter::whereKey($letter->id)->lockForUpdate()->firstOrFail();
            if (!in_array($l->status, ['Draft', 'Pending', 'Revision'], true)) {
                throw ValidationException::withMessages(['status' => 'Offering letter yang sudah terbit atau dibatalkan tidak bisa dibatalkan.']);
            }
            $from = OfferingLetter::STATUS_LABELS[$l->status];
            OfferingLetterApproval::where('offering_letter_id', $l->id)->whereIn('status', ['waiting', 'pending'])
                ->update(['status' => 'voided', 'updated_at' => now()]);
            $l->update(['status' => 'Cancelled']);
            return $from;
        }));

        $l = $letter->fresh();
        $this->record($l, 'cancelled', $by, "dibatalkan oleh {$by->employee_name} (sebelumnya: {$from})");

        return $l;
    }

    private static ?array $approverIds = null;

    /** Karyawan yang boleh menjadi approver: user-nya punya permission ApprovalOfferingLetter (langsung atau lewat role). */
    public static function approverEmployeeIds(): array
    {
        return self::$approverIds ??= User::permission('ApprovalOfferingLetter')->whereNotNull('employee_id')
            ->pluck('employee_id')->unique()->values()->all();
    }

    /**
     * Pilihan karyawan untuk dihubungkan ke offering letter: yang sudah terhubung, saran yang cocok
     * (email sama, tanggal lahir sama, nama mirip), dan semua karyawan aktif.
     */
    public function employeeMatches(OfferingLetter $l): array
    {
        $email = strtolower(trim((string) $l->candidate_email));
        $dob = $l->candidate_date_of_birth?->format('Y-m-d');
        $name = strtolower(trim(preg_replace('/\s+/', ' ', $l->candidate_name)));

        $people = DB::table('employees_tables as e')->leftJoin('position_tables as p', 'p.id', '=', 'e.position_id')
            ->whereNull('e.deleted_at')
            ->where(fn($q) => $q->where('e.status', 'Active')->when($l->employee_id, fn($w) => $w->orWhere('e.id', $l->employee_id)))
            ->orderBy('e.employee_name')
            ->get(['e.id', 'e.employee_name', 'e.employee_pengenal', 'e.email', 'e.company_email', 'e.date_of_birth', 'p.name as position']);

        $suggested = $people->map(function ($e) use ($email, $dob, $name) {
            $why = array_filter([
                $email && in_array($email, [strtolower(trim((string) $e->email)), strtolower(trim((string) $e->company_email))], true) ? 'email sama' : null,
                $dob && $e->date_of_birth && substr($e->date_of_birth, 0, 10) === $dob ? 'tanggal lahir sama' : null,
                $name && strtolower(trim(preg_replace('/\s+/', ' ', $e->employee_name))) === $name ? 'nama sama' : null,
            ]);
            return ['id' => $e->id, 'name' => $e->employee_name, 'why' => $why, 'sub' => trim(($e->position ?? '') . ($e->employee_pengenal ? ', NIP ' . $e->employee_pengenal : ''), ', ')];
        })->filter(fn($e) => count($e['why']) >= ($dob || $email ? 1 : 2) && $e['id'] !== $l->employee_id)
            ->sortByDesc(fn($e) => count($e['why']))->take(5)->values();

        return [
            'suggested' => $suggested,
            'all'       => $people->map(fn($e) => ['id' => $e->id, 'name' => $e->employee_name, 'sub' => trim(($e->position ?? '') . ($e->employee_pengenal ? ', NIP ' . $e->employee_pengenal : ''), ', ')]),
        ];
    }

    /** Hubungkan ke data karyawan (pemilik, untuk akses ViewOfferingLetter); null = lepaskan. Hanya setelah terbit. */
    public function linkEmployee(OfferingLetter $l, ?string $employeeId, Employee $by): OfferingLetter
    {
        if ($l->status !== 'Issued') {
            throw ValidationException::withMessages(['employee_id' => 'Hanya offering letter yang sudah terbit yang bisa dihubungkan ke karyawan.']);
        }
        if ($l->isTransferred()) {
            throw ValidationException::withMessages(['employee_id' => 'Offering letter ini sudah ditransfer menjadi karyawan; hubungannya tidak bisa diubah.']);
        }
        if ($employeeId === $l->employee_id) {
            return $l;
        }
        $before = $l->employee?->employee_name;
        activity()->withoutLogs(fn() => $l->update(['employee_id' => $employeeId, 'employee_linked_at' => $employeeId ? now() : null]));
        $l = $l->fresh('employee');
        $this->record($l, 'employee_linked', $by, $l->employee
            ? "dihubungkan ke karyawan {$l->employee->employee_name}" . ($before ? " (sebelumnya {$before})" : '') . " oleh {$by->employee_name}"
            : "dilepas dari karyawan {$before} oleh {$by->employee_name}");

        return $l;
    }

    // ── Transfer kandidat menjadi karyawan ──

    /** Kata kunci nama komponen upah tambahan → kolom tunjangan bulanan di Employee Salary. */
    private const SALARY_ALLOWANCE_KEYWORDS = [
        'meal_allowance'      => ['makan', 'meal'],
        'transport_allowance' => ['transport'],
        'house_allowance'     => ['rumah', 'perumahan', 'tempat tinggal', 'house', 'housing'],
    ];

    /**
     * Gaji awal untuk Employee Salary dari isi surat, mengikuti aturan EmployeeSalaryController::store:
     *   DW              : daily_rate; gaji pokok & tunjangan jabatan 0.
     *   On Job Training : gaji pokok + tunjangan jabatan; daily_rate 0.
     * Komponen tambahan per bulan yang bernama makan / transport / rumah masuk ke tunjangan yang sesuai;
     * sisanya (per jam, per hari, sekali bayar, atau nama lain) tidak punya kolom dan dikembalikan sebagai 'unmapped'.
     */
    public function salaryFromLetter(OfferingLetter $l): array
    {
        $isDW = $l->letter_type === 'DW';
        $data = [
            'basic_salary'         => $isDW ? 0 : (float) $l->basic_salary,
            'position_allowance'   => $isDW ? 0 : (float) $l->position_allowance,
            'daily_rate'           => $isDW ? (float) $l->daily_rate : 0,
            'meal_allowance'       => 0,
            'transport_allowance'  => 0,
            'house_allowance'      => 0,
            'bpjs_kesehatan'       => 0,
            'bpjs_ketenagakerjaan' => 0,
        ];
        $mapped = [];
        $unmapped = [];
        foreach ($l->wage_components ?? [] as $c) {
            $amount = (float) ($c['amount'] ?? 0);
            if ($amount <= 0) continue;
            $name = strtolower($c['name']);
            $column = ($c['unit'] ?? null) === 'bulan'
                ? collect(self::SALARY_ALLOWANCE_KEYWORDS)->search(fn($words) => collect($words)->contains(fn($w) => str_contains($name, $w)))
                : false;
            if ($column) {
                $data[$column] += $amount;
                $mapped[] = $c['name'];
            } else {
                $unmapped[] = $c['name'] . ' (' . (OfferingLetter::WAGE_UNITS[$c['unit'] ?? ''] ?? ($c['unit'] ?? '-')) . ')';
            }
        }

        return ['data' => $data, 'mapped' => $mapped, 'unmapped' => $unmapped];
    }

    /** Hal yang menghalangi transfer (kosong = bisa). */
    public function transferBlockers(OfferingLetter $l): array
    {
        $name = trim($l->candidate_name);
        $phone = self::normalizePhone($l->candidate_phone);

        return array_values(array_filter([
            $l->status !== 'Issued' ? 'Offering letter belum terbit.' : null,
            !$l->hasSignedFile() ? 'PDF bertanda tangan belum diunggah.' : null,
            $l->isTransferred() ? 'Sudah ditransfer menjadi karyawan.' : null,
            !$l->isTransferred() && $l->employee_id ? 'Sudah dihubungkan ke karyawan ' . ($l->employee?->employee_name ?? '') . '. Lepaskan dulu kalau memang orang yang berbeda.' : null,
            !$l->candidate_date_of_birth ? 'Tanggal lahir kandidat belum diisi.' : null,
            !$l->isTransferred() && Employee::query()->where('employee_name', $name)->exists() ? "Nama \"{$name}\" sudah dipakai karyawan lain (nama karyawan harus unik)." : null,
            !$l->isTransferred() && $phone && Employee::query()->where('telp_number', $phone)->exists() ? "Nomor telepon {$phone} sudah dipakai karyawan lain." : null,
        ]));
    }

    /** Nomor telepon untuk data karyawan: hanya angka, awalan 62 menjadi 0. */
    public static function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if ($digits === '') return null;
        return str_starts_with($digits, '62') ? '0' . substr($digits, 2) : $digits;
    }

    /**
     * Jadikan kandidat karyawan, mengikuti EmployeeController::store:
     * data karyawan (status Active, status karyawan = jenis surat) + penempatan (jabatan, lokasi, departemen; yang pertama utama),
     * user (username & password awal = NIP, role Human), dan Employee Salary berlaku mulai tanggal bergabung.
     * Surat dihubungkan ke karyawan baru. Email selamat datang dikirim lewat queue setelah semuanya tersimpan.
     *
     * @return array{employee: Employee, user: User, unmapped: array, mapped: array}
     */
    public function transferToEmployee(OfferingLetter $letter, Employee $by): array
    {
        [$employee, $user, $salary] = DB::transaction(function () use ($letter, $by) {
            $l = OfferingLetter::whereKey($letter->id)->lockForUpdate()->firstOrFail();
            if ($blockers = $this->transferBlockers($l)) {
                throw ValidationException::withMessages(['transfer' => $blockers]);
            }

            // NIP: sama dengan EmployeeController::store (tahun-bulan + urutan 5 digit melanjutkan NIP terakhir)
            $last = Employee::query()->lockForUpdate()->orderBy('employee_pengenal', 'desc')->value('employee_pengenal');
            $nip = date('Ym') . str_pad(($last ? (int) substr($last, -5) : 0) + 1, 5, '0', STR_PAD_LEFT);

            $positions = array_values($l->position_ids ?? []);
            $stores = array_values($l->store_ids ?? []);
            $departments = array_values($l->department_ids ?? []);

            $employee = Employee::create([
                'employee_pengenal'      => $nip,
                'employee_name'          => trim($l->candidate_name),
                'email'                  => trim((string) $l->candidate_email),
                'telp_number'            => self::normalizePhone($l->candidate_phone),
                'current_address'        => $l->candidate_address ?: null,
                'date_of_birth'          => $l->candidate_date_of_birth->format('Y-m-d'),
                'company_id'             => $l->company_id,
                'grading_id'             => $l->grading_id,
                'status_employee'        => $l->letter_type,
                'join_date'              => $l->join_date?->format('Y-m-d'),
                'point_of_hire'          => $l->point_of_hire,
                'status'                 => 'Active',
                'attendance_type'        => Employee::ATTENDANCE_STORE_BOUND,
                'is_manager'             => 0,
                'can_approve'            => false,
                // NIK, bank, BPJS, data pribadi lain belum ada di offering letter: dibiarkan kosong (null),
                // dilengkapi HR lewat Ubah data karyawan
                // kolom denormalisasi "utama" ikut diisi (lihat command SyncPrimary*ToEmployee)
                'position_id'            => $positions[0] ?? null,
                'store_id'               => $stores[0] ?? null,
                'department_id'          => $departments[0] ?? null,
            ]);
            foreach ([[$employee->position(), $positions], [$employee->store(), $stores], [$employee->department(), $departments]] as [$relation, $ids]) {
                foreach ($ids as $i => $id) {
                    $relation->attach($id, ['is_primary' => $i === 0]);
                }
            }

            $user = User::create(['username' => $nip, 'password' => Hash::make($nip), 'employee_id' => $employee->id]);
            $user->assignRole('Human');
            $user->update(['active_role_hrx' => 'Human', 'all_roles_hrx' => ['Human']]);

            $salary = $this->salaryFromLetter($l);
            EmployeeSalary::create($salary['data'] + [
                'employee_id'    => $employee->id,
                'effective_date' => $l->join_date?->format('Y-m-d') ?? now()->format('Y-m-d'),
                'created_by'     => $by->id,
            ]);

            activity()->withoutLogs(fn() => $l->update([
                'employee_id' => $employee->id, 'employee_linked_at' => now(),
                'transferred_at' => now(), 'transferred_by' => $by->id,
            ]));

            return [$employee, $user, $salary];
        });

        $l = $letter->fresh();
        $this->record($l, 'transferred', $by, "ditransfer menjadi karyawan {$employee->employee_name} (NIP {$employee->employee_pengenal}, {$employee->status_employee}, Active) oleh {$by->employee_name}; user dan Employee Salary dibuat");

        // Email selamat datang (seperti tambah karyawan), lewat queue; gagal antre tidak membatalkan transfer
        try {
            if (filter_var($employee->email, FILTER_VALIDATE_EMAIL)) {
                Mail::to($employee->email)->queue(new WelcomeEmployeeMail($employee));
            }
        } catch (\Throwable $e) {
            Log::warning('OfferingLetter: email selamat datang gagal diantrekan', ['employee_id' => $employee->id, 'error' => $e->getMessage()]);
        }

        return ['employee' => $employee, 'user' => $user, 'mapped' => $salary['mapped'], 'unmapped' => $salary['unmapped']];
    }

    /** Offering letter yang sedang menunggu persetujuan karyawan ini. */
    public static function myTurnQuery(Employee $me)
    {
        return OfferingLetter::where('status', 'Pending')
            ->whereHas('approvals', fn($q) => $q->where('employee_id', $me->id)->where('status', 'pending')
                ->whereColumn('offering_letter_approvals.round', 'offering_letters.round'));
    }

    // ── internal ─────────────────────────────────────────────────────────

    // ── PDF & pengiriman ke kandidat ──

    public static function pdfFileName(OfferingLetter $l): string
    {
        return ($l->status === 'Issued' ? '' : 'DRAFT-') . 'OL-' . preg_replace('/[^A-Za-z0-9-]+/', '-', $l->letter_number) . '.pdf';
    }

    /** PDF (pages.offering-letter.pdf). Sebelum terbit ada watermark DRAFT. */
    public function pdf(OfferingLetter $l): DomPdf
    {
        $l->loadMissing(['company', 'grading', 'approvals.employee']);
        $image = function (?string $path) {
            try {
                return $path && Storage::disk('s3')->exists($path) ? 'data:image/png;base64,' . base64_encode(Storage::disk('s3')->get($path)) : null;
            } catch (\Throwable) {
                return null;
            }
        };
        $positionOf = fn(?Employee $e) => $e ? optional(Position::find($e->position_id))->name : null;

        // Persetujuan: langkah putaran terakhir; kalau belum pernah diajukan, urutan rencana (belum disetujui)
        $steps = $l->approvals->where('round', $l->round)->sortBy('sequence');
        $approvals = $steps->isNotEmpty() && $l->status !== 'Revision'
            ? $steps->map(fn($s) => [
                'sequence' => $s->sequence, 'name' => $s->employee?->employee_name ?? '-', 'position' => $positionOf($s->employee),
                'approved' => $s->status === 'approved', 'acted_at' => $s->acted_at,
                'signature' => $s->status === 'approved' ? $image($s->signature_path) : null,
            ])->values()
            : collect($l->approver_ids ?? [])->values()->map(fn($id, $i) => [
                'sequence' => $i + 1, 'name' => Employee::find($id)?->employee_name ?? '-', 'position' => null,
                'approved' => false, 'acted_at' => null, 'signature' => null,
            ]);

        $logo = $l->company?->foto && is_file(public_path('storage/' . $l->company->foto)) ? public_path('storage/' . $l->company->foto) : null;

        return Pdf::loadView('pages.offering-letter.pdf', [
            'l'           => $l,
            'company'     => $l->company,
            'positions'   => $l->positionNames(),
            'departments' => $l->departmentNames(),
            'stores'      => $l->storeNames(),
            'logo'        => $logo,
            'approvals'   => $approvals,
        ])->setPaper('a4');
    }

    /**
     * PDF yang sudah terbit, terkunci password tanggal lahir kandidat (YYYYMMDD). Hanya bisa dibuka dan dicetak;
     * password pemilik acak supaya isinya tidak bisa diubah.
     */
    public function protectedPdf(OfferingLetter $l): string
    {
        if ($l->status !== 'Issued' || !$l->pdfPassword()) {
            throw ValidationException::withMessages(['candidate_date_of_birth' => 'PDF berpassword butuh offering letter yang sudah terbit dan tanggal lahir kandidat.']);
        }
        $pdf = $this->pdf($l);
        $pdf->setEncryption($l->pdfPassword(), Str::random(32), ['print']);

        return $pdf->output();
    }

    /** Ubah email / tanggal lahir kandidat setelah terbit (tidak tercetak di surat, hanya untuk pengiriman & password). */
    public function updateDelivery(OfferingLetter $l, array $data, Employee $by): OfferingLetter
    {
        if ($l->status !== 'Issued') {
            throw ValidationException::withMessages(['status' => 'Data pengiriman hanya diubah di sini setelah terbit; sebelum itu lewat Ubah.']);
        }
        $changed = collect(['candidate_email' => 'email', 'candidate_date_of_birth' => 'tanggal lahir'])
            ->filter(fn($label, $f) => (string) ($f === 'candidate_date_of_birth' ? $l->candidate_date_of_birth?->format('Y-m-d') : $l->{$f}) !== (string) $data[$f])
            ->values();
        activity()->withoutLogs(fn() => $l->update(['candidate_email' => $data['candidate_email'], 'candidate_date_of_birth' => $data['candidate_date_of_birth']]));
        if ($changed->isNotEmpty()) {
            $this->record($l, 'delivery_updated', $by, $changed->implode(' dan ') . " kandidat diperbarui oleh {$by->employee_name}");
        }

        return $l->fresh();
    }

    /** Kirim PDF berpassword ke email kandidat lewat queue (PDF dibuat oleh worker saat email dikirim). */
    public function sendToCandidate(OfferingLetter $l, Employee $by): OfferingLetter
    {
        if (!$l->canSendToCandidate()) {
            throw ValidationException::withMessages(['candidate' => 'Belum bisa dikirim: offering letter harus sudah terbit, dengan email dan tanggal lahir kandidat terisi.']);
        }
        $email = trim($l->candidate_email);
        Mail::to($email)->queue(new OfferingLetterCandidateMail($l->id));
        activity()->withoutLogs(fn() => $l->update(['candidate_sent_at' => now()]));
        $this->record($l, 'sent_to_candidate', $by, "PDF berpassword dikirim ke email kandidat ({$email}) oleh {$by->employee_name}");

        return $l->fresh();
    }

    // ── PDF bertanda tangan (hasil tanda tangan fisik, diunggah kembali) ──

    /**
     * Simpan PDF yang sudah ditandatangani fisik (scan) ke S3, hanya untuk surat yang sudah terbit.
     * Unggahan baru menggantikan yang lama; file lama dihapus setelah yang baru tersimpan.
     */
    public function uploadSigned(OfferingLetter $letter, UploadedFile $file, Employee $by): OfferingLetter
    {
        $l = OfferingLetter::findOrFail($letter->id);
        if ($l->status !== 'Issued') {
            throw ValidationException::withMessages(['signed_pdf' => 'PDF bertanda tangan hanya bisa diunggah setelah offering letter terbit.']);
        }
        // Pastikan isinya benar-benar PDF, bukan hanya berekstensi .pdf
        $head = (string) @file_get_contents($file->getRealPath(), false, null, 0, 1024);
        if (!str_contains($head, '%PDF-')) {
            throw ValidationException::withMessages(['signed_pdf' => 'File yang diunggah bukan PDF yang valid.']);
        }

        $disk = Storage::disk('s3');
        $old = $l->signed_file_path;
        // offering-letter/{nomor surat}/…, garis miring di nomor diganti "-" (002/OL-OJT-MJM/XI/2026 → 002-OL-OJT-MJM-XI-2026)
        $number = trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $l->letter_number), '-') ?: $l->id;
        $name = "OL-{$number}-ditandatangani-" . now()->format('YmdHis') . '.pdf';
        $path = $disk->putFileAs(self::SIGNED_DIR . "/{$number}", $file, $name);
        if (!$path) {
            throw ValidationException::withMessages(['signed_pdf' => 'PDF gagal disimpan. Coba unggah lagi.']);
        }

        $original = Str::limit(trim(preg_replace('/[^\pL\pN ._()-]+/u', '-', $file->getClientOriginalName()), '-. ') ?: $name, 150, '');
        try {
            activity()->withoutLogs(fn() => $l->update([
                'signed_file_path'   => $path,
                'signed_file_name'   => $original,
                'signed_file_size'   => $file->getSize(),
                'signed_uploaded_at' => now(),
                'signed_uploaded_by' => $by->id,
            ]));
        } catch (\Throwable $e) {
            $disk->delete($path);
            throw $e;
        }
        if ($old && $old !== $path) {
            try {
                $disk->delete($old);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $this->record($l, 'signed_uploaded', $by, ($old ? 'PDF bertanda tangan diganti' : 'PDF bertanda tangan diunggah')
            . " oleh {$by->employee_name} ({$original}, " . self::fileSize($file->getSize()) . ')');

        return $l->fresh();
    }

    /** Nama file saat PDF bertanda tangan diunduh. */
    public static function signedFileName(OfferingLetter $l): string
    {
        return 'OL-' . trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $l->letter_number), '-') . '-ditandatangani.pdf';
    }

    public static function fileSize(?int $bytes): string
    {
        $bytes = (int) $bytes;
        return $bytes >= 1048576 ? number_format($bytes / 1048576, 1, ',', '.') . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB';
    }

    /**
     * Email ke approver yang sedang mendapat giliran, lewat queue (dipanggil setelah transaksi selesai).
     * Tanpa company_email yang valid: dilewati dan dicatat; gagal antre tidak menggagalkan alur persetujuan.
     */
    private function notifyCurrentApprover(OfferingLetter $l): void
    {
        $this->mailNotice = null;
        $step = $l->currentStep();
        if (!$step) return;
        $to = $step->employee;
        $email = trim((string) $to?->company_email);
        if (!$to || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Log::info('OfferingLetter: email approver dilewati, company_email kosong / tidak valid', ['offering_letter_id' => $l->id, 'employee_id' => $step->employee_id]);
            $this->mailNotice = ($to?->employee_name ?? 'Approver berikutnya') . ' tidak punya email kantor yang valid, jadi tidak dikirimi email. Beri tahu secara langsung.';
            return;
        }
        try {
            $total = OfferingLetterApproval::where('offering_letter_id', $l->id)->where('round', $step->round)->count();
            Mail::to($email)->queue(new OfferingLetterApprovalMail($l->id, $to->employee_name, $step->sequence, $total));
            $this->mailNotice = "Email permintaan persetujuan dikirim ke {$to->employee_name} ({$email}).";
        } catch (\Throwable $e) {
            report($e);
            $this->mailNotice = "Email ke {$to->employee_name} gagal diantrekan. Beri tahu secara langsung.";
        }
    }

    private function record(OfferingLetter $l, string $event, Employee $actor, string $what): void
    {
        activity('offering_letter')->performedOn($l)->causedBy(auth()->user())->event($event)
            ->withProperties(['round' => $l->round, 'status' => $l->status, 'actor' => $actor->employee_name])
            ->log("Offering letter {$l->letter_number} untuk {$l->candidate_name} {$what}");
    }

    private function chainText(array $ids): string
    {
        $names = Employee::whereIn('id', $ids)->pluck('employee_name', 'id');
        return collect($ids)->values()->map(fn($id, $i) => ($i + 1) . '. ' . ($names[$id] ?? '-'))->implode(', ');
    }

    /** Folder S3 per nomor surat (garis miring diganti "-"). */
    public static function folder(OfferingLetter $l): string
    {
        return 'offering-letters/' . (trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $l->letter_number), '-') ?: $l->id);
    }

    private function snapshotSignature(OfferingLetter $l, Employee $e, string $name): ?string
    {
        if (!$e->signature) return null;
        $disk = Storage::disk('s3');
        try {
            if ($disk->exists($e->signature)) {
                $target = self::folder($l) . "/tanda-tangan/{$name}.png";
                $disk->copy($e->signature, $target);
                return $target;
            }
        } catch (\Throwable $ex) {
            report($ex);
        }
        return $e->signature;
    }
}
