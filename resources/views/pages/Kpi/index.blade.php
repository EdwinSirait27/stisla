@extends('layouts.app')
@section('title', 'KPI')
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    @include('pages.Documenttype._styles')
    @include('pages.BeritaAcara._list_styles')
    @include('pages.Kpi._styles')
@endpush

@section('main')
    @php
        $tabLabels = ['approval' => 'Perlu persetujuan saya', 'mine' => 'KPI saya', 'team' => 'Bawahan', 'all' => 'Semua KPI', 'activity' => 'Riwayat aktivitas'];
        $tabHint = ['approval' => 'menunggu persetujuan Anda', 'mine' => 'draf atau perlu revisi'];
        $tabSub = [
            'approval' => 'KPI yang sedang menunggu Anda sebagai atasan atau HR.',
            'mine'     => 'KPI Anda. Draf dan yang dikembalikan perlu diisi lalu diajukan.',
            'team'     => 'KPI bawahan langsung Anda yang sudah diajukan.',
            'all'      => 'Seluruh KPI semua karyawan.',
        ];
        $empty = [
            'approval' => 'Tidak ada KPI yang menunggu persetujuan Anda.',
            'mine'     => 'Anda belum punya KPI.',
            'team'     => 'Belum ada KPI dari bawahan Anda.',
            'all'      => 'Belum ada KPI.',
        ];
        $fmtDate = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('d M Y') : '-';
        $filtered = request('q') || request('status') || request('period');
        $stColor = ['draft' => 'waiting', 'pending' => 'pending', 'revision' => 'revision', 'approved' => 'approved', 'cancelled' => 'cancelled'];
    @endphp
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>People</li><li aria-current="page">KPI</li></ol>
                    <h1 class="pr-title">Key performance indicator</h1>
                    <p class="pr-lede">
                        Target hasil kerja per position. Karyawan mengisi target dan realisasi, nilai dihitung otomatis, lalu disetujui atasan dan HR.
                        @if ($available->isNotEmpty())
                            Periode dibuka: {{ $available->map(fn($p) => $p->name . ' (isi sampai ' . $fmtDate($p->submit_until) . ')')->implode(', ') }}.
                        @endif
                    </p>
                </div>
                <div class="pr-actions">
                    @can('ManageKpiSetting')
                        <a href="{{ route('kpisetting.index') }}" class="pr-btn"><i class="fas fa-sliders" aria-hidden="true"></i> Pengaturan</a>
                    @endcan
                </div>
            </header>

            @if (session('success'))<p class="bl-notice is-ok" role="status">{{ session('success') }}</p>@endif
            @if (session('error'))<p class="bl-notice is-warn" role="alert">{{ session('error') }}</p>@endif
            @if ($errors->any())
                <div class="emp-errors" role="alert"><strong>Belum bisa diproses.</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif

            @if ($available->isNotEmpty())
                <section class="pr-panel" aria-labelledby="kp-new">
                    <div class="pr-panel-head">
                        <div>
                            <h2 class="pr-panel-title" id="kp-new">Isi KPI periode ini</h2>
                            <span class="pr-panel-sub">
                                @if ($hasTemplate)
                                    Indikator dan bobot diambil dari template position Anda. Target bisa Anda sesuaikan.
                                @else
                                    Position Anda belum punya template KPI, jadi KPI belum bisa dibuat. Hubungi HR.
                                @endif
                            </span>
                        </div>
                    </div>
                    @if ($hasTemplate)
                        <form method="POST" action="{{ route('kpi.store') }}" class="bl-filters">
                            @csrf
                            <div class="bl-field bl-grow">
                                <label for="kp-period">Periode</label>
                                <select id="kp-period" name="period_id" required>
                                    @foreach ($available as $p)<option value="{{ $p->id }}">{{ $p->name }}: {{ $fmtDate($p->start_date) }} s/d {{ $fmtDate($p->end_date) }}</option>@endforeach
                                </select>
                            </div>
                            <div class="bl-actions"><button type="submit" class="pr-btn pr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> Buat KPI</button></div>
                        </form>
                    @endif
                </section>
            @endif

            <section class="pr-panel" aria-labelledby="kp-title">
                @if (count($tabs) > 1)
                    <nav class="ba-tabs" aria-label="Kelompok KPI">
                        @foreach ($tabs as $t)
                            <a href="{{ route('kpi.index', ['tab' => $t]) }}" class="ba-tab" @if ($tab === $t) aria-current="page" @endif>
                                {{ $tabLabels[$t] }}
                                @if ($counts[$t] ?? null)
                                    <span class="ba-count is-hot" title="{{ $tabHint[$t] ?? '' }}">{{ $counts[$t] }}<span class="sr-only"> {{ $tabHint[$t] ?? '' }}</span></span>
                                @endif
                            </a>
                        @endforeach
                    </nav>
                @endif
                @if ($tab === 'activity')
                    @include('pages.Kpi._activity')
                @else
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="kp-title">{{ $tabLabels[$tab] }}</h2>
                        <span class="pr-panel-sub">{{ $kpis->total() }} KPI{{ $filtered ? ' sesuai filter' : '' }}. {{ $tabSub[$tab] }}</span>
                    </div>
                </div>

                <form method="GET" class="bl-filters" role="search" aria-label="Saring KPI">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <div class="bl-field bl-grow">
                        <label for="kp-q">Cari</label>
                        <input type="search" id="kp-q" name="q" value="{{ request('q') }}" placeholder="Nomor, nama, NIP, atau position">
                    </div>
                    <div class="bl-field">
                        <label for="kp-status">Status</label>
                        <select id="kp-status" name="status">
                            <option value="">Semua status</option>
                            @foreach (\App\Models\Kpi::STATUS_LABELS as $k => $label)<option value="{{ $k }}" @selected($status === $k)>{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div class="bl-field">
                        <label for="kp-fperiod">Periode</label>
                        <select id="kp-fperiod" name="period">
                            <option value="">Semua periode</option>
                            @foreach ($periods as $id => $name)<option value="{{ $id }}" @selected(request('period') === $id)>{{ $name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="bl-actions">
                        <button type="submit" class="pr-btn">Terapkan</button>
                        @if ($filtered)<a href="{{ route('kpi.index', ['tab' => $tab]) }}" class="pr-btn">Reset</a>@endif
                    </div>
                </form>

                @if ($kpis->isEmpty())
                    <div class="bl-empty"><p>{{ $filtered ? 'Tidak ada KPI yang cocok dengan filter ini.' : $empty[$tab] }}</p></div>
                @else
                    <ul class="bl-list">
                        @foreach ($kpis as $k)
                            @php
                                $steps = $k->latestSteps();
                                $done = $steps->where('status', 'approved')->count();
                                $cur = $steps->firstWhere('status', 'pending');
                                $isTurn = $tab === 'approval';
                                $mineTodo = $k->employee_id === $me->id && $k->isEditable();
                                $url = $mineTodo ? route('kpi.edit', $k->id) : route('kpi.show', $k->id);
                            @endphp
                            <li class="{{ $isTurn ? 'is-turn' : ($k->status === 'revision' ? 'is-stuck' : '') }}">
                                <a href="{{ $url }}" class="bl-row">
                                    <span class="bl-main">
                                        <span class="bl-title">{{ $k->employee_id === $me->id ? 'KPI saya' : ($k->employee?->employee_name ?? '-') }}, {{ $k->period?->name }}</span>
                                        <span class="bl-meta">{{ $k->document_number }}{{ $k->revision_number ? ', revisi ' . $k->revision_label : '' }}. {{ $k->position_name ?: '-' }}.{{ $k->submitted_at ? ' Diajukan ' . $fmtDate($k->submitted_at) . '.' : '' }}</span>
                                        @if ($k->total_score !== null)
                                            <span class="bl-extra"><span><i class="fas fa-bullseye" aria-hidden="true"></i> Nilai {{ number_format($k->total_score, 2, ',', '.') }}, {{ $k->grade }}</span></span>
                                        @endif
                                    </span>
                                    <span class="bl-side">
                                        <span class="ba-st is-{{ $stColor[$k->status] ?? 'pending' }}">{{ $k->status_label }}</span>
                                        @if ($k->status === 'pending' && $steps->count())
                                            <span class="bl-progress" aria-label="{{ $done }} dari {{ $steps->count() }} tahap disetujui">
                                                <span class="bl-bar"><i style="transform:scaleX({{ number_format($done / $steps->count(), 3, '.', '') }})"></i></span>
                                                {{ $done }} dari {{ $steps->count() }} tahap disetujui
                                            </span>
                                            @if ($cur)<span class="bl-wait">{{ $isTurn ? 'Giliran Anda' : 'Menunggu ' . ($cur->employee?->employee_name ?? $cur->stage_label) }}, {{ $cur->updated_at?->locale('id')->diffForHumans() }}</span>@endif
                                        @elseif ($k->status === 'approved')
                                            <span class="bl-wait">Disetujui {{ $fmtDate($k->completed_at) }}</span>
                                        @elseif ($mineTodo)
                                            <span class="bl-wait is-stuck">{{ $k->status === 'draft' ? 'Lanjutkan pengisian' : 'Perlu Anda revisi' }}</span>
                                        @elseif ($k->status === 'revision')
                                            <span class="bl-wait is-stuck">Menunggu revisi karyawan</span>
                                        @endif
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    @if ($kpis->hasPages())<div class="ba-pager">{{ $kpis->links() }}</div>@endif
                @endif
                @endif
            </section>
        </section>
    </div>
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('form[role=search] select').forEach(el => el.addEventListener('change', () => el.form.submit()));
    </script>
@endpush
