@extends('layouts.app')
@section('title', $memo->subject)
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    @include('pages.Documenttype._styles')
    @include('pages.BeritaAcara._list_styles')
@endpush

@section('main')
    @php
        $dt = fn($d) => $d ? $d->copy()->timezone(config('app.timezone'))->locale('id')->translatedFormat('d M Y, H:i') : '-';
        $to = $memo->recipients->where('role', 'to');
        $cc = $memo->recipients->where('role', 'cc');
        $person = fn($r) => $r->employee?->employee_name . (($titles[$r->employee_id] ?? null) ? ', ' . $titles[$r->employee_id] : '');
    @endphp
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>Dokumen</li><li><a href="{{ route('memo.index', $type) }}">{{ $memo->type_label }}</a></li><li aria-current="page">Detail</li></ol>
                    <h1 class="pr-title">{{ $memo->subject }}</h1>
                    <p class="pr-lede">
                        <span class="ba-st is-{{ $memo->status }}">{{ $memo->status_label }}</span>
                        @if (in_array($memo->status, \App\Models\Memo::IN_APPROVAL, true) && $step)
                            {{ $steps->where('status', 'approved')->count() }} dari {{ $steps->count() }} menyetujui, menunggu {{ $step->employee?->employee_name }} sejak {{ $step->updated_at?->locale('id')->diffForHumans() }}.
                        @endif
                        {{ $memo->type_label }}, nomor {{ $memo->document_number }}{{ $memo->round > 1 ? ', pengajuan ke-' . $memo->round : '' }}
                    </p>
                </div>
                <div class="pr-actions">
                    @if ($memo->status === 'approved')
                        <a href="{{ route('memo.pdf', [$type, $memo->id]) }}" class="pr-btn pr-btn-primary"><i class="fas fa-file-pdf" aria-hidden="true"></i> Unduh PDF</a>
                    @endif
                    @if ($isOwner && $memo->status === 'revision')
                        <a href="{{ route('memo.edit', [$type, $memo->id]) }}" class="pr-btn pr-btn-primary"><i class="fas fa-pen" aria-hidden="true"></i> Revisi dan ajukan ulang</a>
                    @endif
                    @if ($isOwner && in_array($memo->status, ['pending', 'in_review', 'revision'], true))
                        <form method="POST" action="{{ route('memo.cancel', [$type, $memo->id]) }}" id="cancel-form">@csrf
                            <button type="submit" class="pr-btn ba-danger">Batalkan</button>
                        </form>
                    @endif
                </div>
            </header>

            @if (session('success'))<p class="bl-notice is-ok" role="status">{{ session('success') }}</p>@endif
            @if ($errors->any())
                <div class="emp-errors" role="alert"><strong>Belum bisa diproses.</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif

            <div class="dt-layout">
                <div>
                    @if ($myTurn)
                        <section class="pr-panel" aria-labelledby="h-act">
                            <div class="pr-panel-head">
                                <div>
                                    <h2 class="pr-panel-title" id="h-act">Giliran Anda menyetujui</h2>
                                    <span class="pr-panel-sub">Anda approver ke-{{ $step->sequence }} dari {{ $steps->count() }}. Baca isinya di bawah sebelum menyetujui.</span>
                                </div>
                            </div>
                            <form method="POST" action="{{ route('memo.approve', [$type, $memo->id]) }}" id="approve-form" class="ba-action" style="border-top:0" novalidate>
                                @csrf
                                <h3>Setujui dan tandatangani</h3>
                                @include('pages.Appraisal._signature', ['padId' => 'memo-pad'])
                                <label for="approve-note" class="sr-only">Catatan persetujuan</label>
                                <input type="text" id="approve-note" name="note" maxlength="1000" class="emp-input" placeholder="Catatan (opsional)">
                                <div><button type="submit" class="pr-btn pr-btn-primary"><i class="fas fa-signature" aria-hidden="true"></i> Setujui dan tandatangani</button></div>
                            </form>
                            <form method="POST" action="{{ route('memo.return', [$type, $memo->id]) }}" id="return-form" class="ba-action">
                                @csrf
                                <h3>Atau kembalikan ke pengaju</h3>
                                <label for="return-note" class="sr-only">Alasan dikembalikan</label>
                                <textarea id="return-note" name="note" rows="3" maxlength="1000" class="ba-textarea @error('note') is-invalid @enderror" style="min-height:80px"
                                    placeholder="Tulis apa yang perlu diperbaiki. Persetujuan dimulai lagi dari approver pertama setelah direvisi.">{{ old('note') }}</textarea>
                                @error('note')<span class="emp-error">{{ $message }}</span>@enderror
                                <div><button type="submit" class="pr-btn ba-danger"><i class="fas fa-rotate-left" aria-hidden="true"></i> Kembalikan untuk revisi</button></div>
                            </form>
                        </section>
                    @endif

                    <section class="pr-panel" aria-labelledby="h-isi">
                        <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-isi">Isi memo</h2></div></div>
                        <div class="ba-content">
                            <dl class="ba-facts">
                                <div><dt>Dari</dt><dd>{{ $memo->employee?->employee_name }}@if ($titles[$memo->employee_id] ?? null), {{ $titles[$memo->employee_id] }}@endif</dd></div>
                                <div><dt>Diajukan</dt><dd>{{ $dt($memo->submitted_at) }}</dd></div>
                                @if ($type === 'external')
                                    <div><dt>Kepada</dt><dd>{{ $memo->to_text }}</dd></div>
                                    <div><dt>Email tujuan</dt><dd>{{ $memo->externalRecipients->pluck('email')->implode(', ') }}</dd></div>
                                @else
                                    <div><dt>Kepada</dt><dd>{{ $to->map($person)->implode('; ') ?: '-' }}</dd></div>
                                @endif
                                @if ($cc->isNotEmpty())<div><dt>Tembusan</dt><dd>{{ $cc->map($person)->implode('; ') }}</dd></div>@endif
                            </dl>
                            {{-- HTML sudah dibersihkan (App\Support\RichText) --}}
                            <div class="ba-body ba-rich">{!! $memo->bodyHtml() !!}</div>
                        </div>
                    </section>

                    @if ($memo->status === 'approved' && ($isOwner || auth()->user()->can(\App\Models\Memo::TYPES[$type]['manage'])))
                        <section class="pr-panel" aria-labelledby="h-sent">
                            <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-sent">Pengiriman</h2><span class="pr-panel-sub">Email masuk antrian saat memo disetujui semua approver.</span></div></div>
                            <ul class="ba-people">
                                @foreach ($memo->externalRecipients as $e)
                                    <li><span>{{ $e->email }}</span><small>{{ $e->queued_at ? 'Dikirim ' . $dt($e->queued_at) . ', PDF terlampir' : 'Belum dikirim' }}</small></li>
                                @endforeach
                                @foreach ($memo->recipients as $r)
                                    <li><span>{{ $r->employee?->employee_name }} ({{ $r->role === 'to' ? 'kepada' : 'tembusan' }})</span>
                                        <small>{{ $r->read_at ? 'Dibaca ' . $dt($r->read_at) : ($r->employee?->company_email ? 'Belum dibaca' : 'Tanpa email kantor, belum dibaca') }}</small></li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                </div>

                <aside>
                    <section class="pr-panel" aria-labelledby="h-steps">
                        <div class="pr-panel-head">
                            <div>
                                <h2 class="pr-panel-title" id="h-steps">Persetujuan</h2>
                                <span class="pr-panel-sub">{{ $steps->where('status', 'approved')->count() }} dari {{ $steps->count() }} sudah menyetujui</span>
                            </div>
                        </div>
                        <ol class="ba-steps">
                            @foreach ($steps as $s)
                                <li class="ba-step is-{{ $s->status }}">
                                    <span class="ba-num">{{ $s->sequence }}</span>
                                    <div>
                                        <div class="ba-step-head">
                                            <span class="ba-step-name">{{ $s->employee?->employee_name }}</span>
                                            <span class="ba-st is-{{ $s->status }}">{{ $s->status_label }}</span>
                                        </div>
                                        <span class="ba-step-sub">{{ $titles[$s->employee_id] ?? '' }}@if ($s->acted_at), {{ $dt($s->acted_at) }}@endif</span>
                                        @if ($s->status === 'approved' && $s->signature_path)
                                            <img src="{{ route('memo.signature', [$type, $memo->id, $s->id]) }}" alt="Tanda tangan {{ $s->employee?->employee_name }}" class="ba-sign" loading="lazy">
                                        @endif
                                        @if ($s->note)<p class="ba-step-note">{{ $s->note }}</p>@endif
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                        @if ($history->isNotEmpty())
                            <details style="padding:0 var(--pr-space-lg) var(--pr-space-md)">
                                <summary style="cursor:pointer;font-size:var(--pr-text-sm);font-weight:600">Riwayat pengajuan sebelumnya</summary>
                                @foreach ($history as $r => $rows)
                                    <p class="emp-help" style="margin-top:var(--pr-space-sm)">Pengajuan ke-{{ $r }}</p>
                                    <ul class="ba-people" style="padding:0">
                                        @foreach ($rows as $s)
                                            <li style="padding:2px 0"><span>{{ $s->sequence }}. {{ $s->employee?->employee_name }}@if ($s->note): {{ $s->note }}@endif</span><small>{{ $s->status_label }}</small></li>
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
                                @foreach ($activities as $a)
                                    <li class="is-{{ $a->event }}"><span class="ba-log-text">{{ $a->description }}</span><time datetime="{{ $a->created_at?->toIso8601String() }}">{{ $dt($a->created_at) }}</time></li>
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
            @if (session('success'))
                Swal.fire({ icon: 'success', title: 'Berhasil', text: @json(session('success')) });
            @endif

            const approve = document.getElementById('approve-form');
            if (approve) approve.addEventListener('submit', function (e) {
                e.preventDefault();
                const pad = window.apPads && window.apPads['memo-pad'];
                if (pad && !pad.commit()) return Swal.fire({ icon: 'error', title: 'Gambar tanda tangan dulu', text: 'Tanda tangan dibutuhkan untuk menyetujui.' });
                Swal.fire({
                    icon: 'question', title: 'Setujui memo ini?', text: 'Tanda tangan Anda akan tercantum di memo.',
                    showCancelButton: true, confirmButtonText: 'Setujui', cancelButtonText: 'Batal', confirmButtonColor: '#4f46e5',
                }).then(r => { if (r.isConfirmed) { approve.querySelector('button[type=submit]').disabled = true; approve.submit(); } });
            });

            const ret = document.getElementById('return-form');
            if (ret) ret.addEventListener('submit', function (e) {
                e.preventDefault();
                const note = document.getElementById('return-note');
                if (note.value.trim().length < 5) { note.focus(); return Swal.fire({ icon: 'error', title: 'Tulis alasan pengembalian', text: 'Minimal 5 karakter.' }); }
                Swal.fire({
                    icon: 'warning', title: 'Kembalikan ke pengaju?', text: 'Persetujuan dimulai lagi dari approver pertama setelah direvisi.',
                    showCancelButton: true, confirmButtonText: 'Kembalikan', cancelButtonText: 'Batal', confirmButtonColor: '#b45309',
                }).then(r => { if (r.isConfirmed) ret.submit(); });
            });

            const cancel = document.getElementById('cancel-form');
            if (cancel) cancel.addEventListener('submit', function (e) {
                e.preventDefault();
                Swal.fire({
                    icon: 'warning', title: 'Batalkan memo?', text: 'Memo tidak bisa dilanjutkan setelah dibatalkan. Nomornya tetap tercatat.',
                    showCancelButton: true, confirmButtonText: 'Batalkan', cancelButtonText: 'Kembali', confirmButtonColor: '#b91c1c',
                }).then(r => { if (r.isConfirmed) cancel.submit(); });
            });
        })();
    </script>
@endpush
