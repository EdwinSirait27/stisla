@extends('layouts.app')
@section('title', $training->code . ' ' . $training->title)
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    @include('pages.Documenttype._styles')
    @include('pages.BeritaAcara._list_styles')
    @include('pages.Sop._styles')
    @include('pages.Training._styles')
@endpush

@section('main')
    @php
        $day = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('j M Y') : '-';
        $dt = fn($d) => $d ? \Carbon\Carbon::parse($d)->timezone(config('app.timezone'))->locale('id')->translatedFormat('j M Y, H:i') : null;
        $n = fn($v) => number_format($v, 0, ',', '.');
        $share = $summary['total'] ? $summary['completed'] / $summary['total'] : 0;
        $link = fn($s) => route('training.show', [$training->id, 'state' => $s]);
        $states = ['' => 'Semua penerima', 'open' => 'Belum selesai', 'unopened' => 'Belum dibuka', 'overdue' => 'Lewat batas', 'completed' => 'Selesai'];
        if ($training->max_attempts) $states['failed'] = 'Kesempatan habis';
        $states['removed'] = 'Dikeluarkan';
        $isDraft = $training->status === 'draft';
        $isPublished = $training->status === 'published';
    @endphp
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>Dokumen</li><li><a href="{{ route('training.index', ['tab' => 'all']) }}">Training</a></li><li aria-current="page">{{ $training->code }}</li></ol>
                    <h1 class="pr-title">{{ $training->title }}</h1>
                    <p class="pr-lede">
                        <span class="tr-st is-{{ $training->status }}">{{ $training->status_label }}</span>
                        <span class="sp-code">{{ $training->code }}</span>{{ $training->category ? ', ' . $training->category : '' }}.
                        {{ $training->questions_count ? $training->questions_count . ' soal kuis, nilai lulus ' . $training->passing_score . ($training->max_attempts ? ', ' . $training->max_attempts . ' kesempatan' : '') : 'Tanpa kuis: selesai dengan konfirmasi sudah mempelajari' }}.
                        @if ($training->revision_no) Revisi ke-{{ $training->revision_no }}. @endif
                    </p>
                </div>
                <div class="pr-actions">
                    <a href="{{ route('training.learn', $training->id) }}" class="pr-btn"><i class="fas fa-eye" aria-hidden="true"></i> Lihat materi</a>
                    @if ($manage && $training->status !== 'archived')
                        <a href="{{ route('training.edit', $training->id) }}" class="pr-btn"><i class="fas fa-pen" aria-hidden="true"></i> Ubah</a>
                    @endif
                    @if ($manage && $isDraft)
                        <form method="POST" action="{{ route('training.publish', $training->id) }}" class="tr-confirm" data-title="Terbitkan training ini?" data-text="Dikirim ke {{ $n($reach ?? 0) }} karyawan aktif dalam scope, dan mereka mendapat notifikasi.">@csrf
                            <button type="submit" class="pr-btn pr-btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> Terbitkan</button>
                        </form>
                    @endif
                </div>
            </header>

            @if (session('success'))<p class="bl-notice is-ok" role="status">{{ session('success') }}</p>@endif
            @if (session('warning'))<p class="bl-notice is-warn" role="status">{{ session('warning') }}</p>@endif
            @if ($errors->any())<p class="bl-notice is-warn" role="alert">{{ $errors->first() }}</p>@endif
            @if ($training->status === 'archived')
                <p class="bl-notice is-warn" role="status">Diarsipkan {{ $day($training->archived_at) }}. Karyawan tidak bisa membuka atau mengerjakannya lagi; laporan di bawah tetap tersimpan.</p>
            @endif

            @if ($isDraft)
                <section class="pr-panel" aria-label="Draf">
                    <div class="bl-empty">
                        <p>Draf ini belum dikirim ke siapa pun. Scope saat ini mencakup {{ $n($reach ?? 0) }} karyawan aktif.</p>
                        @if ($manage)<a href="{{ route('training.edit', $training->id) }}" class="pr-btn pr-btn-sm">Lanjutkan mengisi</a>@endif
                    </div>
                </section>
            @else
                <section class="pr-panel" aria-label="Ringkasan penyelesaian">
                    <div style="padding:var(--pr-space-md) var(--pr-space-lg)">
                        <span class="sp-ack {{ $share < .5 ? 'is-low' : '' }}">
                            <span class="bl-bar"><i style="transform:scaleX({{ number_format($share, 3, '.', '') }})"></i></span>
                            {{ $n($summary['completed']) }} dari {{ $n($summary['total']) }} penerima sudah selesai ({{ number_format($share * 100, 0) }}%){{ $summary['avg_score'] !== null ? '. Rata-rata nilai terbaik ' . $summary['avg_score'] . '.' : '' }}
                        </span>
                    </div>
                    <dl class="bl-stats" style="border-top:1px solid var(--pr-rule)">
                        <a href="{{ $link('unopened') }}" class="{{ $summary['unopened'] ? 'is-warn' : '' }}"><dt>Belum dibuka</dt><dd>{{ $n($summary['unopened']) }}</dd><span>belum pernah membuka materi</span></a>
                        <a href="{{ $link('open') }}"><dt>Sedang belajar</dt><dd>{{ $n($summary['in_progress']) }}</dd><span>sudah membuka atau mencoba kuis</span></a>
                        <a href="{{ $link('overdue') }}" class="{{ $summary['overdue'] ? 'is-warn' : '' }}"><dt>Lewat batas</dt><dd>{{ $n($summary['overdue']) }}</dd><span>belum selesai sampai batasnya</span></a>
                        <a href="{{ $link('completed') }}"><dt>Selesai</dt><dd>{{ $n($summary['completed']) }}</dd><span>{{ $training->questions_count ? 'lulus kuis' : 'menyatakan sudah mempelajari' }}</span></a>
                    </dl>
                </section>
            @endif

            <div class="dt-layout">
                <section class="pr-panel" aria-labelledby="h-list">
                    <div class="pr-panel-head"><div>
                        <h2 class="pr-panel-title" id="h-list">{{ $states[$filter] ?? 'Semua penerima' }}</h2>
                        <span class="pr-panel-sub">{{ $n($rows->total()) }} karyawan. Yang belum selesai di atas.</span>
                    </div></div>
                    <form method="GET" class="bl-filters" role="search" aria-label="Saring penerima">
                        <div class="bl-field bl-grow">
                            <label for="r-q">Cari</label>
                            <input type="search" id="r-q" name="q" value="{{ request('q') }}" placeholder="Nama atau NIP">
                        </div>
                        <div class="bl-field">
                            <label for="r-state">Status</label>
                            <select id="r-state" name="state">@foreach ($states as $k => $label)<option value="{{ $k }}" @selected($filter === $k)>{{ $label }}</option>@endforeach</select>
                        </div>
                        <div class="bl-actions">
                            <button type="submit" class="pr-btn">Terapkan</button>
                            @if ($filter || request('q'))<a href="{{ route('training.show', $training->id) }}" class="pr-btn">Reset</a>@endif
                        </div>
                    </form>

                    @if ($rows->isEmpty())
                        <div class="bl-empty"><p>{{ $filter || request('q') ? 'Tidak ada penerima yang cocok dengan filter ini.' : ($isDraft ? 'Penerima muncul di sini setelah training diterbitkan.' : 'Belum ada penerima.') }}</p></div>
                    @else
                        <div class="sp-table-wrap">
                            <table class="sp-table">
                                <thead><tr>
                                    <th scope="col">Karyawan</th><th scope="col">Diterima</th><th scope="col">Dibuka</th>
                                    @if ($training->questions_count)<th scope="col">Kuis</th>@endif
                                    <th scope="col">Status</th>
                                    @if ($manage)<th scope="col"><span class="sr-only">Aksi</span></th>@endif
                                </tr></thead>
                                <tbody>
                                    @foreach ($rows as $r)
                                        @php $state = $r->state; $name = $r->employee?->employee_name ?? 'Karyawan'; @endphp
                                        <tr>
                                            <td><strong>{{ $name }}</strong><small>{{ collect([$r->employee?->employee_pengenal, $positionNames[$r->employee?->position_id] ?? null])->filter()->implode(', ') }}</small></td>
                                            <td>{{ $day($r->assigned_at) }}<small>{{ \App\Models\TrainingAssignment::SOURCE_LABELS[$r->source] ?? $r->source }}</small></td>
                                            <td>{{ $dt($r->opened_at) ?? 'Belum' }}</td>
                                            @if ($training->questions_count)
                                                <td>{{ $r->attempts ? 'Nilai terbaik ' . $r->best_score : 'Belum' }}<small>{{ $r->attempts }}{{ $training->max_attempts ? ' dari ' . $training->max_attempts : '' }} kali mencoba</small></td>
                                            @endif
                                            <td>
                                                @if ($r->removed_at)
                                                    <span class="tr-st">Dikeluarkan {{ $day($r->removed_at) }}</span>
                                                @elseif ($r->completed_at)
                                                    <span class="tr-st is-completed">Selesai {{ $dt($r->completed_at) }}</span>
                                                @else
                                                    <span class="tr-st is-{{ $state }}">{{ \App\Models\TrainingAssignment::STATE_LABELS[$state] }}</span>
                                                    @if ($r->due_at)<small class="sp-due {{ $state === 'overdue' ? 'is-overdue' : '' }}">Batas {{ $day($r->due_at) }}</small>@endif
                                                @endif
                                            </td>
                                            @if ($manage)
                                                <td>
                                                    @if (!$r->removed_at && $isPublished)
                                                        @if ($r->attempts && !$r->completed_at && $r->outOfAttempts($training))
                                                            <form method="POST" action="{{ route('training.people.reset', [$training->id, $r->id]) }}" class="tr-confirm" data-title="Beri kesempatan lagi?" data-text="{{ $name }} bisa mengerjakan kuis dari awal. Riwayat nilainya tetap ada.">@csrf
                                                                <button type="submit" class="sp-link-btn" style="color:var(--pr-accent-deep)">Beri kesempatan lagi</button>
                                                            </form>
                                                        @endif
                                                        <form method="POST" action="{{ route('training.people.remove', [$training->id, $r->id]) }}" class="tr-confirm" data-title="Keluarkan dari training?" data-text="{{ $name }} tidak lagi wajib mengikuti training ini.">@csrf @method('DELETE')
                                                            <button type="submit" class="sp-link-btn">Keluarkan</button>
                                                        </form>
                                                    @endif
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if ($rows->hasPages())<div class="ba-pager">{{ $rows->links() }}</div>@endif
                    @endif
                </section>

                <aside>
                    <section class="pr-panel" aria-labelledby="h-scope">
                        <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-scope">Wajib diikuti oleh</h2></div></div>
                        <dl class="sp-scope-list">
                            @forelse ($scopeText['include'] as $line)<div><dt>Termasuk</dt><dd>{{ $line }}</dd></div>@empty<div><dt>Termasuk</dt><dd>Belum diatur</dd></div>@endforelse
                            @foreach ($scopeText['exclude'] as $line)<div class="is-exclude"><dt>Kecuali</dt><dd>{{ $line }}</dd></div>@endforeach
                            <div><dt>Batas selesai</dt><dd>{{ $training->due_days ? $training->due_days . ' hari setelah diterima' : 'Tanpa batas' }}</dd></div>
                        </dl>
                    </section>

                    @if ($manage && $isPublished)
                        <section class="pr-panel" aria-labelledby="h-add">
                            <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-add">Tambah penerima</h2><span class="pr-panel-sub">Karyawan di luar scope yang juga wajib mengikuti.</span></div></div>
                            <form method="POST" action="{{ route('training.people.add', $training->id) }}" class="emp-fields">
                                @csrf
                                <div class="emp-field">
                                    <label for="add-people" class="sr-only">Karyawan</label>
                                    <select id="add-people" name="employees[]" multiple class="sp-select" data-placeholder="Pilih karyawan">
                                        @foreach ($people as $p)<option value="{{ $p['id'] }}">{{ $p['label'] }}</option>@endforeach
                                    </select>
                                </div>
                                <div><button type="submit" class="pr-btn pr-btn-primary"><i class="fas fa-user-plus" aria-hidden="true"></i> Tambahkan</button></div>
                            </form>
                        </section>
                        <section class="pr-panel" aria-labelledby="h-sync">
                            <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-sync">Cocokkan dengan scope</h2><span class="pr-panel-sub">Otomatis setiap pagi. Jalankan sekarang kalau baru ada karyawan baru atau mutasi.</span></div></div>
                            <form method="POST" action="{{ route('training.sync', $training->id) }}" class="emp-fields">@csrf
                                <div><button type="submit" class="pr-btn"><i class="fas fa-rotate" aria-hidden="true"></i> Cocokkan sekarang</button></div>
                            </form>
                        </section>
                    @endif

                    @if ($training->attachments->isNotEmpty())
                        <section class="pr-panel" aria-labelledby="h-files">
                            <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-files">Lampiran</h2></div></div>
                            <ul class="tr-files">
                                @foreach ($training->attachments as $a)
                                    <li><a href="{{ $a->isLink() ? $a->url : route('training.attachment', [$training->id, $a->id]) }}" target="_blank" rel="noopener">
                                        <i class="fas {{ $a->icon }}" aria-hidden="true"></i><span>{{ $a->display_name }}</span><small>{{ $a->isLink() ? 'Tautan' : number_format(max(1, $a->size / 1024), 0, ',', '.') . ' KB' }}</small>
                                    </a></li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    @if ($history->isNotEmpty())
                        <section class="pr-panel" aria-labelledby="h-hist">
                            <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-hist">Riwayat</h2></div></div>
                            <ul class="dt-rules">
                                @foreach ($history as $h)
                                    <li>{{ $h->description }}<br><small class="emp-help">{{ $h->causer?->employee?->employee_name ?? $h->causer?->username ?? 'Sistem' }}, {{ $dt($h->created_at) }}</small></li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    @if ($manage)
                        <section class="pr-panel" aria-labelledby="h-danger">
                            <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-danger">{{ $training->status === 'archived' ? 'Aktifkan lagi' : ($isDraft && !$training->published_at ? 'Hapus draf' : 'Arsipkan') }}</h2></div></div>
                            <div class="emp-fields">
                                @if ($training->status === 'archived')
                                    <p class="emp-help" style="margin:0">Penerima lama bisa mengerjakan lagi, dan karyawan baru dalam scope ikut menerima.</p>
                                    <form method="POST" action="{{ route('training.restore', $training->id) }}" class="tr-confirm" data-title="Aktifkan lagi training ini?" data-text="Training berjalan lagi untuk karyawan dalam scope.">@csrf
                                        <button type="submit" class="pr-btn"><i class="fas fa-box-open" aria-hidden="true"></i> Aktifkan lagi</button>
                                    </form>
                                @elseif ($isDraft && !$training->published_at)
                                    <p class="emp-help" style="margin:0">Draf yang belum pernah terbit bisa dihapus beserta filenya.</p>
                                    <form method="POST" action="{{ route('training.destroy', $training->id) }}" class="tr-confirm" data-title="Hapus draf ini?" data-text="Materi, lampiran, dan soalnya ikut terhapus." data-danger>@csrf @method('DELETE')
                                        <button type="submit" class="pr-btn"><i class="fas fa-trash" aria-hidden="true"></i> Hapus draf</button>
                                    </form>
                                @else
                                    <p class="emp-help" style="margin:0">Untuk training yang sudah tidak dipakai. Karyawan tidak bisa membukanya lagi; laporan tetap tersimpan.</p>
                                    <form method="POST" action="{{ route('training.archive', $training->id) }}" class="tr-confirm" data-title="Arsipkan training ini?" data-text="{{ $n($summary['total'] - $summary['completed']) }} penerima yang belum selesai tidak perlu menyelesaikannya lagi." data-danger>@csrf
                                        <button type="submit" class="pr-btn"><i class="fas fa-box-archive" aria-hidden="true"></i> Arsipkan</button>
                                    </form>
                                @endif
                            </div>
                        </section>
                    @endif
                </aside>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        $(function() {
            $('#add-people').select2({ width: '100%', placeholder: 'Pilih karyawan', closeOnSelect: false, language: { noResults: () => 'Tidak ditemukan' } });
            document.querySelectorAll('form.tr-confirm').forEach(f => f.addEventListener('submit', e => {
                if (f.dataset.ok) return;
                e.preventDefault();
                Swal.fire({ icon: f.hasAttribute('data-danger') ? 'warning' : 'question', title: f.dataset.title, text: f.dataset.text, showCancelButton: true,
                    confirmButtonText: 'Ya, lanjutkan', cancelButtonText: 'Batal', confirmButtonColor: f.hasAttribute('data-danger') ? '#dc2626' : '#4f46e5' })
                    .then(r => { if (r.isConfirmed) { f.dataset.ok = '1'; f.querySelector('button').disabled = true; HTMLFormElement.prototype.submit.call(f); } });
            }));
        });
    </script>
@endpush
