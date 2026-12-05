@extends('layouts.app')
@section('title', 'Offering letter')
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    @include('pages.offering-letter._styles')
@endpush

@php
    $tgl = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('d M Y') : '-';
    $badge = fn($l) => match ($l->status) {
        'Draft' => 'is-draft', 'Revision' => 'is-returned',
        'Pending' => 'is-waiting', 'Issued' => 'is-approved', 'Cancelled' => 'is-cancelled', default => '',
    };
    $views = $ownerOnly ? ['' => 'Offering letter saya'] : array_filter([
        '' => 'Semua',
        'my_turn' => $canApprove ? 'Giliran saya' : null,
        'Pending' => 'Menunggu', 'Revision' => 'Dikembalikan', 'Draft' => $viewAll ? 'Draft' : null, 'Issued' => 'Terbit', 'Cancelled' => 'Dibatalkan',
        'activity' => $viewAll ? 'Riwayat aktivitas' : null,
    ], fn($v) => $v !== null);
    $filtered = request()->filled('q') || request()->filled('type') || request()->filled('company');
@endphp

@section('main')
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>Contracts</li><li aria-current="page">Offering letter</li></ol>
                    <h1 class="pr-title">Offering letter</h1>
                    @if ($ownerOnly)
                        <p class="pr-lede">Offering letter atas nama Anda. Unduh PDF-nya, lalu unggah kembali setelah ditandatangani.</p>
                    @elseif (!$viewAll)
                        <p class="pr-lede">Offering letter yang mencantumkan Anda sebagai approver{{ $canApprove && auth()->user()->can('ViewOfferingLetter') ? ', dan offering letter atas nama Anda' : '' }}.</p>
                    @else
                        <p class="pr-lede">Surat penawaran kerja untuk kandidat DW dan On Job Training yang belum menjadi karyawan. Disetujui berurutan oleh approver yang dipilih, seperti berita acara.</p>
                    @endif
                </div>
                @if ($canManage)
                    <div class="pr-actions">
                        <a href="{{ route('offeringletter.create') }}" class="pr-btn pr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> Buat offering letter</a>
                    </div>
                @endif
            </header>


            @if (!$ownerOnly)
            <section class="pr-panel" aria-label="Ringkasan">
                <dl class="ol-stats">
                    @if ($canApprove)
                        <a href="{{ route('offeringletter.index', ['view' => 'my_turn']) }}" class="{{ $stats['my_turn'] ? 'is-warn' : '' }}"><dt>Giliran saya</dt><dd>{{ $stats['my_turn'] }}</dd><span>menunggu persetujuan Anda</span></a>
                    @endif
                    <a href="{{ route('offeringletter.index', ['view' => 'Pending']) }}"><dt>Menunggu</dt><dd>{{ $stats['pending'] }}</dd><span>sedang dalam persetujuan</span></a>
                    @if ($viewAll)<a href="{{ route('offeringletter.index', ['view' => 'Draft']) }}"><dt>Draft &amp; dikembalikan</dt><dd>{{ $stats['draft'] }}</dd><span>belum diajukan atau perlu diperbaiki</span></a>@endif
                    <a href="{{ route('offeringletter.index', ['view' => 'Issued']) }}"><dt>Terbit</dt><dd>{{ $stats['issued'] }}</dd><span>disetujui semua approver</span></a>
                </dl>
            </section>
            @endif

            <section class="pr-panel" aria-labelledby="h-list">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="h-list">{{ $views[$view] ?? 'Semua' }}</h2>
                        @if ($view === 'activity')
                        <span class="pr-panel-sub">{{ $activities->total() }} aktivitas dari seluruh offering letter: pengajuan, persetujuan, pengembalian, pembatalan, pengiriman ke kandidat, dan PDF bertanda tangan. Terbaru di atas.</span>
                        @else
                        <span class="pr-panel-sub">{{ $letters->total() }} offering letter{{ $view === '' ? ', tanpa yang dibatalkan' : '' }}. {{ $ownerOnly ? 'Rincian upah ada di PDF.' : 'Gaji hanya tampil di halaman detail.' }}</span>
                        @endif
                    </div>
                </div>
                @if (!$ownerOnly)
                <div class="sk-flags" role="navigation" aria-label="Status">
                    @foreach ($views as $key => $label)
                        <a href="{{ route('offeringletter.index', array_filter(['view' => $key, 'q' => request('q'), 'type' => request('type'), 'company' => request('company')], fn($v) => $v !== null && $v !== '')) }}"
                           class="pr-btn pr-btn-sm {{ $view === $key ? 'pr-btn-primary' : '' }}" @if ($view === $key) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </div>
                @endif
                @if ($view === 'activity')
                    @include('pages.offering-letter._activity')
                @else
                @if (!$ownerOnly)
                <form method="GET" action="{{ route('offeringletter.index') }}" class="sk-filters">
                    <input type="hidden" name="view" value="{{ $view }}">
                    <div style="grid-column: span 2">
                        <label for="f-q">Cari</label>
                        <input type="search" id="f-q" name="q" value="{{ request('q') }}" placeholder="Nomor atau nama kandidat">
                    </div>
                    <div>
                        <label for="f-type">Jenis</label>
                        <select id="f-type" name="type">
                            <option value="">Semua jenis</option>
                            @foreach (\App\Services\OfferingLetterService::TYPES as $t)<option value="{{ $t }}" @selected(request('type') === $t)>{{ $t }}</option>@endforeach
                        </select>
                    </div>
                    @if ($viewAll)
                    <div>
                        <label for="f-company">Perusahaan</label>
                        <select id="f-company" name="company">
                            <option value="">Semua perusahaan</option>
                            @foreach ($companies as $id => $name)<option value="{{ $id }}" @selected(request('company') === $id)>{{ $name }}</option>@endforeach
                        </select>
                    </div>
                    @endif
                    <div class="pr-actions">
                        <button type="submit" class="pr-btn">Terapkan</button>
                        @if ($filtered)<a href="{{ route('offeringletter.index', ['view' => $view]) }}" class="pr-btn">Hapus filter</a>@endif
                    </div>
                </form>
                @endif

                @if ($letters->isEmpty())
                    <div class="sk-empty">
                        @if ($filtered) Tidak ada offering letter yang cocok dengan filter.
                        @elseif ($view === 'my_turn') Tidak ada offering letter yang menunggu persetujuan Anda.
                        @elseif ($ownerOnly) Belum ada offering letter atas nama Anda. HR menghubungkannya setelah Anda bergabung.
                        @else Belum ada offering letter di sini.@if ($canManage) Buat dari tombol di atas.@endif
                        @endif
                    </div>
                @else
                    <ul class="ol-list">
                        @foreach ($letters as $l)
                            @php
                                $turn = $me && $l->currentApproverId() === $me->id;
                                $steps = $l->approvals->where('round', $l->round);
                                $done = $steps->where('status', 'approved')->count();
                                $posNames = collect($l->position_ids)->map(fn($id) => $positions[$id] ?? null)->filter();
                            @endphp
                            <li class="{{ $turn ? 'is-turn' : '' }}">
                                <a href="{{ route('offeringletter.show', $l->id) }}" class="ol-row">
                                    <div class="ol-main">
                                        <span class="ol-name">{{ $l->candidate_name }}</span>
                                        <span class="ol-meta">
                                            {{ $l->letter_number }}, {{ $l->letter_type }}, {{ $l->company?->name }}.
                                            {{ $posNames->isNotEmpty() ? $posNames->implode(', ') : 'Jabatan belum diisi' }}.
                                        </span>
                                    </div>
                                    <div class="ol-side">
                                        <span class="sk-badge {{ $badge($l) }}">{{ $l->status_label }}</span>
                                        <span>Bergabung {{ $tgl($l->join_date) }}</span>
                                        @if ($steps->isNotEmpty() && in_array($l->status, ['Pending', 'Issued'], true))<span>{{ $done }} dari {{ $steps->count() }} approver menyetujui</span>@endif
                                        @if ($turn)<span class="is-turn">Giliran Anda</span>
                                        @elseif ($l->status === 'Issued')<span>Terbit {{ $tgl($l->issued_at) }}</span>
                                        @else<span>Dibuat {{ $tgl($l->created_at) }}</span>@endif
                                        @if ($l->status === 'Issued')<span>{{ $l->signed_file_path ? 'PDF bertanda tangan sudah diunggah' : 'Menunggu PDF bertanda tangan' }}</span>@endif
                                    </div>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    @if ($letters->hasPages())<div class="ol-pages">{{ $letters->links() }}</div>@endif
                @endif
                @endif
            </section>
        </section>
    </div>
@endsection

@include('pages.offering-letter._swal')
