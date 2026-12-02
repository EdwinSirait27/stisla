@extends('layouts.app')
@section('title', 'Distribusi ' . $sop->code)
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    @include('pages.Documenttype._styles')
    @include('pages.BeritaAcara._list_styles')
    @include('pages.Sop._styles')
@endpush

@section('main')
    @include('pages.Sop._protect', ['guardVersion' => $version])
    @php
        $dt = fn($d) => $d ? \Carbon\Carbon::parse($d)->timezone(config('app.timezone'))->locale('id')->translatedFormat('j M Y, H:i') : null;
        $day = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('j M Y') : null;
        $today = today()->toDateString();
        $states = ['' => 'Semua penerima', 'unread' => 'Belum dibuka', 'read' => 'Dibuka, belum konfirmasi', 'overdue' => 'Lewat batas', 'acknowledged' => 'Sudah konfirmasi', 'removed' => 'Dikeluarkan'];
        $filtered = request('q') || request('state') || request('store') || request('department');
        $share = $summary['total'] ? $summary['acknowledged'] / $summary['total'] : 0;
        $link = fn($s) => route('sop.distribution.index', [$version->id, 'state' => $s]);
    @endphp
    <div class="main-content pr sp-guarded">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>Dokumen</li><li><a href="{{ route('sop.index') }}">SOP</a></li><li><a href="{{ route('sop.show', [$sop->id, 'versi' => $version->id]) }}">{{ $sop->code }}</a></li><li aria-current="page">Distribusi</li></ol>
                    <h1 class="pr-title">Siapa sudah membaca {{ $sop->code }} {{ $version->revision_label }}</h1>
                    <p class="pr-lede">{{ $sop->title }}. {{ $version->status === 'published' ? 'Berlaku sejak ' . $day($version->effective_date) . '.' : 'Versi ini sudah diganti; daftar ini arsip.' }}</p>
                </div>
            </header>

            @if (session('success'))<p class="bl-notice is-ok" role="status">{{ session('success') }}</p>@endif
            @if ($errors->any())<p class="bl-notice is-warn" role="alert">{{ $errors->first() }}</p>@endif

            <section class="pr-panel" aria-label="Ringkasan konfirmasi">
                <div style="padding:var(--pr-space-md) var(--pr-space-lg)">
                    <span class="sp-ack {{ $share < .5 ? 'is-low' : '' }}">
                        <span class="bl-bar"><i style="transform:scaleX({{ number_format($share, 3, '.', '') }})"></i></span>
                        {{ number_format($summary['acknowledged'], 0, ',', '.') }} dari {{ number_format($summary['total'], 0, ',', '.') }} penerima sudah konfirmasi ({{ number_format($share * 100, 0) }}%)
                    </span>
                </div>
                <dl class="bl-stats" style="border-top:1px solid var(--pr-rule)">
                    <a href="{{ $link('unread') }}" class="{{ $summary['unread'] ? 'is-warn' : '' }}"><dt>Belum dibuka</dt><dd>{{ number_format($summary['unread'], 0, ',', '.') }}</dd><span>belum pernah membuka SOP</span></a>
                    <a href="{{ $link('read') }}"><dt>Dibuka saja</dt><dd>{{ number_format($summary['read'], 0, ',', '.') }}</dd><span>sudah membuka, belum konfirmasi</span></a>
                    <a href="{{ $link('overdue') }}" class="{{ $summary['overdue'] ? 'is-warn' : '' }}"><dt>Lewat batas</dt><dd>{{ number_format($summary['overdue'], 0, ',', '.') }}</dd><span>belum konfirmasi sampai batasnya</span></a>
                    <a href="{{ $link('acknowledged') }}"><dt>Sudah konfirmasi</dt><dd>{{ number_format($summary['acknowledged'], 0, ',', '.') }}</dd><span>membaca dan memahami</span></a>
                </dl>
            </section>

            <div class="dt-layout">
                <section class="pr-panel" aria-labelledby="h-list">
                    <div class="pr-panel-head">
                        <div>
                            <h2 class="pr-panel-title" id="h-list">{{ $states[$state ?? ''] ?? 'Semua penerima' }}</h2>
                            <span class="pr-panel-sub">{{ number_format($rows->total(), 0, ',', '.') }} karyawan{{ $filtered ? ' sesuai filter' : '' }}. Yang belum konfirmasi di atas.</span>
                        </div>
                    </div>
                    <form method="GET" class="bl-filters" role="search" aria-label="Saring penerima">
                        <div class="bl-field bl-grow">
                            <label for="d-q">Cari</label>
                            <input type="search" id="d-q" name="q" value="{{ request('q') }}" placeholder="Nama atau NIP">
                        </div>
                        <div class="bl-field">
                            <label for="d-state">Status</label>
                            <select id="d-state" name="state">@foreach ($states as $k => $label)<option value="{{ $k }}" @selected(($state ?? '') === $k)>{{ $label }}{{ $k === 'removed' ? " ({$removed})" : '' }}</option>@endforeach</select>
                        </div>
                        <div class="bl-field">
                            <label for="d-store">Lokasi</label>
                            <select id="d-store" name="store"><option value="">Semua lokasi</option>@foreach ($stores as $id => $name)<option value="{{ $id }}" @selected(request('store') === $id)>{{ $name }}</option>@endforeach</select>
                        </div>
                        <div class="bl-field">
                            <label for="d-dept">Departemen</label>
                            <select id="d-dept" name="department"><option value="">Semua departemen</option>@foreach ($departments as $id => $name)<option value="{{ $id }}" @selected(request('department') === $id)>{{ $name }}</option>@endforeach</select>
                        </div>
                        <div class="bl-actions">
                            <button type="submit" class="pr-btn">Terapkan</button>
                            @if ($filtered)<a href="{{ route('sop.distribution.index', $version->id) }}" class="pr-btn">Reset</a>@endif
                        </div>
                    </form>

                    @if ($rows->isEmpty())
                        <div class="bl-empty"><p>{{ $filtered ? 'Tidak ada penerima yang cocok dengan filter ini.' : 'Belum ada penerima.' }}</p></div>
                    @else
                        <div class="sp-table-wrap">
                            <table class="sp-table">
                                <thead>
                                    <tr><th scope="col">Karyawan</th><th scope="col">Lokasi</th><th scope="col">Diterima</th><th scope="col">Dibuka</th><th scope="col">Konfirmasi</th>@if ($manage)<th scope="col"><span class="sr-only">Aksi</span></th>@endif</tr>
                                </thead>
                                <tbody>
                                    @foreach ($rows as $r)
                                        @php $overdue = !$r->acknowledged_at && $r->due_at && $r->due_at < $today; @endphp
                                        <tr>
                                            <td><strong>{{ $r->employee_name }}</strong><small>{{ collect([$r->employee_pengenal, $r->position])->filter()->implode(', ') }}</small></td>
                                            <td>{{ $r->store ?? '-' }}<small>{{ $r->department }}</small></td>
                                            <td>{{ $day($r->distributed_at) }}<small>{{ \App\Models\SopDistribution::SOURCE_LABELS[$r->source] ?? $r->source }}</small></td>
                                            <td>{{ $dt($r->read_at) ?? 'Belum' }}</td>
                                            <td>
                                                @if ($r->removed_at)
                                                    <span class="sp-st">Dikeluarkan {{ $day($r->removed_at) }}</span>
                                                @elseif ($r->acknowledged_at)
                                                    <span class="sp-st is-acknowledged">{{ $dt($r->acknowledged_at) }}</span>
                                                @else
                                                    <span class="sp-due {{ $overdue ? 'is-overdue' : '' }}">{{ $r->due_at ? ($overdue ? 'Lewat batas ' : 'Batas ') . $day($r->due_at) : 'Belum' }}</span>
                                                @endif
                                            </td>
                                            @if ($manage)
                                                <td>
                                                    @unless ($r->removed_at)
                                                        <form method="POST" action="{{ route('sop.distribution.destroy', [$version->id, $r->id]) }}" class="sp-remove" data-name="{{ $r->employee_name }}">@csrf @method('DELETE')
                                                            <button type="submit" class="sp-link-btn">Keluarkan</button>
                                                        </form>
                                                    @endunless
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
                    @if ($manage)
                        <section class="pr-panel" aria-labelledby="h-add">
                            <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-add">Tambah penerima</h2><span class="pr-panel-sub">Karyawan di luar scope yang juga wajib membaca SOP ini.</span></div></div>
                            <form method="POST" action="{{ route('sop.distribution.store', $version->id) }}" class="emp-fields">
                                @csrf
                                <div class="emp-field">
                                    <label for="add-people" class="sr-only">Karyawan</label>
                                    <select id="add-people" name="employees[]" multiple class="sp-select" data-placeholder="Pilih karyawan">
                                        @foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->employee_name }}{{ $p->employee_pengenal ? ' (' . $p->employee_pengenal . ')' : '' }}</option>@endforeach
                                    </select>
                                </div>
                                <div><button type="submit" class="pr-btn pr-btn-primary"><i class="fas fa-user-plus" aria-hidden="true"></i> Tambahkan</button></div>
                            </form>
                        </section>
                        <section class="pr-panel" aria-labelledby="h-sync">
                            <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-sync">Cocokkan dengan scope</h2>
                                <span class="pr-panel-sub">Berjalan otomatis setiap malam. Jalankan sekarang kalau baru ada karyawan baru atau mutasi. Tambahan manual tidak dikeluarkan.</span></div></div>
                            <form method="POST" action="{{ route('sop.distribution.sync', $version->id) }}" style="padding:0 var(--pr-space-lg) var(--pr-space-md)">
                                @csrf
                                <button type="submit" class="pr-btn"><i class="fas fa-rotate" aria-hidden="true"></i> Cocokkan sekarang</button>
                            </form>
                        </section>
                    @endif
                    <section class="pr-panel" aria-labelledby="h-how">
                        <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-how">Arti status</h2></div></div>
                        <ul class="dt-rules">
                            <li>Dibuka: karyawan sudah membuka halaman SOP.</li>
                            <li>Konfirmasi: karyawan mencentang pernyataan sudah membaca dan memahami.</li>
                            <li>Dikeluarkan: tidak lagi masuk scope (mutasi atau tidak aktif) atau dikeluarkan HR. Riwayat bacanya tetap.</li>
                        </ul>
                    </section>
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
            document.querySelectorAll('.bl-filters select').forEach(el => el.addEventListener('change', () => el.form.submit()));
            document.querySelectorAll('.sp-remove').forEach(f => f.addEventListener('submit', e => {
                e.preventDefault();
                Swal.fire({ icon: 'warning', title: `Keluarkan ${f.dataset.name}?`, text: 'Ia tidak lagi wajib membaca SOP ini. Riwayat bacanya tetap tersimpan.',
                    showCancelButton: true, confirmButtonText: 'Keluarkan', cancelButtonText: 'Kembali', confirmButtonColor: '#b91c1c' })
                    .then(r => { if (r.isConfirmed) HTMLFormElement.prototype.submit.call(f); });
            }));
        });
    </script>
@endpush
