@extends('layouts.app')
@section('title', 'Appraisal')
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    @include('pages.Documenttype._styles')
    @include('pages.BeritaAcara._list_styles')
    @include('pages.Appraisal._styles')
@endpush

@section('main')
    @php
        $tabLabels = ['approval' => 'Perlu persetujuan saya', 'mine' => 'Appraisal saya', 'team' => 'Bawahan', 'all' => 'Semua appraisal'];
        $tabHint = ['approval' => 'menunggu persetujuan Anda', 'mine' => 'perlu revisi'];
        $tabSub = [
            'approval' => 'Appraisal yang sedang menunggu Anda sebagai atasan, HR, atau direktur.',
            'mine'     => 'Appraisal Anda. Yang dikembalikan perlu direvisi lalu diajukan ulang.',
            'team'     => 'Appraisal bawahan langsung Anda.',
            'all'      => 'Seluruh appraisal semua karyawan.',
        ];
        $empty = [
            'approval' => 'Tidak ada appraisal yang menunggu persetujuan Anda.',
            'mine'     => 'Anda belum punya appraisal.',
            'team'     => 'Belum ada appraisal dari bawahan Anda.',
            'all'      => 'Belum ada appraisal.',
        ];
        $fmtDate = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('d M Y') : '-';
        $filtered = request('q') || request('status') || request('period');
        $stColor = ['pending' => 'pending', 'revision' => 'revision', 'approved' => 'approved', 'cancelled' => 'cancelled'];
    @endphp
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>People</li><li aria-current="page">Appraisal</li></ol>
                    <h1 class="pr-title">Employee performance appraisal</h1>
                    <p class="pr-lede">
                        Disetujui berurutan: atasan (sekaligus penilai), HR, lalu direktur. Bisa diunduh setelah disetujui lengkap.
                        @if ($openPeriod)
                            Periode {{ $openPeriod->name }} dibuka sampai {{ $fmtDate($openPeriod->end_date) }}.
                        @else
                            Saat ini tidak ada periode appraisal yang dibuka.
                        @endif
                    </p>
                </div>
                <div class="pr-actions">
                    @if ($canCreate)
                        <a href="{{ route('appraisal.create') }}" class="pr-btn pr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> Buat appraisal</a>
                    @elseif ($mineInPeriod)
                        <a href="{{ route('appraisal.show', $mineInPeriod->id) }}" class="pr-btn">Lihat appraisal saya periode ini</a>
                    @endif
                    @can('ManageAppraisalSetting')
                        <a href="{{ route('appraisalsetting.index') }}" class="pr-btn"><i class="fas fa-sliders" aria-hidden="true"></i> Pengaturan</a>
                    @endcan
                </div>
            </header>

            @if (session('success'))<p class="bl-notice is-ok" role="status">{{ session('success') }}</p>@endif
            @if (session('error'))<p class="bl-notice is-warn" role="alert">{{ session('error') }}</p>@endif

            <section class="pr-panel" aria-labelledby="ap-title">
                @if (count($tabs) > 1)
                    <nav class="ba-tabs" aria-label="Kelompok appraisal">
                        @foreach ($tabs as $t)
                            <a href="{{ route('appraisal.index', ['tab' => $t]) }}" class="ba-tab" @if ($tab === $t) aria-current="page" @endif>
                                {{ $tabLabels[$t] }}
                                @if ($counts[$t] ?? null)
                                    <span class="ba-count is-hot" title="{{ $tabHint[$t] ?? '' }}">{{ $counts[$t] }}<span class="sr-only"> {{ $tabHint[$t] ?? '' }}</span></span>
                                @endif
                            </a>
                        @endforeach
                    </nav>
                @endif
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="ap-title">{{ $tabLabels[$tab] }}</h2>
                        <span class="pr-panel-sub">{{ $appraisals->total() }} appraisal{{ $filtered ? ' sesuai filter' : '' }}. {{ $tabSub[$tab] }}</span>
                    </div>
                </div>

                <form method="GET" class="bl-filters" role="search" aria-label="Saring appraisal">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <div class="bl-field bl-grow">
                        <label for="ap-q">Cari</label>
                        <input type="search" id="ap-q" name="q" value="{{ request('q') }}" placeholder="Nomor, nama, atau NIP">
                    </div>
                    <div class="bl-field">
                        <label for="ap-status">Status</label>
                        <select id="ap-status" name="status">
                            <option value="">Semua status</option>
                            @foreach (\App\Models\Appraisal::STATUS_LABELS as $k => $label)
                                <option value="{{ $k }}" @selected($status === $k)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="bl-field">
                        <label for="ap-period">Periode</label>
                        <select id="ap-period" name="period">
                            <option value="">Semua periode</option>
                            @foreach ($periods as $id => $name)<option value="{{ $id }}" @selected(request('period') === $id)>{{ $name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="bl-actions">
                        <button type="submit" class="pr-btn">Terapkan</button>
                        @if ($filtered)<a href="{{ route('appraisal.index', ['tab' => $tab]) }}" class="pr-btn">Reset</a>@endif
                    </div>
                </form>

                @if ($appraisals->isEmpty())
                    <div class="bl-empty">
                        <p>{{ $filtered ? 'Tidak ada appraisal yang cocok dengan filter ini.' : $empty[$tab] }}</p>
                        @if ($tab === 'mine' && $canCreate)
                            <a href="{{ route('appraisal.create') }}" class="pr-btn pr-btn-sm pr-btn-primary">Buat appraisal</a>
                        @endif
                    </div>
                @else
                    <ul class="bl-list">
                        @foreach ($appraisals as $a)
                            @php
                                $steps = $a->latestSteps();
                                $done = $steps->where('status', 'approved')->count();
                                $cur = $steps->firstWhere('status', 'pending');
                                $isTurn = $tab === 'approval';
                            @endphp
                            <li class="{{ $isTurn ? 'is-turn' : ($a->status === 'revision' ? 'is-stuck' : '') }}">
                                <a href="{{ route('appraisal.show', $a->id) }}" class="bl-row">
                                    <span class="bl-main">
                                        <span class="bl-title">{{ $a->employee_id === $me->id ? 'Appraisal saya' : ($a->employee?->employee_name ?? '-') }}</span>
                                        <span class="bl-meta">
                                            {{ $a->document_number }}, revisi {{ $a->revision_label }}. {{ $a->position_name ?: '-' }}. Periode {{ $a->period?->name }}, diajukan {{ $fmtDate($a->submitted_at) }}.
                                        </span>
                                        @if ($a->overall_score)
                                            <span class="bl-extra"><span><i class="fas fa-star" aria-hidden="true"></i> Nilai {{ number_format($a->overall_score, 2) }}, {{ $a->overall_grade }}</span></span>
                                        @endif
                                    </span>
                                    <span class="bl-side">
                                        <span class="ba-st is-{{ $stColor[$a->status] ?? 'pending' }}">{{ $a->status_label }}</span>
                                        @if ($a->status === 'pending' && $steps->count())
                                            <span class="bl-progress" aria-label="{{ $done }} dari {{ $steps->count() }} tahap disetujui">
                                                <span class="bl-bar"><i style="transform:scaleX({{ number_format($done / $steps->count(), 3, '.', '') }})"></i></span>
                                                {{ $done }} dari {{ $steps->count() }} tahap disetujui
                                            </span>
                                            @if ($cur)
                                                <span class="bl-wait">{{ $isTurn ? 'Giliran Anda' : 'Menunggu ' . ($cur->employee?->employee_name ?? $cur->stage_label) }}, {{ $cur->updated_at?->locale('id')->diffForHumans() }}</span>
                                            @endif
                                        @elseif ($a->status === 'approved')
                                            <span class="bl-wait">Disetujui {{ $fmtDate($a->completed_at) }}</span>
                                        @elseif ($a->status === 'revision')
                                            <span class="bl-wait is-stuck">{{ $a->employee_id === $me->id ? 'Perlu Anda revisi' : 'Menunggu revisi karyawan' }}</span>
                                        @endif
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    @if ($appraisals->hasPages())
                        <div class="ba-pager">{{ $appraisals->links() }}</div>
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
