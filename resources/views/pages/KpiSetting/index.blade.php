@extends('layouts.app')
@section('title', 'KPI Setting')
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    @include('pages.Documenttype._styles')
    @include('pages.BeritaAcara._list_styles')
    @include('pages.Kpi._styles')
    <style>
        .as-list { margin: 0; padding: 0; list-style: none; }
        .as-item { border-bottom: 1px solid var(--pr-rule); }
        .as-item > summary { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--pr-space-md); align-items: center; padding: var(--pr-space-sm) var(--pr-space-lg); cursor: pointer; list-style: none; }
        .as-item > summary::-webkit-details-marker { display: none; }
        .as-item > summary:hover, .as-item[open] > summary { background: var(--pr-paper); }
        .as-item > summary:focus-visible { outline: 2px solid var(--pr-focus); outline-offset: -2px; }
        .as-name { font-weight: 700; font-size: var(--pr-text-sm); }
        .as-meta { display: block; font-size: var(--pr-text-xs); color: var(--pr-ink-2); }
        .as-tags { display: flex; gap: var(--pr-space-xs); flex-wrap: wrap; justify-content: flex-end; }
        .as-tag { padding: 1px 8px; border-radius: var(--pr-pill); background: var(--pr-paper-2); font-size: var(--pr-text-xs); font-weight: 700; color: var(--pr-ink-2); }
        .as-tag.is-on { background: var(--pr-accent-soft); color: var(--pr-accent-strong); }
        .as-tag.is-warn { background: var(--pr-warn-soft); color: var(--pr-warn); }
        .as-form { display: grid; gap: var(--pr-space-sm); padding: var(--pr-space-sm) var(--pr-space-lg) var(--pr-space-md); }
        .as-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr)); gap: var(--pr-space-sm); }
        .as-form label { display: block; margin-bottom: 2px; font-size: var(--pr-text-xs); font-weight: 700; color: var(--pr-ink-2); }
        .as-form .emp-input { max-width: none; height: 36px; font-size: var(--pr-text-sm); }
        .as-form textarea.ba-textarea { min-height: 60px; font-size: var(--pr-text-sm); }
        .as-check { display: flex !important; gap: 6px; align-items: center; font-weight: 400 !important; color: var(--pr-ink) !important; font-size: var(--pr-text-sm) !important; }
        .as-check input { accent-color: var(--pr-accent-strong); }
        .as-actions { display: flex; flex-wrap: wrap; gap: var(--pr-space-xs); justify-content: space-between; align-items: center; }
        .as-scale { display: grid; grid-template-columns: 140px 100px minmax(0, 1fr) auto; gap: var(--pr-space-sm); align-items: end; }
        @media (max-width: 64rem) { .as-form .emp-input, .as-form textarea { font-size: 16px; } }
    </style>
@endpush

@section('main')
    @php
        $fmtDate = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('d M Y') : '-';
        $fmt = fn($v) => \App\Services\KpiService::fmt($v);
        $tabLabels = ['periods' => 'Periode', 'templates' => 'Template per position', 'scales' => 'Skala skor'];
    @endphp
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>People</li><li><a href="{{ route('kpi.index') }}">KPI</a></li><li aria-current="page">Pengaturan</li></ol>
                    <h1 class="pr-title">KPI Setting</h1>
                    <p class="pr-lede">Atur periode KPI, indikator dan bobot per position, serta konversi capaian ke skor. Perubahan template hanya berlaku untuk KPI yang dibuat setelahnya.</p>
                </div>
            </header>

            @if (session('success'))<p class="bl-notice is-ok" role="status">{{ session('success') }}</p>@endif
            @if (session('error'))<p class="bl-notice is-warn" role="alert">{{ session('error') }}</p>@endif
            @if ($errors->any())
                <div class="emp-errors" role="alert"><strong>Belum bisa disimpan.</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif

            <datalist id="kpi-units">@foreach (\App\Models\KpiTemplateItem::UNITS as $u)<option value="{{ $u }}">@endforeach</datalist>

            <section class="pr-panel">
                <nav class="ba-tabs" aria-label="Bagian pengaturan">
                    @foreach ($tabLabels as $t => $label)
                        <a href="{{ route('kpisetting.index', ['tab' => $t]) }}" class="ba-tab" @if ($tab === $t) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>

                @if ($tab === 'periods')
                    <div class="pr-panel-head"><div><h2 class="pr-panel-title">Periode</h2><span class="pr-panel-sub">Tanggal bebas: bulanan, kuartalan, atau tahunan. Karyawan dengan CreateKpi bisa membuat dan mengajukan KPI dari tanggal mulai sampai batas pengisian. Revisi tetap bisa diajukan setelah batas lewat.</span></div></div>
                    <ul class="as-list">
                        @forelse ($periods as $p)
                            <li>
                                <details class="as-item">
                                    <summary>
                                        <span><span class="as-name">{{ $p->name }}</span><span class="as-meta">{{ $fmtDate($p->start_date) }} s/d {{ $fmtDate($p->end_date) }}, isi sampai {{ $fmtDate($p->submit_until) }}. Capaian maks {{ $p->achievement_cap }}%. {{ $p->kpis_count }} KPI.</span></span>
                                        <span class="as-tags">
                                            @if ($p->isOpen())<span class="as-tag is-on">Sedang dibuka</span>
                                            @elseif (!$p->is_active)<span class="as-tag">Nonaktif</span>
                                            @elseif (today()->lt($p->start_date))<span class="as-tag">Akan datang</span>
                                            @else<span class="as-tag">Ditutup</span>@endif
                                        </span>
                                    </summary>
                                    @include('pages.KpiSetting._period_form', ['p' => $p])
                                </details>
                            </li>
                        @empty
                            <li class="bl-empty"><p>Belum ada periode. Tambahkan di bawah supaya karyawan bisa mengisi KPI.</p></li>
                        @endforelse
                    </ul>
                    <div class="pr-panel-head" style="border-top:1px solid var(--pr-rule)"><div><h2 class="pr-panel-title">Tambah periode</h2></div></div>
                    @include('pages.KpiSetting._period_form', ['p' => null])
                @endif

                @if ($tab === 'templates')
                    <div class="pr-panel-head"><div><h2 class="pr-panel-title">Template per position</h2><span class="pr-panel-sub">Satu template per position. Total bobot harus 100%. "Makin rendah makin baik" untuk indikator seperti komplain atau keterlambatan. Target bawaan boleh dikosongkan kalau target tiap orang berbeda.</span></div></div>
                    <ul class="as-list">
                        @forelse ($templates as $t)
                            <li>
                                <details class="as-item">
                                    <summary>
                                        <span><span class="as-name">{{ $t->position?->name ?? 'Position terhapus' }}</span><span class="as-meta">{{ $t->items->count() }} indikator: {{ $t->items->map(fn($i) => $i->name . ' ' . $fmt($i->weight) . '%')->implode(', ') }}</span></span>
                                        <span class="as-tags">
                                            @if (abs($t->items->sum('weight') - 100) > 0.001)<span class="as-tag is-warn">Bobot {{ $fmt($t->items->sum('weight')) }}%</span>@endif
                                            @unless ($t->is_active)<span class="as-tag">Nonaktif</span>@endunless
                                        </span>
                                    </summary>
                                    @include('pages.KpiSetting._template_form', ['t' => $t])
                                </details>
                            </li>
                        @empty
                            <li class="bl-empty"><p>Belum ada template. Tambahkan template untuk tiap position yang diberi KPI.</p></li>
                        @endforelse
                    </ul>
                    <div class="pr-panel-head" style="border-top:1px solid var(--pr-rule)"><div><h2 class="pr-panel-title">Tambah template</h2><span class="pr-panel-sub">{{ $positions->count() }} position belum punya template.</span></div></div>
                    @if ($positions->isEmpty())
                        <p class="emp-help" style="padding:0 var(--pr-space-lg) var(--pr-space-md)">Semua position sudah punya template.</p>
                    @else
                        @include('pages.KpiSetting._template_form', ['t' => null])
                    @endif
                @endif

                @if ($tab === 'scales')
                    <div class="pr-panel-head"><div><h2 class="pr-panel-title">Skala skor</h2><span class="pr-panel-sub">Capaian tiap indikator dicocokkan dari batas tertinggi: capaian &ge; batas mendapat skor itu. Skala terbawah harus mulai dari 0%. Nilai akhir = rata-rata skor tertimbang bobot, labelnya dari skor terdekat.</span></div></div>
                    <form method="POST" action="{{ route('kpisetting.scales.update') }}" class="as-form">
                        @csrf @method('PUT')
                        <div id="scale-rows" style="display:grid;gap:var(--pr-space-sm)">
                            @foreach (old('scales', $scales->map(fn($s) => ['id' => $s->id, 'min_achievement' => $s->min_achievement, 'score' => $s->score, 'label' => $s->label])->all()) as $i => $s)
                                <div class="as-scale">
                                    <input type="hidden" name="scales[{{ $i }}][id]" value="{{ $s['id'] ?? '' }}">
                                    <div><label for="s-min-{{ $i }}">Capaian &ge; (%)</label><input type="number" id="s-min-{{ $i }}" name="scales[{{ $i }}][min_achievement]" value="{{ $s['min_achievement'] }}" min="0" max="300" step="0.01" class="emp-input" required></div>
                                    <div><label for="s-score-{{ $i }}">Skor</label><input type="number" id="s-score-{{ $i }}" name="scales[{{ $i }}][score]" value="{{ $s['score'] }}" min="1" max="5" step="1" class="emp-input" required></div>
                                    <div><label for="s-label-{{ $i }}">Label</label><input type="text" id="s-label-{{ $i }}" name="scales[{{ $i }}][label]" value="{{ $s['label'] }}" maxlength="60" class="emp-input" required></div>
                                    <button type="button" class="pr-btn pr-btn-sm" data-remove-scale>Hapus</button>
                                </div>
                            @endforeach
                        </div>
                        <div class="as-actions">
                            <button type="button" class="pr-btn pr-btn-sm" id="add-scale"><i class="fas fa-plus" aria-hidden="true"></i> Tambah skala</button>
                            <button type="submit" class="pr-btn pr-btn-primary pr-btn-sm">Simpan skala</button>
                        </div>
                    </form>
                @endif
            </section>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        (function () {
            document.querySelectorAll('form[data-confirm]').forEach(form => form.addEventListener('submit', function (e) {
                e.preventDefault();
                Swal.fire({ icon: 'warning', title: 'Yakin?', text: form.dataset.confirm, showCancelButton: true, confirmButtonText: 'Hapus', cancelButtonText: 'Batal', confirmButtonColor: '#b91c1c' })
                    .then(r => { if (r.isConfirmed) form.submit(); });
            }));

            // Template: tambah/hapus baris indikator & total bobot
            let seq = 1000;
            document.querySelectorAll('[data-template-form]').forEach(form => {
                const body = form.querySelector('[data-rows]');
                const total = form.querySelector('[data-weight-total]');
                const sum = () => {
                    const t = [...body.querySelectorAll('[data-weight]')].reduce((a, el) => a + (parseFloat(el.value) || 0), 0);
                    const r = Math.round(t * 100) / 100;
                    total.textContent = 'Total bobot ' + r.toLocaleString('id-ID') + '%';
                    total.className = 'as-tag ' + (Math.abs(r - 100) < 0.001 ? 'is-on' : 'is-warn');
                    return r;
                };
                body.addEventListener('input', sum);
                form.querySelector('[data-add-row]').addEventListener('click', () => {
                    const tr = body.querySelector('tr').cloneNode(true);
                    const i = seq++;
                    tr.querySelectorAll('input, select').forEach(el => {
                        el.name = el.name.replace(/items\[[^\]]+\]/, 'items[' + i + ']');
                        if (el.tagName === 'SELECT') el.selectedIndex = 0; else el.value = el.name.endsWith('[unit]') ? '%' : '';
                    });
                    body.appendChild(tr);
                    tr.querySelector('input').focus();
                    sum();
                });
                body.addEventListener('click', e => {
                    const b = e.target.closest('[data-remove-row]');
                    if (b && body.children.length > 1) { b.closest('tr').remove(); sum(); }
                });
                form.addEventListener('submit', e => {
                    const r = sum();
                    if (Math.abs(r - 100) > 0.001) { e.preventDefault(); Swal.fire({ icon: 'error', title: 'Total bobot harus 100%', text: 'Sekarang ' + r.toLocaleString('id-ID') + '%.' }); }
                });
                sum();
            });

            const rows = document.getElementById('scale-rows');
            if (!rows) return;
            let next = rows.children.length + 100;
            document.getElementById('add-scale').addEventListener('click', () => {
                const i = next++;
                const div = document.createElement('div');
                div.className = 'as-scale';
                div.innerHTML = `<input type="hidden" name="scales[${i}][id]" value="">
                    <div><label for="s-min-${i}">Capaian &ge; (%)</label><input type="number" id="s-min-${i}" name="scales[${i}][min_achievement]" min="0" max="300" step="0.01" class="emp-input" required></div>
                    <div><label for="s-score-${i}">Skor</label><input type="number" id="s-score-${i}" name="scales[${i}][score]" min="1" max="5" step="1" class="emp-input" required></div>
                    <div><label for="s-label-${i}">Label</label><input type="text" id="s-label-${i}" name="scales[${i}][label]" maxlength="60" class="emp-input" required></div>
                    <button type="button" class="pr-btn pr-btn-sm" data-remove-scale>Hapus</button>`;
                rows.appendChild(div);
                div.querySelector('input[type=number]').focus();
            });
            rows.addEventListener('click', e => {
                const btn = e.target.closest('[data-remove-scale]');
                if (btn && rows.children.length > 2) btn.closest('.as-scale').remove();
            });
        })();
    </script>
@endpush
