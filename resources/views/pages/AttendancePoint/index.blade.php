@extends('layouts.app')
@section('title', 'Attendance Mobile Setting')
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    @include('pages.AttendancePoint._styles')
@endpush

@section('main')
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>Attendance Mobile</li><li aria-current="page">Setting</li></ol>
                    <h1 class="pr-title">Titik absen</h1>
                    <p class="pr-lede">Karyawan bertipe absen <strong>Titik absen</strong> (location_flexible) hanya bisa absen lewat aplikasi di radius titik yang ditugaskan kepadanya. Store tidak dihitung untuk tipe ini.</p>
                </div>
                <div class="pr-actions">
                    <a href="{{ route('attendancepoint.create') }}" class="pr-btn pr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> Tambah titik absen</a>
                </div>
            </header>

            @if (session('success'))<p class="sk-notice is-ok" role="status">{{ session('success') }}</p>@endif
            @if (session('error'))<p class="sk-notice is-warn" role="alert">{{ session('error') }}</p>@endif

            <section class="pr-panel" aria-label="Ringkasan">
                <dl class="ap-stats">
                    <div><dt>Titik aktif</dt><dd>{{ $stats['active'] }}</dd><span>bisa dipakai absen</span></div>
                    <div><dt>Karyawan titik absen</dt><dd>{{ $stats['employees'] }}</dd><span>bertipe location_flexible</span></div>
                    <div class="{{ $stats['without'] ? 'is-warn' : '' }}"><dt>Belum punya titik</dt><dd>{{ $stats['without'] }}</dd><span>tidak bisa absen sampai ditugaskan</span></div>
                    <div><dt>Absen 30 hari</dt><dd>{{ $stats['used_30d'] }}</dd><span>check-in &amp; check-out di titik ini</span></div>
                </dl>
            </section>

            @if ($withoutPoint->isNotEmpty())
                <section class="pr-panel" aria-labelledby="h-missing">
                    <div class="pr-panel-head"><div>
                        <h2 class="pr-panel-title" id="h-missing">Karyawan titik absen tanpa titik aktif ({{ $withoutPoint->count() }})</h2>
                        <span class="pr-panel-sub">Aplikasi mengunci absen mereka sampai ditambahkan ke salah satu titik.</span>
                    </div></div>
                    <p class="ap-missing">{{ $withoutPoint->map(fn($e) => $e->employee_name . ($e->employee_pengenal ? ' (' . $e->employee_pengenal . ')' : ''))->implode(', ') }}</p>
                </section>
            @endif

            <section class="pr-panel" aria-labelledby="h-map">
                <div class="pr-panel-head"><div>
                    <h2 class="pr-panel-title" id="h-map">Peta titik absen</h2>
                    <span class="pr-panel-sub">Lingkaran menunjukkan radius tiap titik. Yang nonaktif digambar putus-putus.</span>
                </div></div>
                <div id="ap-map" class="ap-map" role="img" aria-label="Peta {{ $points->count() }} titik absen"></div>
                <p class="ap-map-state" id="ap-map-state"></p>
            </section>

            <section class="pr-panel" aria-labelledby="h-list">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="h-list">Daftar titik ({{ $points->count() }})</h2>
                        <span class="pr-panel-sub">Titik yang sudah dipakai absen tidak bisa dihapus; nonaktifkan saja.</span>
                    </div>
                    <form method="GET" class="pr-search" role="search">
                        <i class="fas fa-search" aria-hidden="true"></i>
                        <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari titik, alamat, atau karyawan" aria-label="Cari titik absen">
                    </form>
                </div>
                @if ($points->isEmpty())
                    <p class="sk-empty">{{ request('q') ? 'Tidak ada titik yang cocok dengan pencarian.' : 'Belum ada titik absen. Tambahkan titik pertama dari tombol di atas.' }}</p>
                @else
                    <ul class="ap-list">
                        @foreach ($points as $p)
                            <li class="ap-row {{ $p->is_active ? '' : 'is-off' }}">
                                <div class="ap-main">
                                    <span class="ap-name">{{ $p->name }} @if (!$p->is_active)<span class="sk-badge is-cancelled">Nonaktif</span>@endif</span>
                                    <span class="ap-meta">
                                        {{ $p->address ? $p->address . '. ' : '' }}Radius {{ number_format($p->radius, 0, ',', '.') }} m.
                                        <a class="ap-link" href="https://www.google.com/maps?q={{ $p->latitude }},{{ $p->longitude }}" target="_blank" rel="noopener">Buka di Google Maps</a>.
                                        {{ ($usage[$p->id] ?? 0) ? ($usage[$p->id] . ' absen dalam 30 hari.') : 'Belum dipakai absen dalam 30 hari.' }}
                                    </span>
                                    <span class="ap-people">
                                        @if ($p->employees_count)
                                            {{ $p->employees_count }} karyawan: {{ $p->employees->take(8)->pluck('employee_name')->implode(', ') }}{{ $p->employees_count > 8 ? ', dan ' . ($p->employees_count - 8) . ' lainnya' : '' }}.
                                        @else
                                            Belum ada karyawan; titik ini belum bisa dipakai siapa pun.
                                        @endif
                                    </span>
                                </div>
                                <div class="ap-actions">
                                    <a href="{{ route('attendancepoint.edit', $p->id) }}" class="pr-btn pr-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> Ubah</a>
                                    <form method="POST" action="{{ route('attendancepoint.toggle', $p->id) }}">
                                        @csrf
                                        <button type="submit" class="pr-btn pr-btn-sm">{{ $p->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </section>
    </div>
@endsection

@php
    $mapPoints = $points->map(fn($p) => ['name' => $p->name, 'lat' => $p->latitude, 'lng' => $p->longitude, 'radius' => $p->radius, 'active' => $p->is_active, 'count' => $p->employees_count])->values();
@endphp
@push('scripts')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
    <script>
        (function() {
            const POINTS = @json($mapPoints);
            const state = document.getElementById('ap-map-state');
            if (typeof L === 'undefined') { state.textContent = 'Peta tidak bisa dimuat. Daftar titik di bawah tetap lengkap.'; return; }
            const map = L.map('ap-map', { scrollWheelZoom: false }).setView([-8.65, 115.2167], 10);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);
            const accent = getComputedStyle(document.documentElement).getPropertyValue('--pr-accent').trim() || 'currentColor';
            const muted = getComputedStyle(document.documentElement).getPropertyValue('--pr-muted').trim() || 'currentColor';
            const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            const layers = POINTS.map(p => {
                const c = L.circle([p.lat, p.lng], { radius: p.radius, color: p.active ? accent : muted, weight: 2, dashArray: p.active ? null : '6 6', fillOpacity: p.active ? 0.15 : 0.05 }).addTo(map);
                c.bindPopup(`<strong>${esc(p.name)}</strong><br>Radius ${p.radius.toLocaleString('id-ID')} m, ${p.count} karyawan${p.active ? '' : ', nonaktif'}`);
                return c;
            });
            if (layers.length) map.fitBounds(L.featureGroup(layers).getBounds().pad(0.2));
            state.textContent = layers.length ? `${layers.length} titik di peta. Klik lingkaran untuk detail.` : 'Belum ada titik untuk ditampilkan.';
        })();
    </script>
@endpush
