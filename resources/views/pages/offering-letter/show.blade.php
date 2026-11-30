@extends('layouts.app')
@section('title', 'Offering letter ' . $l->letter_number)
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    @include('pages.offering-letter._styles')
@endpush

@php
    $tgl = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('d F Y') : '-';
    $jam = fn($d) => $d ? \Carbon\Carbon::parse($d)->timezone(config('app.timezone'))->locale('id')->translatedFormat('d M Y, H:i') : '';
    $rp = fn($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $badge = match ($l->status) {
        'Draft' => 'is-draft', 'Revision' => 'is-returned', 'Pending' => 'is-waiting',
        'Issued' => 'is-approved', 'Cancelled' => 'is-cancelled', default => '',
    };
    $isDW = $l->letter_type === 'DW';
    $current = $rounds->get($l->round) ?? collect();
    $previous = $rounds->except([$l->round]);
    $returned = $current->firstWhere('status', 'returned');
    $done = $current->where('status', 'approved')->count();
    $stateText = fn($s) => match ($s->status) {
        'approved' => 'Disetujui ' . $jam($s->acted_at),
        'pending'  => 'Sedang menunggu persetujuan',
        'returned' => 'Mengembalikan ' . $jam($s->acted_at),
        'voided'   => 'Tidak berlaku',
        default    => 'Belum giliran',
    };
    $numClass = fn($s) => match ($s->status) { 'approved' => 'is-done', 'pending', 'returned' => 'is-now', 'voided' => 'is-off', default => '' };
    $list = fn(array $items, string $empty) => $items ? implode(', ', $items) : $empty;
    $chainText = collect($l->approver_ids ?? [])->values()->map(fn($id, $i) => ($i + 1) . '. ' . ($planned[$id] ?? '-'))->implode(', ');
    $isLastStep = ($l->currentStep()?->sequence ?? 0) >= $current->count();
    $isIssued = $l->status === 'Issued';
    $canSend = $canManage && $l->canSendToCandidate();
    $sendBlocked = collect([
        !filter_var(trim((string) $l->candidate_email), FILTER_VALIDATE_EMAIL) ? 'email' : null,
        !$l->candidate_date_of_birth ? 'tanggal lahir' : null,
    ])->filter()->implode(' dan ');
@endphp

@section('main')
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li><a href="{{ route('offeringletter.index') }}">Offering letter</a></li><li aria-current="page">Detail</li></ol>
                    <h1 class="pr-title">{{ $l->candidate_name }}</h1>
                    <p class="pr-lede">
                        <span class="sk-badge {{ $badge }}">{{ $l->status_label }}</span>
                        @if ($l->hasSignedFile())<span class="sk-badge is-approved">Sudah ditandatangani</span>@endif
                        Offering letter {{ $l->letter_type }}, nomor {{ $l->letter_number }}, {{ $l->company?->name }}. Mulai kerja {{ $tgl($l->join_date) }}.
                    </p>
                </div>
                <div class="pr-actions">
                    @if ($isIssued)
                        <a href="{{ route('offeringletter.pdf', $l->id) }}" class="pr-btn"><i class="fas fa-file-arrow-down" aria-hidden="true"></i> Unduh PDF</a>
                        @if ($canManage)
                            <form method="POST" action="{{ route('offeringletter.send', $l->id) }}" data-swal-title="Kirim offering letter ke {{ $l->candidate_name }}?" data-swal-text="PDF dikirim ke {{ $l->candidate_email }} lewat antrean email, terkunci password tanggal lahir kandidat (YYYYMMDD).{{ $l->candidate_sent_at ? ' Sudah pernah dikirim ' . $jam($l->candidate_sent_at) . '; ini akan mengirim ulang.' : '' }}" data-swal-icon="question" data-swal-confirm="Ya, kirim">
                                @csrf
                                <button type="submit" class="pr-btn pr-btn-primary" @disabled(!$canSend) @if (!$canSend) title="Lengkapi {{ $sendBlocked }} kandidat dulu" @endif><i class="fas fa-paper-plane" aria-hidden="true"></i> {{ $l->candidate_sent_at ? 'Kirim ulang ke kandidat' : 'Kirim ke kandidat' }}</button>
                            </form>
                        @endif
                    @else
                        <a href="{{ route('offeringletter.pdf', $l->id) }}" class="pr-btn" target="_blank" rel="noopener"><i class="fas fa-file-pdf" aria-hidden="true"></i> Pratinjau PDF</a>
                    @endif
                    @if ($canEdit)
                        <a href="{{ route('offeringletter.edit', $l->id) }}" class="pr-btn"><i class="fas fa-pen" aria-hidden="true"></i> Ubah</a>
                        <form method="POST" action="{{ route('offeringletter.submit', $l->id) }}" data-swal-title="{{ $l->status === 'Revision' ? 'Ajukan ulang offering letter?' : 'Ajukan offering letter?' }}" data-swal-text="Persetujuan berurutan: {{ $chainText }}. Setelah diajukan, isinya tidak bisa diubah kecuali dikembalikan." data-swal-confirm="Ya, ajukan">
                            @csrf
                            <button type="submit" class="pr-btn pr-btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> {{ $l->status === 'Revision' ? 'Ajukan ulang' : 'Ajukan untuk persetujuan' }}</button>
                        </form>
                    @endif
                    @if ($canCancel)
                        <form method="POST" action="{{ route('offeringletter.cancel', $l->id) }}" data-swal-title="Batalkan offering letter {{ $l->letter_number }}?" data-swal-text="Yang dibatalkan tidak bisa diajukan lagi." data-swal-icon="warning" data-swal-confirm="Ya, batalkan" data-swal-danger>
                            @csrf
                            <button type="submit" class="pr-btn pr-btn-danger">Batalkan</button>
                        </form>
                    @endif
                </div>
            </header>

            @if ($errors->any())
                <div class="emp-errors" role="alert"><strong>Belum bisa diproses.</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            @if ($l->status === 'Revision' && $returned)
                <p class="sk-notice is-warn"><strong>Dikembalikan oleh {{ $returned->employee?->employee_name }} ({{ $jam($returned->acted_at) }}):</strong> {{ $returned->note }} @if ($canEdit) Perbaiki lewat <strong>Ubah</strong>, lalu <strong>Ajukan ulang</strong>; persetujuan dimulai lagi dari approver pertama.@endif</p>
            @elseif ($l->status === 'Draft' && $canEdit)
                <p class="sk-notice is-info">Masih Draft. Periksa isinya dan pratinjau PDF, lalu tekan <strong>Ajukan untuk persetujuan</strong>. Yang menandatangani surat hanya approver dan kandidat.</p>
            @elseif ($l->status === 'Issued')
                @if ($isOwner && !$internal)
                <p class="sk-notice is-ok">Ini offering letter Anda. Rincian upah ada di PDF, dikunci dengan password tanggal lahir Anda (YYYYMMDD). Setelah ditandatangani, unggah scan-nya di bagian <strong>Surat bertanda tangan</strong>.</p>
                @else
                <p class="sk-notice is-ok">Terbit {{ $jam($l->issued_at) }} setelah disetujui semua approver.{{ $l->employee ? ' Terhubung ke data karyawan ' . $l->employee->employee_name . '.' : ' Kandidat belum dihubungkan ke data karyawan; data karyawan dan gaji diisi terpisah saat ia bergabung.' }}</p>
                @endif
                @if ($canManage)
                    <section class="pr-panel" aria-labelledby="h-send">
                        <div class="pr-panel-head"><div>
                            <h2 class="pr-panel-title" id="h-send">Kirim ke kandidat</h2>
                            <span class="pr-panel-sub">
                                PDF yang diunduh atau dikirim terkunci password tanggal lahir kandidat (YYYYMMDD) dan hanya bisa dibuka dan dicetak.
                                {{ $l->candidate_sent_at ? 'Terakhir dikirim ' . $jam($l->candidate_sent_at) . '.' : 'Belum pernah dikirim.' }}
                            </span>
                        </div></div>
                        @if ($sendBlocked)
                            <p class="sk-notice is-warn ol-send-note">Lengkapi {{ $sendBlocked }} kandidat di bawah sebelum mengunduh atau mengirim.</p>
                        @endif
                        <form method="POST" action="{{ route('offeringletter.delivery', $l->id) }}" class="emp-fields sk-fields-3 ol-send" data-swal-title="Simpan data pengiriman?" data-swal-text="Email dan tanggal lahir tidak dicetak di surat; dipakai untuk mengirim dan sebagai password PDF." data-swal-confirm="Ya, simpan">
                            @csrf @method('PUT')
                            <div class="emp-field">
                                <label for="d-email">Email kandidat</label>
                                <input type="email" id="d-email" name="candidate_email" class="emp-input" maxlength="255" required value="{{ old('candidate_email', $l->candidate_email) }}" autocomplete="off">
                            </div>
                            <div class="emp-field">
                                <label for="d-dob">Tanggal lahir (password PDF)</label>
                                <input type="date" id="d-dob" name="candidate_date_of_birth" class="emp-input" required min="1940-01-02" max="{{ now()->subDay()->format('Y-m-d') }}" value="{{ old('candidate_date_of_birth', $l->candidate_date_of_birth?->format('Y-m-d')) }}">
                            </div>
                            <div class="emp-field ol-send-act">
                                <button type="submit" class="pr-btn">Simpan</button>
                            </div>
                        </form>
                    </section>
                @endif

                <section class="pr-panel" aria-labelledby="h-signed">
                    <div class="pr-panel-head"><div>
                        <h2 class="pr-panel-title" id="h-signed">Surat bertanda tangan</h2>
                        <span class="pr-panel-sub">
                            @if ($l->hasSignedFile())
                                Hasil tanda tangan fisik yang sudah masuk sistem.
                            @else
                                @if ($isOwner && !$canManage) Belum diunggah. Cetak PDF, tanda tangani (dan tempel meterai bila diminta HR), scan menjadi PDF lalu unggah di sini.
                                @else Belum diunggah. Setelah kandidat menandatangani surat yang dicetak (dan menempel meterai bila perlu), scan menjadi PDF lalu unggah di sini.@endif
                            @endif
                        </span>
                    </div></div>
                    @if ($l->hasSignedFile())
                        <div class="ol-signed">
                            <i class="fas fa-file-signature ol-signed-icon" aria-hidden="true"></i>
                            <div class="ol-signed-body">
                                <strong>{{ $l->signed_file_name }}</strong>
                                <span>{{ \App\Services\OfferingLetterService::fileSize($l->signed_file_size) }}, diunggah {{ $l->signedUploader?->employee_name ? 'oleh ' . $l->signedUploader->employee_name . ', ' : '' }}{{ $jam($l->signed_uploaded_at) }}</span>
                            </div>
                            <div class="ol-signed-act">
                                <a href="{{ route('offeringletter.signed', $l->id) }}" class="pr-btn" target="_blank" rel="noopener"><i class="fas fa-eye" aria-hidden="true"></i> Lihat</a>
                                <a href="{{ route('offeringletter.signed', [$l->id, 'download' => 1]) }}" class="pr-btn"><i class="fas fa-file-arrow-down" aria-hidden="true"></i> Unduh</a>
                            </div>
                        </div>
                    @endif
                    @if ($canUpload)
                        <form method="POST" action="{{ route('offeringletter.signed.upload', $l->id) }}" enctype="multipart/form-data" class="ol-upload" data-max-kb="{{ \App\Models\OfferingLetter::MAX_SIGNED_KB }}"
                              data-swal-title="{{ $l->hasSignedFile() ? 'Ganti PDF bertanda tangan?' : 'Unggah PDF bertanda tangan?' }}"
                              data-swal-text="{{ $l->hasSignedFile() ? 'File yang sekarang (' . $l->signed_file_name . ') dihapus dan diganti dengan file baru.' : 'Pastikan file berisi surat yang sudah ditandatangani kandidat.' }}"
                              @if ($l->hasSignedFile()) data-swal-icon="warning" @endif data-swal-confirm="Ya, unggah">
                            @csrf
                            <label class="ol-drop" for="signed-pdf">
                                <input type="file" id="signed-pdf" name="signed_pdf" accept="application/pdf,.pdf" required>
                                <i class="fas fa-cloud-arrow-up" aria-hidden="true"></i>
                                <span class="ol-drop-text" data-empty="{{ $l->hasSignedFile() ? 'Pilih PDF pengganti' : 'Pilih PDF hasil scan' }}">{{ $l->hasSignedFile() ? 'Pilih PDF pengganti' : 'Pilih PDF hasil scan' }}</span>
                                <span class="ol-drop-hint">Format PDF, maksimal {{ \App\Models\OfferingLetter::MAX_SIGNED_KB / 1024 }} MB.</span>
                            </label>
                            <button type="submit" class="pr-btn {{ $l->hasSignedFile() ? '' : 'pr-btn-primary' }}" disabled><i class="fas fa-upload" aria-hidden="true"></i> {{ $l->hasSignedFile() ? 'Ganti file' : 'Unggah' }}</button>
                        </form>
                    @endif
                </section>

                @if ($transfer)
                    @php
                        $tf = $transfer;
                        $sal = $tf['salary']['data'];
                        $tfRows = array_filter([
                            'Daily rate'          => $isDW ? $sal['daily_rate'] : null,
                            'Gaji pokok'          => $isDW ? null : $sal['basic_salary'],
                            'Tunjangan jabatan'   => $isDW ? null : $sal['position_allowance'],
                            'Tunjangan makan'     => $sal['meal_allowance'] ?: null,
                            'Tunjangan transport' => $sal['transport_allowance'] ?: null,
                            'Tunjangan rumah'     => $sal['house_allowance'] ?: null,
                        ], fn($v) => $v !== null);
                    @endphp
                    <section class="pr-panel" aria-labelledby="h-transfer">
                        <div class="pr-panel-head"><div>
                            <h2 class="pr-panel-title" id="h-transfer">Transfer ke karyawan</h2>
                            <span class="pr-panel-sub">
                                @if ($l->isTransferred())
                                    Sudah menjadi karyawan sejak {{ $jam($l->transferred_at) }}{{ $l->transferrer ? ', oleh ' . $l->transferrer->employee_name : '' }}.
                                @else
                                    Membuat data karyawan berstatus Active, user login (username dan password awal = NIP, role Human), dan Employee Salary mulai tanggal bergabung, dari isi surat ini.
                                @endif
                            </span>
                        </div></div>
                        @if ($l->isTransferred())
                            <dl class="ol-facts">
                                <dt>Karyawan</dt><dd>{{ $l->employee?->employee_name ?? '-' }}</dd>
                                <dt>NIP</dt><dd>{{ $l->employee?->employee_pengenal ?? '-' }}</dd>
                                <dt>Status karyawan</dt><dd>{{ $l->employee?->status_employee ?? '-' }}, {{ $l->employee?->status ?? '-' }}</dd>
                            </dl>
                            @if ($tf['employeeHash'])
                                <p class="ol-transfer-act"><a href="{{ route('Employee.show', $tf['employeeHash']) }}" class="pr-btn"><i class="fas fa-user" aria-hidden="true"></i> Buka data karyawan</a></p>
                            @endif
                        @else
                            <div class="ol-transfer">
                                <dl class="ol-facts">
                                    <dt>Nama</dt><dd>{{ $l->candidate_name }}</dd>
                                    <dt>Email</dt><dd>{{ $l->candidate_email ?: '-' }}</dd>
                                    <dt>Telepon</dt><dd>{{ \App\Services\OfferingLetterService::normalizePhone($l->candidate_phone) ?? '-' }}</dd>
                                    <dt>Alamat</dt><dd>{{ $l->candidate_address ?: '-' }}</dd>
                                    <dt>Tanggal lahir</dt><dd>{{ $l->candidate_date_of_birth ? $tgl($l->candidate_date_of_birth) : '-' }}</dd>
                                    <dt>Status karyawan</dt><dd>{{ $l->letter_type }}, Active, mulai {{ $tgl($l->join_date) }}</dd>
                                    <dt>Penempatan</dt><dd>{{ $list($positions, '-') }}; {{ $list($stores, 'lokasi belum dicantumkan') }}; {{ $list($departments, 'departemen belum dicantumkan') }}</dd>
                                </dl>
                                <div class="ol-transfer-pay">
                                    <span class="emp-help">Masuk Employee Salary, berlaku {{ $tgl($l->join_date) }}</span>
                                    <table class="ol-paytable ol-paytable-show">
                                        <tbody>
                                            @foreach ($tfRows as $label => $amount)<tr><th scope="row">{{ $label }}</th><td class="is-num">{{ $rp($amount) }}</td></tr>@endforeach
                                        </tbody>
                                    </table>
                                    @if ($tf['salary']['unmapped'])
                                        <p class="emp-help">Tidak ada kolomnya di Employee Salary, isi manual bila perlu: {{ implode(', ', $tf['salary']['unmapped']) }}.</p>
                                    @endif
                                </div>
                            </div>
                            @if ($tf['blockers'])
                                <div class="sk-notice is-warn ol-send-note"><strong>Belum bisa ditransfer:</strong><ul>@foreach ($tf['blockers'] as $b)<li>{{ $b }}</li>@endforeach</ul></div>
                            @endif
                            <form method="POST" action="{{ route('offeringletter.transfer', $l->id) }}" class="ol-transfer-act"
                                  data-swal-title="Transfer {{ $l->candidate_name }} menjadi karyawan?" data-swal-text="Data karyawan (Active, {{ $l->letter_type }}), user login, dan Employee Salary dibuat sekarang. Tidak bisa dibatalkan dari sini; perubahan berikutnya lewat data karyawan." data-swal-confirm="Ya, transfer">
                                @csrf
                                <button type="submit" class="pr-btn pr-btn-primary" @disabled($tf['blockers'])><i class="fas fa-user-plus" aria-hidden="true"></i> Transfer ke karyawan</button>
                                <span class="emp-help">NIK, rekening bank, BPJS, dan data pribadi lain dilengkapi setelahnya di data karyawan.</span>
                            </form>
                        @endif
                    </section>
                @endif

                @if ($linkOptions)
                    <section class="pr-panel" aria-labelledby="h-owner">
                        <div class="pr-panel-head"><div>
                            <h2 class="pr-panel-title" id="h-owner">Karyawan pemilik</h2>
                            <span class="pr-panel-sub">
                                @if ($l->employee)
                                    Terhubung ke {{ $l->employee->employee_name }} sejak {{ $jam($l->employee_linked_at) }}. Dengan ViewOfferingLetter, ia bisa membuka surat ini (tanpa rincian upah), mengunduh PDF, dan mengunggah PDF bertanda tangan.
                                @else
                                    Untuk kandidat yang sudah punya data karyawan (dibuat di luar transfer). Hubungkan supaya ia bisa membuka surat ini, mengunduh PDF, dan mengunggah PDF bertanda tangan dari akunnya.
                                @endif
                            </span>
                        </div></div>
                        @if ($linkOptions['suggested']->isNotEmpty())
                            <div class="ol-match">
                                <span class="emp-help">Yang cocok dengan data kandidat:</span>
                                @foreach ($linkOptions['suggested'] as $m)
                                    <button type="button" class="ol-chip" data-link-employee="{{ $m['id'] }}">{{ $m['name'] }}<small>{{ implode(', ', $m['why']) }}</small></button>
                                @endforeach
                            </div>
                        @endif
                        <form method="POST" action="{{ route('offeringletter.employee', $l->id) }}" class="emp-fields ol-link" id="link-form"
                              data-swal-title="Simpan karyawan pemilik?" data-swal-text="Karyawan yang dipilih bisa membuka offering letter ini dari akunnya (tanpa rincian upah), mengunduh PDF, dan mengunggah PDF bertanda tangan." data-swal-confirm="Ya, simpan">
                            @csrf @method('PUT')
                            <div class="emp-field">
                                <label for="link-employee">Karyawan</label>
                                <select id="link-employee" name="employee_id" class="emp-input">
                                    <option value="">Belum dihubungkan</option>
                                    @foreach ($linkOptions['all'] as $p)<option value="{{ $p['id'] }}" @selected($l->employee_id === $p['id'])>{{ $p['name'] }}{{ $p['sub'] ? ' (' . $p['sub'] . ')' : '' }}</option>@endforeach
                                </select>
                            </div>
                            <div class="emp-field ol-send-act"><button type="submit" class="pr-btn">Simpan</button></div>
                        </form>
                    </section>
                @endif
            @endif

            @if ($myTurn)
                <section class="pr-panel" aria-labelledby="h-decide">
                    <div class="pr-panel-head">
                        <div>
                            <h2 class="pr-panel-title" id="h-decide">Giliran Anda menyetujui</h2>
                            <span class="pr-panel-sub">Anda approver ke-{{ $l->currentStep()?->sequence }} dari {{ $current->count() }}. Periksa penempatan dan gaji di bawah.</span>
                        </div>
                    </div>
                    <div class="sk-decide">
                        <form method="POST" action="{{ route('offeringletter.approve', $l->id) }}" data-swal-title="Setujui offering letter {{ $l->letter_number }}?" data-swal-text="{{ $isLastStep ? 'Anda approver terakhir: setelah disetujui, offering letter terbit.' : 'Setelah disetujui, offering letter diteruskan ke approver berikutnya.' }}" data-swal-confirm="Ya, setujui">
                            @csrf
                            <label for="approve-note" class="emp-help" style="font-weight:700;color:var(--pr-ink)">Catatan (opsional)</label>
                            <textarea id="approve-note" name="note" class="emp-input" rows="2" maxlength="1000"></textarea>
                            <button type="submit" class="pr-btn pr-btn-primary" style="margin-top:8px"><i class="fas fa-check" aria-hidden="true"></i> Setujui</button>
                        </form>
                        <form method="POST" action="{{ route('offeringletter.return', $l->id) }}" data-swal-title="Kembalikan ke HR untuk diperbaiki?" data-swal-text="Persetujuan berhenti di langkah Anda. Setelah diperbaiki, HR mengajukan ulang dan persetujuan dimulai lagi dari approver pertama." data-swal-icon="warning" data-swal-confirm="Ya, kembalikan" data-swal-require="note" data-swal-min="5" data-swal-require-label="alasan pengembalian">
                            @csrf
                            <label for="return-note" class="emp-help" style="font-weight:700;color:var(--pr-ink)">Atau kembalikan ke HR untuk diperbaiki</label>
                            <textarea id="return-note" name="note" class="emp-input" rows="2" minlength="5" maxlength="1000" placeholder="Tulis yang perlu diperbaiki" required>{{ old('note') }}</textarea>
                            <button type="submit" class="pr-btn" style="margin-top:8px">Kembalikan</button>
                        </form>
                    </div>
                </section>
            @endif

            <div class="sk-layout">
                <div>
                    <section class="pr-panel" aria-labelledby="h-cand">
                        <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-cand">Kandidat</h2><span class="pr-panel-sub">{{ $l->employee ? 'Terhubung ke data karyawan ' . $l->employee->employee_name . '.' : 'Belum dihubungkan ke data karyawan.' }}</span></div></div>
                        <dl class="ol-facts">
                            <dt>Nama</dt><dd>{{ $l->candidate_name }}</dd>
                            <dt>Email</dt><dd>{{ $l->candidate_email ?: '-' }}</dd>
                            <dt>Tanggal lahir</dt><dd>{{ $l->candidate_date_of_birth ? $tgl($l->candidate_date_of_birth) : '-' }}</dd>
                            <dt>Telepon</dt><dd>{{ $l->candidate_phone ?: '-' }}</dd>
                            <dt>Alamat</dt><dd>{{ $l->candidate_address ?: '-' }}</dd>
                        </dl>
                    </section>

                    <section class="pr-panel" aria-labelledby="h-offer">
                        <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-offer">Penawaran</h2><span class="pr-panel-sub">Yang dicetak di surat.</span></div></div>
                        <dl class="ol-facts">
                            <dt>Jenis</dt><dd>{{ $l->letter_type }}</dd>
                            <dt>Perusahaan</dt><dd>{{ $l->company?->name ?? '-' }}</dd>
                            <dt>Jabatan</dt><dd>{{ $list($positions, '-') }}</dd>
                            <dt>Departemen</dt><dd>{{ $list($departments, 'Tidak dicantumkan') }}</dd>
                            <dt>Lokasi kerja</dt><dd>{{ $list($stores, 'Tidak dicantumkan') }}</dd>
                            <dt>Grade jabatan</dt><dd>{{ $l->grading?->grading_name ?? 'Tidak dicantumkan' }}</dd>
                            <dt>Mulai kerja</dt><dd>{{ $tgl($l->join_date) }}</dd>
                            <dt>Point of hire</dt><dd>{{ $l->point_of_hire }}</dd>
                        </dl>
                    </section>

                    @if ($internal)
                    <section class="pr-panel" aria-labelledby="h-pay">
                        <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-pay">Komponen upah</h2><span class="pr-panel-sub">{{ $isDW ? 'Dibayar per hari kerja.' : 'Per bulan.' }} Gross, sebelum potongan BPJS.</span></div></div>
                        @php $wageRows = $l->wageRows(); @endphp
                        <table class="ol-paytable ol-paytable-show">
                            <thead><tr><th scope="col">Komponen</th><th scope="col" class="is-num">Nominal</th><th scope="col">Satuan</th></tr></thead>
                            <tbody>
                                @foreach ($wageRows as $w)
                                    <tr class="{{ $w['counted'] ? '' : 'is-aside' }}"><th scope="row">{{ $w['name'] }}</th><td class="is-num">{{ (float) $w['amount'] > 0 ? $rp($w['amount']) : '-' }}</td><td>{{ (float) $w['amount'] > 0 ? $w['unit_label'] : '' }}</td></tr>
                                @endforeach
                            </tbody>
                            <tfoot><tr><th scope="row">{{ $isDW ? 'Total upah per hari' : 'Total gaji per bulan' }}</th><td class="is-num">{{ $rp($l->wageTotal()) }}</td><td>{{ $isDW ? 'x hari kerja' : 'per bulan' }}</td></tr></tfoot>
                        </table>
                        @if (collect($wageRows)->contains(fn($w) => !$w['counted'] && (float) $w['amount'] > 0))
                            <p class="emp-help ol-pay-foot">Komponen bertulisan abu-abu dibayar sesuai realisasi dan tidak masuk total.</p>
                        @endif
                    </section>
                    @else
                    <section class="pr-panel" aria-labelledby="h-pay">
                        <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-pay">Komponen upah</h2><span class="pr-panel-sub">Rincian upah hanya ada di PDF.</span></div></div>
                        <p class="ol-pay-hidden">
                            <a href="{{ route('offeringletter.pdf', $l->id) }}" class="pr-btn"><i class="fas fa-file-arrow-down" aria-hidden="true"></i> Unduh PDF</a>
                            <span class="emp-help">Password PDF: tanggal lahir Anda dengan format YYYYMMDD.</span>
                        </p>
                    </section>
                    @endif
                </div>

                <aside>
                    <section class="pr-panel" aria-labelledby="h-steps">
                        <div class="pr-panel-head"><div>
                            <h2 class="pr-panel-title" id="h-steps">Persetujuan</h2>
                            <span class="pr-panel-sub">
                                @if ($current->isNotEmpty()){{ $done }} dari {{ $current->count() }} menyetujui{{ $l->round > 1 ? ', pengajuan ke-' . $l->round : '' }}.
                                @else Urutan yang akan dipakai saat diajukan.@endif
                            </span>
                        </div></div>
                        <ol class="ol-steps">
                            @if ($current->isNotEmpty() && $l->status !== 'Revision')
                                @foreach ($current as $s)
                                    <li>
                                        <span class="ba-num {{ $numClass($s) }}" aria-hidden="true">{{ $s->sequence }}</span>
                                        <div><strong>{{ $s->employee?->employee_name }}</strong><span class="ol-state">{{ $stateText($s) }}</span>@if ($s->note && $internal)<q>“{{ $s->note }}”</q>@endif</div>
                                    </li>
                                @endforeach
                            @else
                                @foreach (array_values($l->approver_ids ?? []) as $i => $id)
                                    <li>
                                        <span class="ba-num" aria-hidden="true">{{ $i + 1 }}</span>
                                        <div><strong>{{ $planned[$id] ?? 'Karyawan tidak ditemukan' }}</strong><span class="ol-state">{{ $l->status === 'Revision' ? 'Mulai lagi saat diajukan ulang' : 'Menunggu diajukan' }}</span></div>
                                    </li>
                                @endforeach
                            @endif
                        </ol>
                        @if ($internal && ($previous->isNotEmpty() || ($l->status === 'Revision' && $current->isNotEmpty())))
                            <details class="ol-prev">
                                <summary>Riwayat pengajuan sebelumnya</summary>
                                @foreach ($l->status === 'Revision' ? $rounds : $previous as $round => $steps)
                                    <p style="margin:8px 0 2px"><strong>Pengajuan ke-{{ $round }}</strong></p>
                                    @foreach ($steps as $s)<div>{{ $s->sequence }}. {{ $s->employee?->employee_name }}: {{ $stateText($s) }}{{ $s->note ? ', "' . $s->note . '"' : '' }}</div>@endforeach
                                @endforeach
                            </details>
                        @endif
                    </section>

                    @if ($l->notes && $canManage)
                        <section class="pr-panel" aria-labelledby="h-notes">
                            <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-notes">Catatan internal</h2></div></div>
                            <p class="sk-text" style="margin:0">{{ $l->notes }}</p>
                        </section>
                    @endif

                    @if ($internal)
                    <section class="pr-panel" aria-labelledby="h-log">
                        <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-log">Riwayat aktivitas</h2></div></div>
                        @if ($activities->isEmpty())
                            <p class="sk-empty">Belum ada riwayat.</p>
                        @else
                            <ol class="sk-log">
                                @foreach ($activities as $a)<li>{{ $a->description }}<time datetime="{{ $a->created_at?->toIso8601String() }}">{{ $jam($a->created_at) }}</time></li>@endforeach
                            </ol>
                        @endif
                    </section>
                    @endif
                </aside>
            </div>
        </section>
    </div>
@endsection

@include('pages.offering-letter._swal')

@push('scripts')
    <script>
        // Karyawan pemilik: tombol saran mengisi pilihan, lalu konfirmasi lewat form
        document.querySelectorAll('[data-link-employee]').forEach(b => b.addEventListener('click', () => {
            const sel = document.getElementById('link-employee');
            sel.value = b.dataset.linkEmployee;
            document.getElementById('link-form').requestSubmit();
        }));

        // Unggah PDF bertanda tangan: cek format & ukuran di browser dulu (batas upload server bisa lebih kecil dari pesan error Laravel)
        document.querySelectorAll('form.ol-upload').forEach(form => {
            const input = form.querySelector('input[type=file]');
            const text = form.querySelector('.ol-drop-text');
            const btn = form.querySelector('button[type=submit]');
            const maxKb = +form.dataset.maxKb;
            const reset = () => { input.value = ''; text.textContent = text.dataset.empty; btn.disabled = true; form.classList.remove('has-file'); };
            input.addEventListener('change', () => {
                const f = input.files[0];
                if (!f) return reset();
                const isPdf = f.type === 'application/pdf' || /\.pdf$/i.test(f.name);
                const error = !isPdf ? 'File harus berformat PDF.' : (f.size > maxKb * 1024 ? `Ukuran file ${(f.size / 1048576).toFixed(1).replace('.', ',')} MB, maksimal ${maxKb / 1024} MB.` : null);
                if (error) {
                    reset();
                    return Swal.fire({ icon: 'error', title: 'File tidak bisa dipakai', text: error });
                }
                text.textContent = `${f.name} (${f.size >= 1048576 ? (f.size / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(f.size / 1024)) + ' KB'})`;
                btn.disabled = false;
                form.classList.add('has-file');
            });
        });
    </script>
@endpush
