@extends('layouts.app')
@section('title', 'Appraisal Setting')
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    @include('pages.Documenttype._styles')
    @include('pages.BeritaAcara._list_styles')
    @include('pages.Appraisal._styles')
    <style>
        .as-list { margin: 0; padding: 0; list-style: none; }
        .as-item { border-bottom: 1px solid var(--pr-rule); }
        .as-item > summary { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--pr-space-md); align-items: center; padding: var(--pr-space-sm) var(--pr-space-lg); cursor: pointer; list-style: none; }
        .as-item > summary::-webkit-details-marker { display: none; }
        .as-item > summary:hover { background: var(--pr-paper); }
        .as-item > summary:focus-visible { outline: 2px solid var(--pr-focus); outline-offset: -2px; }
        .as-item[open] > summary { background: var(--pr-paper); }
        .as-name { font-weight: 700; font-size: var(--pr-text-sm); }
        .as-meta { display: block; font-size: var(--pr-text-xs); color: var(--pr-ink-2); }
        .as-tags { display: flex; gap: var(--pr-space-xs); flex-wrap: wrap; justify-content: flex-end; }
        .as-tag { padding: 1px 8px; border-radius: var(--pr-pill); background: var(--pr-paper-2); font-size: var(--pr-text-xs); font-weight: 700; color: var(--pr-ink-2); }
        .as-tag.is-on { background: var(--pr-accent-soft); color: var(--pr-accent-strong); }
        .as-tag.is-warn { background: var(--pr-warn-soft); color: var(--pr-warn); }
        .as-form { display: grid; gap: var(--pr-space-sm); padding: var(--pr-space-sm) var(--pr-space-lg) var(--pr-space-md); }
        .as-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr)); gap: var(--pr-space-sm); }
        .as-levels { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr)); gap: var(--pr-space-sm); }
        .as-form label { display: block; margin-bottom: 2px; font-size: var(--pr-text-xs); font-weight: 700; color: var(--pr-ink-2); }
        .as-form .emp-input { max-width: none; height: 36px; font-size: var(--pr-text-sm); }
        .as-form textarea.ba-textarea { min-height: 70px; font-size: var(--pr-text-sm); }
        .as-check { display: flex !important; gap: 6px; align-items: center; font-weight: 400 !important; color: var(--pr-ink) !important; font-size: var(--pr-text-sm) !important; }
        .as-check input { accent-color: var(--pr-accent-strong); }
        .as-actions { display: flex; flex-wrap: wrap; gap: var(--pr-space-xs); justify-content: space-between; }
        .as-factors { margin: 0 0 0 var(--pr-space-lg); padding: 0; list-style: none; border-left: 2px solid var(--pr-rule); }
        .as-grade { display: grid; grid-template-columns: minmax(0, 1fr) 140px auto; gap: var(--pr-space-sm); align-items: end; }
        @media (max-width: 64rem) { .as-form .emp-input, .as-form textarea { font-size: 16px; } }
    </style>
@endpush

@section('main')
    @php
        $fmt = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('d M Y') : '-';
        $tabLabels = ['periods' => 'Jadwal periode', 'factors' => 'Kategori & faktor', 'grades' => 'Grade kinerja'];
        $levelHeads = ['1. Melampaui harapan', '2. Sangat bagus', '3. Bagus', '4. Perlu perbaikan', '5. Sangat perlu perbaikan'];
    @endphp
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>People</li><li><a href="{{ route('appraisal.index') }}">Appraisal</a></li><li aria-current="page">Pengaturan</li></ol>
                    <h1 class="pr-title">Appraisal Setting</h1>
                    <p class="pr-lede">Atur kapan appraisal dibuka, faktor yang dinilai, dan batas grade kinerja. Perubahan faktor hanya berlaku untuk appraisal yang dibuat setelahnya.</p>
                </div>
            </header>

            @if (session('success'))<p class="bl-notice is-ok" role="status">{{ session('success') }}</p>@endif
            @if (session('error'))<p class="bl-notice is-warn" role="alert">{{ session('error') }}</p>@endif
            @if ($errors->any())
                <div class="emp-errors" role="alert"><strong>Belum bisa disimpan.</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif

            <section class="pr-panel">
                <nav class="ba-tabs" aria-label="Bagian pengaturan">
                    @foreach ($tabLabels as $t => $label)
                        <a href="{{ route('appraisalsetting.index', ['tab' => $t]) }}" class="ba-tab" @if ($tab === $t) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>

                @if ($tab === 'periods')
                    <div class="pr-panel-head"><div><h2 class="pr-panel-title">Jadwal periode</h2><span class="pr-panel-sub">Karyawan dengan CreateAppraisal hanya bisa membuat appraisal di antara tanggal mulai dan selesai periode yang aktif. Revisi tetap bisa diajukan setelah periode ditutup.</span></div></div>
                    <ul class="as-list">
                        @forelse ($periods as $p)
                            <li>
                                <details class="as-item">
                                    <summary>
                                        <span><span class="as-name">{{ $p->name }}</span><span class="as-meta">{{ $fmt($p->start_date) }} s/d {{ $fmt($p->end_date) }}{{ $p->effective_date ? ', berlaku ' . $fmt($p->effective_date) : '' }}. {{ $p->appraisals_count }} appraisal.</span></span>
                                        <span class="as-tags">
                                            @if ($p->isOpen())<span class="as-tag is-on">Sedang dibuka</span>
                                            @elseif (!$p->is_active)<span class="as-tag">Nonaktif</span>
                                            @elseif (today()->lt($p->start_date))<span class="as-tag">Akan datang</span>
                                            @else<span class="as-tag">Selesai</span>@endif
                                        </span>
                                    </summary>
                                    @include('pages.AppraisalSetting._period_form', ['p' => $p])
                                </details>
                            </li>
                        @empty
                            <li class="bl-empty"><p>Belum ada periode. Tambahkan di bawah supaya karyawan bisa membuat appraisal.</p></li>
                        @endforelse
                    </ul>
                    <div class="pr-panel-head" style="border-top:1px solid var(--pr-rule)"><div><h2 class="pr-panel-title">Tambah periode</h2></div></div>
                    @include('pages.AppraisalSetting._period_form', ['p' => null])
                @endif

                @if ($tab === 'factors')
                    <div class="pr-panel-head"><div><h2 class="pr-panel-title">Kategori & faktor</h2><span class="pr-panel-sub">Nilai 1 = melampaui harapan, 5 = sangat perlu perbaikan. Kategori "hanya supervisor" dinilai untuk karyawan yang punya bawahan (penilai bisa mengubahnya). Bobot dipakai untuk rata-rata kinerja keseluruhan.</span></div></div>
                    <ul class="as-list">
                        @forelse ($categories as $c)
                            <li>
                                <details class="as-item">
                                    <summary>
                                        <span><span class="as-name">{{ $c->name }}</span><span class="as-meta">Urutan {{ $c->sort_order }}, {{ $c->factors->count() }} faktor</span></span>
                                        <span class="as-tags">
                                            @if ($c->supervisor_only)<span class="as-tag is-warn">Hanya supervisor</span>@endif
                                            @unless ($c->is_active)<span class="as-tag">Nonaktif</span>@endunless
                                        </span>
                                    </summary>
                                    <form method="POST" action="{{ route('appraisalsetting.categories.update', $c->id) }}" class="as-form">
                                        @csrf @method('PUT')
                                        @include('pages.AppraisalSetting._category_fields', ['c' => $c])
                                        <div class="as-actions">
                                            <button type="submit" class="pr-btn pr-btn-primary pr-btn-sm">Simpan kategori</button>
                                            <button type="submit" form="del-cat-{{ $c->id }}" class="pr-btn pr-btn-sm ba-danger">Hapus kategori</button>
                                        </div>
                                    </form>
                                    <form method="POST" action="{{ route('appraisalsetting.categories.destroy', $c->id) }}" id="del-cat-{{ $c->id }}" data-confirm="Hapus kategori {{ $c->name }} beserta {{ $c->factors->count() }} faktornya? Appraisal yang sudah dibuat tidak berubah.">@csrf @method('DELETE')</form>
                                </details>
                                <ul class="as-factors">
                                    @foreach ($c->factors as $f)
                                        <li>
                                            <details class="as-item">
                                                <summary>
                                                    <span><span class="as-name">{{ $f->name }}</span><span class="as-meta">{{ $f->description ?: 'Tanpa uraian' }}. Bobot {{ rtrim(rtrim(number_format($f->weight, 2), '0'), '.') }}, urutan {{ $f->sort_order }}.</span></span>
                                                    <span class="as-tags">@unless ($f->is_active)<span class="as-tag">Nonaktif</span>@endunless</span>
                                                </summary>
                                                <form method="POST" action="{{ route('appraisalsetting.factors.update', $f->id) }}" class="as-form">
                                                    @csrf @method('PUT')
                                                    @include('pages.AppraisalSetting._factor_fields', ['f' => $f])
                                                    <div class="as-actions">
                                                        <button type="submit" class="pr-btn pr-btn-primary pr-btn-sm">Simpan faktor</button>
                                                        <button type="submit" form="del-fac-{{ $f->id }}" class="pr-btn pr-btn-sm ba-danger">Hapus faktor</button>
                                                    </div>
                                                </form>
                                                <form method="POST" action="{{ route('appraisalsetting.factors.destroy', $f->id) }}" id="del-fac-{{ $f->id }}" data-confirm="Hapus faktor {{ $f->name }}? Appraisal yang sudah dibuat tidak berubah.">@csrf @method('DELETE')</form>
                                            </details>
                                        </li>
                                    @endforeach
                                </ul>
                            </li>
                        @empty
                            <li class="bl-empty"><p>Belum ada kategori.</p></li>
                        @endforelse
                    </ul>

                    <div class="pr-panel-head" style="border-top:1px solid var(--pr-rule)"><div><h2 class="pr-panel-title">Tambah faktor</h2></div></div>
                    @if ($categories->isEmpty())
                        <p class="emp-help" style="padding:0 var(--pr-space-lg)">Tambahkan kategori dulu.</p>
                    @else
                        <form method="POST" action="{{ route('appraisalsetting.factors.store') }}" class="as-form">
                            @csrf
                            @include('pages.AppraisalSetting._factor_fields', ['f' => null])
                            <div><button type="submit" class="pr-btn pr-btn-primary pr-btn-sm"><i class="fas fa-plus" aria-hidden="true"></i> Tambah faktor</button></div>
                        </form>
                    @endif

                    <div class="pr-panel-head" style="border-top:1px solid var(--pr-rule)"><div><h2 class="pr-panel-title">Tambah kategori</h2></div></div>
                    <form method="POST" action="{{ route('appraisalsetting.categories.store') }}" class="as-form">
                        @csrf
                        @include('pages.AppraisalSetting._category_fields', ['c' => null])
                        <div><button type="submit" class="pr-btn pr-btn-primary pr-btn-sm"><i class="fas fa-plus" aria-hidden="true"></i> Tambah kategori</button></div>
                    </form>
                @endif

                @if ($tab === 'grades')
                    <div class="pr-panel-head"><div><h2 class="pr-panel-title">Grade kinerja keseluruhan</h2><span class="pr-panel-sub">Rata-rata nilai dicocokkan dari batas terkecil: nilai &le; batas masuk grade itu. Grade terakhir harus berbatas 5.00.</span></div></div>
                    <form method="POST" action="{{ route('appraisalsetting.grades.update') }}" class="as-form" id="grades-form">
                        @csrf @method('PUT')
                        <div id="grade-rows" style="display:grid;gap:var(--pr-space-sm)">
                            @foreach (old('grades', $grades->map(fn($g) => ['id' => $g->id, 'label' => $g->label, 'max_score' => number_format($g->max_score, 2, '.', '')])->all()) as $i => $g)
                                <div class="as-grade">
                                    <input type="hidden" name="grades[{{ $i }}][id]" value="{{ $g['id'] ?? '' }}">
                                    <div><label for="g-label-{{ $i }}">Nama grade</label><input type="text" id="g-label-{{ $i }}" name="grades[{{ $i }}][label]" value="{{ $g['label'] }}" maxlength="60" class="emp-input" required></div>
                                    <div><label for="g-max-{{ $i }}">Batas nilai (&le;)</label><input type="number" id="g-max-{{ $i }}" name="grades[{{ $i }}][max_score]" value="{{ $g['max_score'] }}" min="1" max="5" step="0.01" class="emp-input" required></div>
                                    <button type="button" class="pr-btn pr-btn-sm" data-remove-grade aria-label="Hapus grade {{ $g['label'] }}">Hapus</button>
                                </div>
                            @endforeach
                        </div>
                        <div class="as-actions">
                            <button type="button" class="pr-btn pr-btn-sm" id="add-grade"><i class="fas fa-plus" aria-hidden="true"></i> Tambah grade</button>
                            <button type="submit" class="pr-btn pr-btn-primary pr-btn-sm">Simpan grade</button>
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

            const rows = document.getElementById('grade-rows');
            if (!rows) return;
            let next = rows.children.length + 100;
            document.getElementById('add-grade').addEventListener('click', () => {
                const i = next++;
                const div = document.createElement('div');
                div.className = 'as-grade';
                div.innerHTML = `<input type="hidden" name="grades[${i}][id]" value="">
                    <div><label for="g-label-${i}">Nama grade</label><input type="text" id="g-label-${i}" name="grades[${i}][label]" maxlength="60" class="emp-input" required></div>
                    <div><label for="g-max-${i}">Batas nilai (&le;)</label><input type="number" id="g-max-${i}" name="grades[${i}][max_score]" min="1" max="5" step="0.01" class="emp-input" required></div>
                    <button type="button" class="pr-btn pr-btn-sm" data-remove-grade>Hapus</button>`;
                rows.appendChild(div);
                div.querySelector('input[type=text]').focus();
            });
            rows.addEventListener('click', e => {
                const btn = e.target.closest('[data-remove-grade]');
                if (btn && rows.children.length > 1) btn.closest('.as-grade').remove();
            });
        })();
    </script>
@endpush
