@extends('layouts.app')
@section('title', 'Training')
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    @include('pages.Documenttype._styles')
    @include('pages.BeritaAcara._list_styles')
    @include('pages.Sop._styles')
    @include('pages.Training._styles')
@endpush
@section('main')
    @php
        $fmt = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('j M Y') : '-';
        $ago = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->diffForHumans() : '';
        $filtered = request('q') || $status || request('category');
        $tabUrl = fn($t, $extra = []) => route('training.index', ['tab' => $t] + $extra);
        $n = fn($v) => number_format($v, 0, ',', '.');
    @endphp
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>Dokumen</li><li aria-current="page">Training</li></ol>
                    <h1 class="pr-title">Training</h1>
                    <p class="pr-lede">Materi yang wajib dipelajari, kuisnya, dan siapa yang sudah menyelesaikannya.</p>
                </div>
                @if ($manage)
                    <div class="pr-actions"><a href="{{ route('training.create') }}" class="pr-btn pr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> Buat training</a></div>
                @endif
            </header>

            @if (session('success'))<p class="bl-notice is-ok" role="status">{{ session('success') }}</p>@endif
            @if ($errors->any())<p class="bl-notice is-warn" role="alert">{{ $errors->first() }}</p>@endif

            <section class="pr-panel" aria-label="Ringkasan">
                @if ($tab === 'all' && $overall)
                    <dl class="bl-stats">
                        <a href="{{ $tabUrl('all', ['status' => 'published']) }}"><dt>Berjalan</dt><dd>{{ $overall['published'] }}</dd><span>training yang sedang wajib diikuti</span></a>
                        <a href="{{ $tabUrl('all', ['status' => 'draft']) }}"><dt>Draf</dt><dd>{{ $overall['draft'] }}</dd><span>belum diterbitkan</span></a>
                        <a href="{{ $tabUrl('all', ['status' => 'published']) }}" class="{{ $overall['overdue'] ? 'is-warn' : '' }}"><dt>Lewat batas</dt><dd>{{ $n($overall['overdue']) }}</dd><span>karyawan belum selesai sampai batasnya</span></a>
                        <a href="{{ $tabUrl('all', ['status' => 'published']) }}"><dt>Selesai 30 hari</dt><dd>{{ $n($overall['completed_30']) }}</dd><span>training diselesaikan karyawan</span></a>
                    </dl>
                @else
                    <dl class="bl-stats">
                        <a href="{{ $tabUrl('mine', ['status' => 'open']) }}" class="{{ $counts['mine_open'] ? 'is-warn' : '' }}"><dt>Belum selesai</dt><dd>{{ $counts['mine_open'] }}</dd><span>dari {{ $counts['mine_total'] }} training untuk Anda</span></a>
                        <a href="{{ $tabUrl('mine', ['status' => 'open']) }}" class="{{ $counts['mine_overdue'] ? 'is-warn' : '' }}"><dt>Lewat batas</dt><dd>{{ $counts['mine_overdue'] }}</dd><span>segera selesaikan</span></a>
                        <a href="{{ $tabUrl('mine', ['status' => 'done']) }}"><dt>Selesai</dt><dd>{{ $counts['mine_total'] - $counts['mine_open'] }}</dd><span>sudah lulus atau dipelajari</span></a>
                    </dl>
                @endif
            </section>

            <section class="pr-panel" aria-labelledby="tr-title">
                @if ($viewAll)
                    <nav class="ba-tabs" aria-label="Kelompok training">
                        <a href="{{ $tabUrl('mine') }}" class="ba-tab" @if ($tab === 'mine') aria-current="page" @endif>
                            Training saya @if ($counts['mine_open'])<span class="ba-count is-hot">{{ $counts['mine_open'] }}<span class="sr-only"> belum selesai</span></span>@endif
                        </a>
                        <a href="{{ $tabUrl('all') }}" class="ba-tab" @if ($tab === 'all') aria-current="page" @endif>Semua training</a>
                        @if ($manage)
                            <a href="{{ $tabUrl('activity') }}" class="ba-tab" @if ($tab === 'activity') aria-current="page" @endif>Riwayat aktivitas</a>
                        @endif
                    </nav>
                @endif
                @if ($tab === 'activity')
                    @include('pages.Training._activity', ['activities' => $list])
                @else
                <div class="pr-panel-head"><div>
                    <h2 class="pr-panel-title" id="tr-title">{{ $tab === 'all' ? 'Semua training' : 'Training saya' }}</h2>
                    <span class="pr-panel-sub">{{ $list->total() }} training{{ $filtered ? ' sesuai filter' : '' }}.
                        {{ $tab === 'all' ? 'Yang berjalan di atas, beserta berapa penerimanya yang sudah selesai.' : 'Pelajari materinya lalu selesaikan sebelum batas waktunya. Bisa juga dari aplikasi HRX di HP.' }}</span>
                </div></div>

                <form method="GET" class="bl-filters" role="search" aria-label="Saring training">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <div class="bl-field bl-grow">
                        <label for="tr-q">Cari</label>
                        <input type="search" id="tr-q" name="q" value="{{ request('q') }}" placeholder="Nomor, judul, atau kategori">
                    </div>
                    <div class="bl-field">
                        <label for="tr-status">Status</label>
                        <select id="tr-status" name="status">
                            <option value="">Semua</option>
                            @if ($tab === 'mine')
                                <option value="open" @selected($status === 'open')>Belum selesai</option>
                                <option value="done" @selected($status === 'done')>Selesai</option>
                            @else
                                @foreach (\App\Models\Training::STATUS_LABELS as $k => $label)<option value="{{ $k }}" @selected($status === $k)>{{ $label }}</option>@endforeach
                            @endif
                        </select>
                    </div>
                    @if ($tab === 'all' && $categories->isNotEmpty())
                        <div class="bl-field">
                            <label for="tr-cat">Kategori</label>
                            <select id="tr-cat" name="category"><option value="">Semua kategori</option>@foreach ($categories as $c)<option value="{{ $c }}" @selected(request('category') === $c)>{{ $c }}</option>@endforeach</select>
                        </div>
                    @endif
                    <div class="bl-actions">
                        <button type="submit" class="pr-btn">Terapkan</button>
                        @if ($filtered)<a href="{{ $tabUrl($tab) }}" class="pr-btn">Reset</a>@endif
                    </div>
                </form>

                @if ($list->isEmpty())
                    <div class="bl-empty">
                        <p>
                            @if ($filtered) Tidak ada training yang cocok dengan filter ini.
                            @elseif ($tab === 'mine') {{ $hasEmployee ? 'Belum ada training untuk Anda.' : 'Akun Anda belum terhubung ke data karyawan, jadi tidak ada training yang ditujukan kepada Anda.' }}
                            @else Belum ada training. Buat yang pertama, misalnya materi onboarding karyawan baru.
                            @endif
                        </p>
                        @if ($filtered)
                            <a href="{{ $tabUrl($tab) }}" class="pr-btn pr-btn-sm">Hapus filter</a>
                        @elseif ($tab === 'all' && $manage)
                            <a href="{{ route('training.create') }}" class="pr-btn pr-btn-sm pr-btn-primary">Buat training</a>
                        @endif
                    </div>
                @elseif ($tab === 'mine')
                    <ul class="bl-list">
                        @foreach ($list as $a)
                            @php $t = $a->training; $state = $a->state; @endphp
                            <li class="{{ $state === 'overdue' || $state === 'failed' ? 'is-stuck' : ($state !== 'completed' ? 'is-turn' : '') }}">
                                <a href="{{ route('training.learn', $t->id) }}" class="bl-row">
                                    <span class="bl-main">
                                        <span class="bl-title">{{ $t->title }} @if (!$a->opened_at && !$a->completed_at)<span class="ba-new">Baru</span>@endif</span>
                                        <span class="bl-meta"><span class="sp-code">{{ $t->code }}</span>{{ $t->category ? ', ' . $t->category : '' }}. {{ $t->questions_count ? $t->questions_count . ' soal kuis, nilai lulus ' . $t->passing_score : 'Tanpa kuis' }}{{ $t->duration_minutes ? ', sekitar ' . $t->duration_minutes . ' menit' : '' }}.</span>
                                        @if ($t->summary)<span class="bl-extra"><span>{{ \Illuminate\Support\Str::limit($t->summary, 140) }}</span></span>@endif
                                    </span>
                                    <span class="bl-side">
                                        <span class="tr-st is-{{ $state }}">{{ \App\Models\TrainingAssignment::STATE_LABELS[$state] }}</span>
                                        @if ($a->completed_at)
                                            <span class="sp-due is-done">Selesai {{ $fmt($a->completed_at) }}{{ $a->best_score !== null ? ', nilai ' . $a->best_score : '' }}</span>
                                        @elseif ($a->due_at)
                                            <span class="sp-due {{ $state === 'overdue' ? 'is-overdue' : '' }}">{{ $state === 'overdue' ? 'Batas sudah lewat, ' : 'Paling lambat ' }}{{ $fmt($a->due_at) }}</span>
                                        @endif
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <ul class="bl-list">
                        @foreach ($list as $t)
                            @php $p = $progress[$t->id] ?? null; $share = $p && $p['total'] ? $p['completed'] / $p['total'] : 0; @endphp
                            <li class="{{ $t->status === 'draft' ? 'is-turn' : '' }}">
                                <a href="{{ $t->status === 'draft' && $manage ? route('training.edit', $t->id) : route('training.show', $t->id) }}" class="bl-row">
                                    <span class="bl-main">
                                        <span class="bl-title">{{ $t->title }}</span>
                                        <span class="bl-meta"><span class="sp-code">{{ $t->code }}</span>{{ $t->category ? ', ' . $t->category : '' }}. {{ $t->questions_count ? $t->questions_count . ' soal' : 'Tanpa kuis' }}. Diperbarui {{ $ago($t->updated_at) }}{{ $t->editor ? ' oleh ' . ($t->editor->employee?->employee_name ?? $t->editor->username) : '' }}.</span>
                                    </span>
                                    <span class="bl-side">
                                        <span class="tr-st is-{{ $t->status }}">{{ $t->status_label }}</span>
                                        @if ($t->status !== 'draft' && $p)
                                            <span class="sp-ack {{ $share < .5 ? 'is-low' : '' }}" style="min-width:180px">
                                                <span class="bl-bar"><i style="transform:scaleX({{ number_format($share, 3, '.', '') }})"></i></span>
                                                {{ $n($p['completed']) }} dari {{ $n($p['total']) }} selesai{{ $p['overdue'] ? ', ' . $n($p['overdue']) . ' lewat batas' : '' }}
                                            </span>
                                        @endif
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($list->hasPages())<div class="ba-pager">{{ $list->links() }}</div>@endif
                @endif
            </section>
        </section>
    </div>
@endsection
