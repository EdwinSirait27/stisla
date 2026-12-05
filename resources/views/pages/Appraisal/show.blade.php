@extends('layouts.app')
@section('title', 'Appraisal ' . ($appraisal->employee?->employee_name ?? ''))
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    @include('pages.Documenttype._styles')
    @include('pages.BeritaAcara._list_styles')
    @include('pages.Appraisal._styles')
@endpush

@section('main')
    @php
        $a = $appraisal;
        $fmt = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('d F Y') : '-';
        $dt = fn($d) => $d ? $d->copy()->timezone(config('app.timezone'))->locale('id')->translatedFormat('d M Y, H:i') : '-';
        $text = fn($v) => filled($v) ? '<p>' . e($v) . '</p>' : '<p class="is-empty">Belum diisi.</p>';
        $stepClass = ['waiting' => 'waiting', 'pending' => 'pending', 'approved' => 'approved', 'returned' => 'returned', 'voided' => 'voided'];
    @endphp
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>People</li><li><a href="{{ route('appraisal.index') }}">Appraisal</a></li><li aria-current="page">Detail</li></ol>
                    <h1 class="pr-title">{{ $a->employee?->employee_name }}</h1>
                    <p class="pr-lede">
                        <span class="ba-st is-{{ $a->status }}">{{ $a->status_label }}</span>
                        Nomor {{ $a->document_number }}, revisi {{ $a->revision_label }}. Periode {{ $a->period?->name }}.
                        @if ($a->status === 'pending' && $step)
                            Menunggu {{ $step->stage === 'manager' ? ($step->employee?->employee_name ?? 'atasan') : $step->stage_label }} sejak {{ $step->updated_at?->locale('id')->diffForHumans() }}.
                        @endif
                    </p>
                </div>
                <div class="pr-actions">
                    @if ($a->status === 'approved')
                        <a href="{{ route('appraisal.pdf', $a->id) }}" class="pr-btn pr-btn-primary"><i class="fas fa-file-arrow-down" aria-hidden="true"></i> Unduh PDF</a>
                    @endif
                    @if ($isOwner && $a->status === 'revision')
                        <a href="{{ route('appraisal.edit', $a->id) }}" class="pr-btn pr-btn-primary"><i class="fas fa-pen" aria-hidden="true"></i> Revisi dan ajukan ulang</a>
                    @endif
                    @if ($isOwner && in_array($a->status, ['pending', 'revision'], true))
                        <form method="POST" action="{{ route('appraisal.cancel', $a->id) }}" id="cancel-form">@csrf
                            <button type="submit" class="pr-btn ba-danger">Batalkan</button>
                        </form>
                    @endif
                </div>
            </header>

            @if (session('success'))<p class="bl-notice is-ok" role="status">{{ session('success') }}</p>@endif
            @if (session('error'))<p class="bl-notice is-warn" role="alert">{{ session('error') }}</p>@endif
            @if ($errors->any())
                <div class="emp-errors" role="alert">
                    <strong>Belum bisa diproses.</strong>
                    <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            <div class="dt-layout">
                <div>
                    <section class="pr-panel" aria-labelledby="h-id">
                        <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-id">Identitas</h2></div></div>
                        <div class="ap-sections">
                            <dl class="ba-facts">
                                <div><dt>Nama</dt><dd>{{ $a->employee?->employee_name }}</dd></div>
                                <div><dt>Nomor induk pegawai</dt><dd>{{ $a->employee?->employee_pengenal ?: '-' }}</dd></div>
                                <div><dt>Posisi</dt><dd>{{ $a->position_name ?: '-' }}</dd></div>
                                <div><dt>Dinilai berdasarkan posisi</dt><dd>{{ $a->rated_position_name ?: '-' }}</dd></div>
                                <div><dt>Tanggal dalam posisi</dt><dd>{{ $fmt($a->position_since) }}</dd></div>
                                <div><dt>Tanggal bergabung</dt><dd>{{ $fmt($a->join_date) }}</dd></div>
                                <div><dt>Tanggal penilaian terakhir</dt><dd>{{ $fmt($a->last_appraisal_date) }}</dd></div>
                                <div><dt>Tanggal penilaian</dt><dd>{{ $fmt($a->appraisal_date) }}</dd></div>
                                <div><dt>Berlaku tanggal</dt><dd>{{ $fmt($a->effective_date) }}</dd></div>
                            </dl>
                        </div>
                    </section>

                    {{-- Bagian IV dari karyawan selalu dibaca dulu --}}
                    <section class="pr-panel" aria-labelledby="h-iv">
                        <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-iv">Bagian IV: diskusi karyawan dan penilai</h2><span class="pr-panel-sub">Diisi karyawan.</span></div></div>
                        <div class="ap-sections">
                            <div class="ap-two">
                                <div class="ap-block"><h3>Target/tujuan</h3>{!! $text($a->career_target) !!}</div>
                                <div class="ap-block"><h3>Karir</h3>{!! $text($a->career_goal) !!}</div>
                            </div>
                            <div class="ap-block"><h3>Komentar karyawan</h3>{!! $text($a->employee_comment) !!}</div>
                        </div>
                    </section>

                    @if ($isAssessor)
                        {{-- Penilai: isi nilai, Bagian II, III, V lalu setujui dalam satu form --}}
                        <form method="POST" action="{{ route('appraisal.approve', $a->id) }}" id="approve-form" novalidate>
                            @csrf
                            <section class="pr-panel" aria-labelledby="h-i">
                                <div class="pr-panel-head">
                                    <div>
                                        <h2 class="pr-panel-title" id="h-i">Bagian I: penilaian faktor</h2>
                                        <span class="pr-panel-sub">Anda penilai. Pilih satu nilai per faktor: 1 = melampaui harapan, 5 = sangat perlu perbaikan.</span>
                                    </div>
                                </div>
                                <label class="ap-switch">
                                    <input type="hidden" name="include_supervisor" value="0">
                                    <input type="checkbox" name="include_supervisor" value="1" id="ap-spv" @checked(old('include_supervisor', $a->include_supervisor))>
                                    Nilai juga faktor "hanya supervisor" (karyawan ini memimpin orang lain)
                                </label>
                                @include('pages.Appraisal._factors', ['editable' => true])
                            </section>

                            <section class="pr-panel" aria-labelledby="h-ii">
                                <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-ii">Bagian II, III dan V</h2><span class="pr-panel-sub">Diisi penilai. Pisahkan poin dengan baris baru.</span></div></div>
                                <div class="emp-fields">
                                    <div class="ap-two">
                                        <div class="emp-field">
                                            <label for="improvement_areas">Bidang yang perlu ditingkatkan</label>
                                            <textarea id="improvement_areas" name="improvement_areas" maxlength="3000" class="ba-textarea ap-textarea @error('improvement_areas') is-invalid @enderror">{{ old('improvement_areas', $a->improvement_areas) }}</textarea>
                                        </div>
                                        <div class="emp-field">
                                            <label for="strengths">Bidang yang sudah sangat bagus</label>
                                            <textarea id="strengths" name="strengths" maxlength="3000" class="ba-textarea ap-textarea @error('strengths') is-invalid @enderror">{{ old('strengths', $a->strengths) }}</textarea>
                                        </div>
                                    </div>
                                    <div class="emp-field">
                                        <label for="development_plan">Bagian III: rencana pengembangan & pelatihan perorangan</label>
                                        <textarea id="development_plan" name="development_plan" maxlength="3000" class="ba-textarea ap-textarea @error('development_plan') is-invalid @enderror">{{ old('development_plan', $a->development_plan) }}</textarea>
                                    </div>
                                    <div class="emp-field">
                                        <label for="appraiser_comment">Bagian V: komentar dan rekomendasi penilai</label>
                                        <textarea id="appraiser_comment" name="appraiser_comment" maxlength="3000" class="ba-textarea ap-textarea @error('appraiser_comment') is-invalid @enderror">{{ old('appraiser_comment', $a->appraiser_comment) }}</textarea>
                                    </div>
                                    <div class="emp-fields dt-fields-2" style="padding:0">
                                        <div class="emp-field">
                                            <label for="rated_position_name">Dinilai berdasarkan posisi</label>
                                            <input type="text" id="rated_position_name" name="rated_position_name" maxlength="150" class="emp-input" value="{{ old('rated_position_name', $a->rated_position_name) }}">
                                        </div>
                                        <div class="emp-field">
                                            <label for="effective_date">Berlaku tanggal</label>
                                            <input type="date" id="effective_date" name="effective_date" class="emp-input" value="{{ old('effective_date', $a->effective_date?->toDateString()) }}">
                                        </div>
                                    </div>
                                </div>
                            </section>

                            <section class="pr-panel" aria-labelledby="h-act">
                                <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-act">Setujui sebagai {{ $step->stage_label }}</h2><span class="pr-panel-sub">Setelah disetujui, appraisal diteruskan ke tahap berikutnya.</span></div></div>
                                <div class="ba-action" style="border-top:0">
                                    @include('pages.Appraisal._signature', ['padId' => 'ap-pad-approve'])
                                    <label for="approve-note" class="sr-only">Catatan persetujuan</label>
                                    <input type="text" id="approve-note" name="note" maxlength="1000" class="emp-input" placeholder="Catatan (opsional)" value="{{ old('note') }}">
                                    <div><button type="submit" class="pr-btn pr-btn-primary"><i class="fas fa-signature" aria-hidden="true"></i> Simpan penilaian dan setujui</button></div>
                                </div>
                            </section>
                        </form>
                    @else
                        <section class="pr-panel" aria-labelledby="h-i">
                            <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-i">Bagian I: penilaian faktor</h2><span class="pr-panel-sub">{{ $a->appraisal_date ? 'Dinilai ' . $fmt($a->appraisal_date) . '.' : 'Belum dinilai. Nilai diisi penilai saat menyetujui.' }}</span></div></div>
                            @include('pages.Appraisal._factors', ['editable' => false])
                        </section>

                        <section class="pr-panel" aria-labelledby="h-ii">
                            <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-ii">Bagian II, III dan V</h2><span class="pr-panel-sub">Diisi penilai.</span></div></div>
                            <div class="ap-sections">
                                <div class="ap-two">
                                    <div class="ap-block"><h3>Bidang yang perlu ditingkatkan</h3>{!! $text($a->improvement_areas) !!}</div>
                                    <div class="ap-block"><h3>Bidang yang sudah sangat bagus</h3>{!! $text($a->strengths) !!}</div>
                                </div>
                                <div class="ap-block"><h3>Bagian III: rencana pengembangan & pelatihan perorangan</h3>{!! $text($a->development_plan) !!}</div>
                                <div class="ap-block"><h3>Bagian V: komentar dan rekomendasi penilai</h3>{!! $text($a->appraiser_comment) !!}</div>
                            </div>
                        </section>

                        @if ($canAct)
                            <section class="pr-panel" aria-labelledby="h-act">
                                <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-act">Giliran Anda menyetujui sebagai {{ $step->stage_label }}</h2><span class="pr-panel-sub">Baca penilaian di atas sebelum menyetujui.</span></div></div>
                                <form method="POST" action="{{ route('appraisal.approve', $a->id) }}" id="approve-form" class="ba-action" style="border-top:0" novalidate>
                                    @csrf
                                    @include('pages.Appraisal._signature', ['padId' => 'ap-pad-approve'])
                                    <label for="approve-note" class="sr-only">Catatan persetujuan</label>
                                    <input type="text" id="approve-note" name="note" maxlength="1000" class="emp-input" placeholder="Catatan (opsional)" value="{{ old('note') }}">
                                    <div><button type="submit" class="pr-btn pr-btn-primary"><i class="fas fa-signature" aria-hidden="true"></i> Setujui dan tandatangani</button></div>
                                </form>
                            </section>
                        @endif
                    @endif

                    @if ($canAct)
                        <section class="pr-panel" aria-labelledby="h-return">
                            <form method="POST" action="{{ route('appraisal.return', $a->id) }}" id="return-form" class="ba-action" style="border-top:0">
                                @csrf
                                <h3 id="h-return">Atau kembalikan ke karyawan</h3>
                                <label for="return-note" class="sr-only">Alasan dikembalikan</label>
                                <textarea id="return-note" name="return_note" rows="3" maxlength="1000" class="ba-textarea @error('return_note') is-invalid @enderror" style="min-height:80px"
                                    placeholder="Tulis apa yang perlu diperbaiki. Nomor revisi naik dan persetujuan dimulai lagi dari langkah pertama.">{{ old('return_note') }}</textarea>
                                @error('return_note')<span class="emp-error">{{ $message }}</span>@enderror
                                <div><button type="submit" class="pr-btn ba-danger"><i class="fas fa-rotate-left" aria-hidden="true"></i> Kembalikan untuk revisi</button></div>
                            </form>
                        </section>
                    @endif
                </div>

                <aside>
                    <section class="pr-panel" aria-labelledby="h-steps">
                        <div class="pr-panel-head">
                            <div>
                                <h2 class="pr-panel-title" id="h-steps">Persetujuan</h2>
                                <span class="pr-panel-sub">{{ $steps->where('status', 'approved')->count() }} dari {{ $steps->count() }} tahap disetujui</span>
                            </div>
                        </div>
                        <ol class="ba-steps">
                            <li class="ba-step is-approved">
                                <span class="ba-num">0</span>
                                <div>
                                    <div class="ba-step-head"><span class="ba-step-name">{{ $a->employee?->employee_name }}</span><span class="ap-stage">Karyawan</span></div>
                                    <span class="ba-step-sub">Diajukan {{ $dt($a->submitted_at) }}</span>
                                    @if ($a->submitter_signature_path)
                                        <img src="{{ route('appraisal.signature', [$a->id, 'employee']) }}" alt="Tanda tangan {{ $a->employee?->employee_name }}" class="ba-sign" loading="lazy">
                                    @endif
                                </div>
                            </li>
                            @foreach ($steps as $s)
                                <li class="ba-step is-{{ $stepClass[$s->status] ?? 'waiting' }}">
                                    <span class="ba-num">{{ $s->sequence }}</span>
                                    <div>
                                        <div class="ba-step-head">
                                            <span class="ba-step-name">{{ $s->employee?->employee_name ?? ($s->stage === 'manager' ? 'Atasan' : 'Siapa saja yang berwenang') }}</span>
                                            <span class="ba-st is-{{ $stepClass[$s->status] ?? 'waiting' }}">{{ $s->status_label }}</span>
                                        </div>
                                        <span class="ba-step-sub"><span class="ap-stage">{{ $s->stage_label }}{{ $s->sequence === 1 ? ' (penilai)' : '' }}</span>@if ($s->position_name), {{ $s->position_name }}@endif @if ($s->acted_at), {{ $dt($s->acted_at) }}@endif</span>
                                        @if ($s->status === 'approved' && $s->signature_path)
                                            <img src="{{ route('appraisal.signature', [$a->id, $s->id]) }}" alt="Tanda tangan {{ $s->employee?->employee_name }}" class="ba-sign" loading="lazy">
                                        @endif
                                        @if ($s->note)<p class="ba-step-note">{{ $s->note }}</p>@endif
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                        @if ($history->isNotEmpty())
                            <details style="padding:0 var(--pr-space-lg) var(--pr-space-md)">
                                <summary style="cursor:pointer;font-size:var(--pr-text-sm);font-weight:600">Riwayat revisi sebelumnya</summary>
                                @foreach ($history as $rev => $rows)
                                    <p class="emp-help" style="margin-top:var(--pr-space-sm)">Revisi {{ str_pad($rev, 2, '0', STR_PAD_LEFT) }}</p>
                                    <ul class="ba-people" style="padding:0">
                                        @foreach ($rows as $s)
                                            <li style="padding:2px 0"><span>{{ $s->stage_label }}: {{ $s->employee?->employee_name ?? '-' }}@if ($s->note): {{ $s->note }}@endif</span><small>{{ $s->status_label }}</small></li>
                                        @endforeach
                                    </ul>
                                @endforeach
                            </details>
                        @endif
                    </section>

                    <section class="pr-panel" aria-labelledby="h-activity">
                        <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-activity">Riwayat aktivitas</h2></div></div>
                        @if ($activities->isEmpty())
                            <p class="emp-help" style="padding:0 var(--pr-space-lg) var(--pr-space-md)">Belum ada aktivitas tercatat.</p>
                        @else
                            <ol class="ba-log">
                                @foreach ($activities as $log)
                                    <li class="is-{{ $log->event }}">
                                        <span class="ba-log-text">{{ $log->description }}</span>
                                        <time datetime="{{ $log->created_at?->toIso8601String() }}">{{ $dt($log->created_at) }}</time>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </section>
                </aside>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        (function () {
            // ── Penilai: nilai per baris & rata-rata langsung terlihat ──
            const table = document.getElementById('ap-factors');
            const spv = document.getElementById('ap-spv');
            const overall = document.getElementById('ap-overall');
            const recalc = () => {
                if (!table || !spv) return;
                let sum = 0, weights = 0;
                table.querySelectorAll('tbody tr[data-weight]').forEach(tr => {
                    const skip = tr.hasAttribute('data-spv') && !spv.checked;
                    tr.classList.toggle('is-skip', skip);
                    tr.querySelectorAll('input[type=radio]').forEach(r => r.disabled = skip);
                    const checked = tr.querySelector('input[type=radio]:checked');
                    tr.querySelector('[data-score-cell]').textContent = checked && !skip ? Number(checked.value).toFixed(2) : '-';
                    if (checked && !skip) { const w = parseFloat(tr.dataset.weight) || 1; sum += checked.value * w; weights += w; }
                });
                const avg = weights ? Math.round(sum / weights * 100) / 100 : null;
                overall.textContent = avg ? avg.toFixed(2) : '-';
                let marked = false;
                document.querySelectorAll('#ap-grades li').forEach(li => {
                    const on = avg !== null && !marked && avg <= parseFloat(li.dataset.max);
                    li.classList.toggle('is-on', on);
                    if (on) marked = true;
                });
            };
            if (table && spv) {
                table.addEventListener('change', recalc);
                spv.addEventListener('change', recalc);
                recalc();
            }

            const approve = document.getElementById('approve-form');
            if (approve) approve.addEventListener('submit', function (e) {
                e.preventDefault();
                if (table && spv) {
                    const unrated = [...table.querySelectorAll('tbody tr[data-weight]')].filter(tr => !tr.classList.contains('is-skip') && !tr.querySelector('input[type=radio]:checked'));
                    if (unrated.length) {
                        unrated[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return Swal.fire({ icon: 'error', title: 'Masih ada faktor yang belum dinilai', text: unrated.length + ' faktor belum diberi nilai.' });
                    }
                    const empty = ['improvement_areas', 'strengths', 'development_plan', 'appraiser_comment'].map(id => document.getElementById(id)).find(el => !el.value.trim());
                    if (empty) { empty.focus(); return Swal.fire({ icon: 'error', title: 'Lengkapi Bagian II, III dan V', text: 'Semua isian penilai wajib diisi.' }); }
                }
                const pad = window.apPads && window.apPads['ap-pad-approve'];
                if (pad && !pad.commit()) return Swal.fire({ icon: 'error', title: 'Gambar tanda tangan dulu', text: 'Tanda tangan dibutuhkan untuk menyetujui.' });
                Swal.fire({
                    icon: 'question', title: 'Setujui appraisal ini?', text: 'Tanda tangan Anda akan tercantum di dokumen.',
                    showCancelButton: true, confirmButtonText: 'Setujui', cancelButtonText: 'Batal', confirmButtonColor: '#4f46e5',
                }).then(r => { if (r.isConfirmed) { approve.querySelector('button[type=submit]').disabled = true; approve.submit(); } });
            });

            const ret = document.getElementById('return-form');
            if (ret) ret.addEventListener('submit', function (e) {
                e.preventDefault();
                const note = document.getElementById('return-note');
                if (note.value.trim().length < 5) { note.focus(); return Swal.fire({ icon: 'error', title: 'Tulis alasan pengembalian', text: 'Minimal 5 karakter.' }); }
                Swal.fire({
                    icon: 'warning', title: 'Kembalikan ke karyawan?', text: 'Nomor revisi akan naik dan persetujuan dimulai lagi dari langkah pertama setelah direvisi.',
                    showCancelButton: true, confirmButtonText: 'Kembalikan', cancelButtonText: 'Batal', confirmButtonColor: '#b45309',
                }).then(r => { if (r.isConfirmed) ret.submit(); });
            });

            const cancel = document.getElementById('cancel-form');
            if (cancel) cancel.addEventListener('submit', function (e) {
                e.preventDefault();
                Swal.fire({
                    icon: 'warning', title: 'Batalkan appraisal?', text: 'Appraisal tidak bisa dilanjutkan setelah dibatalkan. Nomornya tetap tercatat.',
                    showCancelButton: true, confirmButtonText: 'Batalkan', cancelButtonText: 'Kembali', confirmButtonColor: '#b91c1c',
                }).then(r => { if (r.isConfirmed) cancel.submit(); });
            });
        })();
    </script>
@endpush
