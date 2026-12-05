@extends('layouts.app')
@section('title', $label)
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    @include('pages.Documenttype._styles')
    @include('pages.BeritaAcara._list_styles')
@endpush

@section('main')
    @php
        $tabLabels = ['approval' => 'Perlu persetujuan saya', 'mine' => 'Ajuan saya', 'inbox' => 'Kotak masuk', 'all' => 'Semua memo', 'activity' => 'Riwayat aktivitas'];
        $tabHint = ['approval' => 'menunggu persetujuan Anda', 'mine' => 'perlu revisi', 'inbox' => 'belum dibaca'];
        $tabSub = [
            'approval' => 'Memo yang sedang menunggu persetujuan Anda.',
            'mine'     => 'Semua yang Anda ajukan. Yang dikembalikan perlu direvisi lalu diajukan ulang.',
            'inbox'    => 'Memo yang ditujukan atau ditembuskan ke Anda, setelah disetujui semua approver.',
            'all'      => 'Seluruh ' . strtolower($label) . ' semua karyawan.',
        ];
        $empty = [
            'approval' => 'Tidak ada memo yang menunggu persetujuan Anda.',
            'mine'     => 'Anda belum pernah mengajukan ' . strtolower($label) . '.',
            'inbox'    => 'Belum ada memo untuk Anda.',
            'all'      => 'Belum ada memo.',
        ];
        $fmtDate = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('d M Y') : '-';
        $filtered = request('q') || request('status');
    @endphp
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>Dokumen</li><li aria-current="page">{{ $label }}</li></ol>
                    <h1 class="pr-title">{{ $label }}</h1>
                    <p class="pr-lede">
                        Disetujui berurutan sesuai approver yang dipilih pengaju, dan setiap persetujuan disertai tanda tangan.
                        {{ $type === 'external' ? 'Setelah disetujui semua, memo dikirim ke email tujuan dengan PDF terlampir.' : 'Setelah disetujui semua, karyawan tujuan dan tembusan mendapat email.' }}
                    </p>
                </div>
                @if ($canCreate)
                    <div class="pr-actions">
                        <a href="{{ route('memo.create', $type) }}" class="pr-btn pr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> Buat {{ strtolower($label) }}</a>
                    </div>
                @endif
            </header>

            @if (session('success'))<p class="bl-notice is-ok" role="status">{{ session('success') }}</p>@endif

            <section class="pr-panel" aria-labelledby="memo-title">
                <nav class="ba-tabs" aria-label="Kelompok memo">
                    @foreach ($tabs as $t)
                        <a href="{{ route('memo.index', [$type, 'tab' => $t]) }}" class="ba-tab" @if ($tab === $t) aria-current="page" @endif>
                            {{ $tabLabels[$t] }}
                            @if ($counts[$t] ?? null)
                                <span class="ba-count is-hot" title="{{ $tabHint[$t] ?? '' }}">{{ $counts[$t] }}<span class="sr-only"> {{ $tabHint[$t] ?? '' }}</span></span>
                            @endif
                        </a>
                    @endforeach
                </nav>
                @if ($tab === 'activity')
                    @include('pages.Memo._activity')
                @else
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="memo-title">{{ $tabLabels[$tab] }}</h2>
                        <span class="pr-panel-sub">{{ $memos->total() }} memo{{ $filtered ? ' sesuai filter' : '' }}. {{ $tabSub[$tab] }}</span>
                    </div>
                </div>

                <form method="GET" class="bl-filters" role="search" aria-label="Saring memo">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <div class="bl-field bl-grow">
                        <label for="memo-q">Cari</label>
                        <input type="search" id="memo-q" name="q" value="{{ request('q') }}" placeholder="Nomor, perihal, atau nama pengaju">
                    </div>
                    <div class="bl-field">
                        <label for="memo-status">Status</label>
                        <select id="memo-status" name="status">
                            <option value="">Semua status</option>
                            @foreach (\App\Models\Memo::STATUS_LABELS as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach
                        </select>
                    </div>
                    <div class="bl-actions">
                        <button type="submit" class="pr-btn">Terapkan</button>
                        @if ($filtered)<a href="{{ route('memo.index', [$type, 'tab' => $tab]) }}" class="pr-btn">Reset</a>@endif
                    </div>
                </form>

                @if ($memos->isEmpty())
                    <div class="bl-empty">
                        <p>{{ $filtered ? 'Tidak ada memo yang cocok dengan filter ini.' : $empty[$tab] }}</p>
                        @if ($tab === 'mine' && $canCreate && !$filtered)
                            <a href="{{ route('memo.create', $type) }}" class="pr-btn pr-btn-sm pr-btn-primary">Buat {{ strtolower($label) }}</a>
                        @endif
                    </div>
                @else
                    <ul class="bl-list">
                        @foreach ($memos as $m)
                            @php
                                $steps = $m->approvals->where('round', $m->round);
                                $done = $steps->where('status', 'approved')->count();
                                $cur = $steps->firstWhere('status', 'pending');
                                $open = in_array($m->status, \App\Models\Memo::IN_APPROVAL, true);
                                $mineTurn = $open && $cur && $cur->employee_id === $me->id;
                            @endphp
                            <li class="{{ $mineTurn ? 'is-turn' : ($m->status === 'revision' ? 'is-stuck' : '') }}">
                                <a href="{{ route('memo.show', [$type, $m->id]) }}" class="bl-row">
                                    <span class="bl-main">
                                        <span class="bl-title">{{ $m->subject }}@if (isset($unread[$m->id]))<span class="ba-new">Belum dibaca</span>@endif</span>
                                        <span class="bl-meta">{{ $m->document_number }}. Dari {{ $m->employee_id === $me->id ? 'Anda' : ($m->employee?->employee_name ?? '-') }}, {{ $fmtDate($m->submitted_at) }}.</span>
                                        <span class="bl-extra">
                                            @if ($m->to_text)<span><i class="fas fa-building" aria-hidden="true"></i> {{ \Illuminate\Support\Str::limit($m->to_text, 60) }}</span>@endif
                                            @if ($m->external_recipients_count)<span><i class="fas fa-at" aria-hidden="true"></i> {{ $m->external_recipients_count }} email</span>@endif
                                            @if ($m->recipients_count)<span><i class="fas fa-users" aria-hidden="true"></i> {{ $m->recipients_count }} karyawan penerima</span>@endif
                                            @if ($m->round > 1)<span>Pengajuan ke-{{ $m->round }}</span>@endif
                                        </span>
                                    </span>
                                    <span class="bl-side">
                                        <span class="ba-st is-{{ $m->status }}">{{ $m->status_label }}</span>
                                        @if ($open && $steps->count())
                                            <span class="bl-progress" aria-label="{{ $done }} dari {{ $steps->count() }} approver menyetujui">
                                                <span class="bl-bar"><i style="transform:scaleX({{ number_format($done / $steps->count(), 3, '.', '') }})"></i></span>
                                                {{ $done }} dari {{ $steps->count() }} menyetujui
                                            </span>
                                            @if ($cur)<span class="bl-wait">{{ $mineTurn ? 'Giliran Anda' : 'Menunggu ' . ($cur->employee?->employee_name ?? '-') }}, {{ $cur->updated_at?->locale('id')->diffForHumans() }}</span>@endif
                                        @elseif ($m->status === 'approved')
                                            <span class="bl-wait">Disetujui {{ $fmtDate($m->completed_at) }}</span>
                                        @elseif ($m->status === 'revision')
                                            <span class="bl-wait is-stuck">{{ $m->employee_id === $me->id ? 'Perlu Anda revisi' : 'Menunggu revisi pengaju' }}</span>
                                        @endif
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    @if ($memos->hasPages())<div class="ba-pager">{{ $memos->links() }}</div>@endif
                @endif
                @endif
            </section>
        </section>
    </div>
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('.bl-filters select').forEach(el => el.addEventListener('change', () => el.form.submit()));
    </script>
@endpush
