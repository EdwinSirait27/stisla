@extends('layouts.app')
@section('title', 'KPI ' . ($kpi->employee?->employee_name ?? ''))
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    @include('pages.Documenttype._styles')
    @include('pages.BeritaAcara._list_styles')
    @include('pages.Kpi._styles')
@endpush

@section('main')
    @php
        $fmtDate = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('d M Y') : '-';
        $dt = fn($d) => $d ? $d->copy()->timezone(config('app.timezone'))->locale('id')->translatedFormat('d M Y, H:i') : '-';
        $stColor = ['draft' => 'waiting', 'pending' => 'pending', 'revision' => 'revision', 'approved' => 'approved', 'cancelled' => 'cancelled'];
    @endphp
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>People</li><li><a href="{{ route('kpi.index') }}">KPI</a></li><li aria-current="page">Detail</li></ol>
                    <h1 class="pr-title">{{ $kpi->employee?->employee_name }}</h1>
                    <p class="pr-lede">
                        <span class="ba-st is-{{ $stColor[$kpi->status] ?? 'pending' }}">{{ $kpi->status_label }}</span>
                        Nomor {{ $kpi->document_number }}{{ $kpi->revision_number ? ', revisi ' . $kpi->revision_label : '' }}. Periode {{ $kpi->period?->name }}.
                        @if ($kpi->status === 'pending' && $step)
                            Menunggu {{ $step->stage === 'manager' ? ($step->employee?->employee_name ?? 'atasan') : 'HR' }} sejak {{ $step->updated_at?->locale('id')->diffForHumans() }}.
                        @endif
                    </p>
                </div>
                <div class="pr-actions">
                    @if ($kpi->status === 'approved')
                        <a href="{{ route('kpi.pdf', $kpi->id) }}" class="pr-btn pr-btn-primary"><i class="fas fa-file-arrow-down" aria-hidden="true"></i> Unduh PDF</a>
                    @endif
                    @if ($isOwner && $kpi->isEditable())
                        <a href="{{ route('kpi.edit', $kpi->id) }}" class="pr-btn pr-btn-primary"><i class="fas fa-pen" aria-hidden="true"></i> {{ $kpi->status === 'draft' ? 'Lanjutkan pengisian' : 'Revisi dan ajukan ulang' }}</a>
                    @endif
                    @if ($isOwner && in_array($kpi->status, ['draft', 'pending', 'revision'], true))
                        <form method="POST" action="{{ route('kpi.cancel', $kpi->id) }}" id="cancel-form">@csrf<button type="submit" class="pr-btn ba-danger">Batalkan</button></form>
                    @endif
                </div>
            </header>

            @if (session('success'))<p class="bl-notice is-ok" role="status">{{ session('success') }}</p>@endif
            @if (session('error'))<p class="bl-notice is-warn" role="alert">{{ session('error') }}</p>@endif
            @if ($errors->any())
                <div class="emp-errors" role="alert"><strong>Belum bisa diproses.</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif

            <div class="dt-layout">
                <div>
                    <section class="pr-panel" aria-labelledby="h-id">
                        <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-id">Ringkasan</h2></div></div>
                        <div class="ap-sections">
                            <dl class="ba-facts">
                                <div><dt>Nama</dt><dd>{{ $kpi->employee?->employee_name }}</dd></div>
                                <div><dt>Nomor induk pegawai</dt><dd>{{ $kpi->employee?->employee_pengenal ?: '-' }}</dd></div>
                                <div><dt>Position</dt><dd>{{ $kpi->position_name ?: '-' }}</dd></div>
                                <div><dt>Periode</dt><dd>{{ $kpi->period?->name }}: {{ $fmtDate($kpi->period?->start_date) }} s/d {{ $fmtDate($kpi->period?->end_date) }}</dd></div>
                                <div><dt>Nilai akhir</dt><dd><strong>{{ $kpi->total_score !== null ? number_format($kpi->total_score, 2, ',', '.') : '-' }}</strong> {{ $kpi->grade }}</dd></div>
                            </dl>
                        </div>
                    </section>

                    <section class="pr-panel" aria-labelledby="h-items">
                        <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-items">Target dan realisasi</h2><span class="pr-panel-sub">Diisi karyawan, dihitung otomatis.</span></div></div>
                        @include('pages.Kpi._items', ['editable' => false])
                        @if ($kpi->employee_note)
                            <div class="ap-sections"><div class="ap-block"><h3>Catatan karyawan</h3><p>{{ $kpi->employee_note }}</p></div></div>
                        @endif
                    </section>

                    @if ($canAct)
                        <section class="pr-panel" aria-labelledby="h-act">
                            <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-act">Giliran Anda menyetujui sebagai {{ $step->stage_label }}</h2><span class="pr-panel-sub">Periksa target dan realisasi di atas. Kalau ada yang tidak sesuai, kembalikan ke karyawan.</span></div></div>
                            <form method="POST" action="{{ route('kpi.approve', $kpi->id) }}" id="approve-form" class="ba-action" style="border-top:0" novalidate>
                                @csrf
                                @include('pages.Appraisal._signature', ['padId' => 'kp-pad-approve'])
                                <label for="approve-note" class="sr-only">Catatan persetujuan</label>
                                <input type="text" id="approve-note" name="note" maxlength="1000" class="emp-input" placeholder="Catatan (opsional)" value="{{ old('note') }}">
                                <div><button type="submit" class="pr-btn pr-btn-primary"><i class="fas fa-signature" aria-hidden="true"></i> Setujui dan tandatangani</button></div>
                            </form>
                            <form method="POST" action="{{ route('kpi.return', $kpi->id) }}" id="return-form" class="ba-action">
                                @csrf
                                <h3>Atau kembalikan ke karyawan</h3>
                                <label for="return-note" class="sr-only">Alasan dikembalikan</label>
                                <textarea id="return-note" name="return_note" rows="3" maxlength="1000" class="ba-textarea @error('return_note') is-invalid @enderror" style="min-height:80px"
                                    placeholder="Tulis apa yang perlu diperbaiki, misalnya target atau realisasi yang tidak sesuai.">{{ old('return_note') }}</textarea>
                                @error('return_note')<span class="emp-error">{{ $message }}</span>@enderror
                                <div><button type="submit" class="pr-btn ba-danger"><i class="fas fa-rotate-left" aria-hidden="true"></i> Kembalikan untuk revisi</button></div>
                            </form>
                        </section>
                    @endif
                </div>

                <aside>
                    <section class="pr-panel" aria-labelledby="h-steps">
                        <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-steps">Persetujuan</h2><span class="pr-panel-sub">{{ $steps->where('status', 'approved')->count() }} dari {{ $steps->count() }} tahap disetujui</span></div></div>
                        @if ($steps->isEmpty())
                            <p class="emp-help" style="padding:0 var(--pr-space-lg) var(--pr-space-md)">Belum diajukan.</p>
                        @else
                            <ol class="ba-steps">
                                <li class="ba-step is-approved">
                                    <span class="ba-num">0</span>
                                    <div>
                                        <div class="ba-step-head"><span class="ba-step-name">{{ $kpi->employee?->employee_name }}</span><span class="ap-stage">Karyawan</span></div>
                                        <span class="ba-step-sub">Diajukan {{ $dt($kpi->submitted_at) }}</span>
                                        @if ($kpi->submitter_signature_path)
                                            <img src="{{ route('kpi.signature', [$kpi->id, 'employee']) }}" alt="Tanda tangan {{ $kpi->employee?->employee_name }}" class="ba-sign" loading="lazy">
                                        @endif
                                    </div>
                                </li>
                                @foreach ($steps as $s)
                                    <li class="ba-step is-{{ $s->status }}">
                                        <span class="ba-num">{{ $s->sequence }}</span>
                                        <div>
                                            <div class="ba-step-head">
                                                <span class="ba-step-name">{{ $s->employee?->employee_name ?? 'Siapa saja yang berwenang' }}</span>
                                                <span class="ba-st is-{{ $s->status }}">{{ $s->status_label }}</span>
                                            </div>
                                            <span class="ba-step-sub"><span class="ap-stage">{{ $s->stage_label }}</span>@if ($s->position_name), {{ $s->position_name }}@endif @if ($s->acted_at), {{ $dt($s->acted_at) }}@endif</span>
                                            @if ($s->status === 'approved' && $s->signature_path)
                                                <img src="{{ route('kpi.signature', [$kpi->id, $s->id]) }}" alt="Tanda tangan {{ $s->employee?->employee_name }}" class="ba-sign" loading="lazy">
                                            @endif
                                            @if ($s->note)<p class="ba-step-note">{{ $s->note }}</p>@endif
                                        </div>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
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
                                    <li class="is-{{ $log->event }}"><span class="ba-log-text">{{ $log->description }}</span><time datetime="{{ $log->created_at?->toIso8601String() }}">{{ $dt($log->created_at) }}</time></li>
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
            const approve = document.getElementById('approve-form');
            if (approve) approve.addEventListener('submit', function (e) {
                e.preventDefault();
                const pad = window.apPads && window.apPads['kp-pad-approve'];
                if (pad && !pad.commit()) return Swal.fire({ icon: 'error', title: 'Gambar tanda tangan dulu', text: 'Tanda tangan dibutuhkan untuk menyetujui.' });
                Swal.fire({
                    icon: 'question', title: 'Setujui KPI ini?', text: 'Tanda tangan Anda akan tercantum di dokumen.',
                    showCancelButton: true, confirmButtonText: 'Setujui', cancelButtonText: 'Batal', confirmButtonColor: '#4f46e5',
                }).then(r => { if (r.isConfirmed) { approve.querySelector('button[type=submit]').disabled = true; approve.submit(); } });
            });

            const ret = document.getElementById('return-form');
            if (ret) ret.addEventListener('submit', function (e) {
                e.preventDefault();
                const note = document.getElementById('return-note');
                if (note.value.trim().length < 5) { note.focus(); return Swal.fire({ icon: 'error', title: 'Tulis alasan pengembalian', text: 'Minimal 5 karakter.' }); }
                Swal.fire({
                    icon: 'warning', title: 'Kembalikan ke karyawan?', text: 'Nomor revisi naik dan persetujuan dimulai lagi dari langkah pertama setelah direvisi.',
                    showCancelButton: true, confirmButtonText: 'Kembalikan', cancelButtonText: 'Batal', confirmButtonColor: '#b45309',
                }).then(r => { if (r.isConfirmed) ret.submit(); });
            });

            const cancel = document.getElementById('cancel-form');
            if (cancel) cancel.addEventListener('submit', function (e) {
                e.preventDefault();
                Swal.fire({
                    icon: 'warning', title: 'Batalkan KPI?', text: 'KPI ini tidak bisa dilanjutkan. Nomornya tetap tercatat.',
                    showCancelButton: true, confirmButtonText: 'Batalkan', cancelButtonText: 'Kembali', confirmButtonColor: '#b91c1c',
                }).then(r => { if (r.isConfirmed) cancel.submit(); });
            });
        })();
    </script>
@endpush
