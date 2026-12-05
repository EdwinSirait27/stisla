@extends('layouts.app')
@section('title', 'Rate Lembur')
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    @include('pages.Documenttype._styles')
    @include('pages.BeritaAcara._list_styles')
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
        .as-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 190px), 1fr)); gap: var(--pr-space-sm); }
        .as-grid[hidden] { display: none; }
        .as-form label { display: block; margin-bottom: 2px; font-size: var(--pr-text-xs); font-weight: 700; color: var(--pr-ink-2); }
        .as-form .emp-input { max-width: none; height: 36px; font-size: var(--pr-text-sm); }
        .as-actions { display: flex; flex-wrap: wrap; gap: var(--pr-space-xs); justify-content: space-between; align-items: center; }
        .otr-group { border-bottom: 1px solid var(--pr-rule); }
        .otr-group > header { display: flex; flex-wrap: wrap; gap: var(--pr-space-sm); justify-content: space-between; align-items: baseline; padding: var(--pr-space-md) var(--pr-space-lg) var(--pr-space-xs); }
        .otr-group h3 { margin: 0; font-size: var(--pr-text-md); font-weight: 800; }
        .otr-now { font-size: var(--pr-text-sm); color: var(--pr-ink-2); }
        .otr-now strong { color: var(--pr-ink); }
        .otr-rows { margin-left: var(--pr-space-lg); border-left: 2px solid var(--pr-rule); }
        .otr-add > summary { padding: var(--pr-space-xs) var(--pr-space-lg); cursor: pointer; font-size: var(--pr-text-sm); font-weight: 700; color: var(--pr-accent-strong); }
        .otr-preview { margin: 0; padding: var(--pr-space-xs) var(--pr-space-sm); border-radius: var(--pr-radius-sm); background: var(--pr-paper); font-size: var(--pr-text-xs); color: var(--pr-ink-2); }
        .otr-preview:empty { display: none; }
        .otr-person + .select2-container { display: block; width: 100% !important; }
        .otr-person + .select2-container .select2-selection--single { height: 36px; display: flex; align-items: center; border: 1px solid var(--pr-field-edge); border-radius: var(--pr-radius-sm); }
        .otr-person + .select2-container .select2-selection__arrow { height: 34px; }
        .otr-holiday { margin: 0; padding: var(--pr-space-sm); border: 1px solid var(--pr-rule); border-radius: var(--pr-radius-sm); display: grid; gap: var(--pr-space-sm); }
        .otr-holiday legend { padding: 0 4px; font-size: var(--pr-text-xs); font-weight: 800; color: var(--pr-ink); }
        .otr-holiday [hidden] { display: none !important; }
        .otr-label { display: block; margin-bottom: 2px; font-size: var(--pr-text-xs); font-weight: 700; color: var(--pr-ink-2); }
        .as-check { display: flex !important; gap: 6px; align-items: center; font-weight: 400 !important; color: var(--pr-ink) !important; font-size: var(--pr-text-sm) !important; margin: 0 !important; }
        .as-check input { accent-color: var(--pr-accent-strong); }
        .otr-hint { margin: 0; font-size: var(--pr-text-xs); color: var(--pr-ink-2); }
        .otr-diff { margin: 4px 0 0; padding: 0; list-style: none; font-size: var(--pr-text-xs); color: var(--pr-ink-2); }
        @media (max-width: 64rem) { .as-form .emp-input { font-size: 16px; } }
    </style>
@endpush

@section('main')
    @php
        $tab = in_array(request('tab'), ['companies', 'employees', 'history'], true) ? request('tab') : 'companies';
        $tabLabels = ['companies' => 'Rate per company', 'employees' => 'Pengecualian karyawan (' . $exceptions->count() . ')', 'history' => 'Riwayat perubahan'];
        $current = fn($rows) => $rows?->first(fn($r) => $r->effective_from->toDateString() <= $today);
        $dt = fn($d) => $d ? $d->copy()->timezone(config('app.timezone'))->locale('id')->translatedFormat('d M Y, H:i') : '-';
        $fieldLabels = ['berlaku_mulai' => 'Berlaku mulai', 'rate_per_jam' => 'Rate per jam', 'metode' => 'Metode', 'jam_pertama' => 'Jam pertama', 'pengali_awal' => 'Pengali jam pertama', 'pengali_lanjut' => 'Pengali berikutnya', 'hari_libur' => 'Hari libur', 'libur_tingkat' => 'Tingkat hari libur', 'catatan' => 'Catatan'];
    @endphp
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>TOIL</li>@can('ManageToilSetting')<li><a href="{{ route('toilsetting.index') }}">Pengaturan TOIL</a></li>@endcan<li aria-current="page">Rate lembur</li></ol>
                    <h1 class="pr-title">Rate lembur Cash</h1>
                    <p class="pr-lede">
                        Rate diset per company, dengan pengecualian untuk karyawan tertentu. Payroll memakai rate yang berlaku di <strong>tanggal lembur</strong>,
                        jadi rate baru tidak mengubah lembur sebelum tanggal berlakunya meskipun payroll lama di-generate ulang.
                        Metode bertingkat dihitung per lembur, mis. 3 jam = 1 jam &times; 1,5 + 2 jam &times; 2.
                        Lembur di hari libur (roster Off / Public Holiday) bisa memakai pengali sendiri.
                    </p>
                </div>
                @can('ManageToilSetting')
                    <div class="pr-actions"><a href="{{ route('toilsetting.index') }}" class="pr-btn"><i class="fas fa-sliders" aria-hidden="true"></i> Pengaturan TOIL lainnya</a></div>
                @endcan
            </header>

            @if (session('success'))<p class="bl-notice is-ok" role="status">{{ session('success') }}</p>@endif
            @if ($errors->any())
                <div class="emp-errors" role="alert"><strong>Belum bisa disimpan.</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            @if ($uncovered)
                <p class="bl-notice is-warn" role="alert">{{ $uncovered }} karyawan aktif belum punya rate yang berlaku hari ini (company-nya belum diberi rate dan tidak punya pengecualian). Lembur Cash mereka tidak akan terbayar sampai rate diisi.</p>
            @endif

            <section class="pr-panel">
                <nav class="ba-tabs" aria-label="Bagian rate lembur">
                    @foreach ($tabLabels as $t => $label)
                        <a href="{{ route('toilsetting.rates.index', ['tab' => $t]) }}" class="ba-tab" @if ($tab === $t) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>

                @if ($tab === 'companies')
                    @foreach ($companies as $c)
                        @php $rows = $companyRates[$c->id] ?? collect(); $now = $current($rows); @endphp
                        <section class="otr-group" aria-labelledby="c-{{ $c->id }}">
                            <header>
                                <h3 id="c-{{ $c->id }}">{{ $c->name }}</h3>
                                <span class="otr-now">
                                    @if ($now)Sekarang: <strong>{{ \App\Services\OvertimeRateService::describe($now) }}</strong>
                                    @else<span class="as-tag is-warn">Belum ada rate yang berlaku</span>@endif
                                </span>
                            </header>
                            @if ($rows->isNotEmpty())@include('pages.overtime-rate._history_rows', ['rows' => $rows])@endif
                            <details class="otr-add">
                                <summary>+ Tambah rate baru untuk {{ $c->name }}</summary>
                                @include('pages.overtime-rate._form', ['r' => null, 'target' => 'company', 'companyId' => $c->id])
                            </details>
                        </section>
                    @endforeach
                @endif

                @if ($tab === 'employees')
                    <div class="pr-panel-head"><div><h2 class="pr-panel-title">Pengecualian karyawan</h2><span class="pr-panel-sub">Karyawan di sini memakai rate sendiri, bukan rate company-nya, mulai tanggal berlaku. Sebelum tanggal itu tetap memakai rate company.</span></div></div>
                    @forelse ($exceptions as $employeeId => $rows)
                        @php $emp = $rows->first()->employee; $now = $current($rows); @endphp
                        <section class="otr-group">
                            <header>
                                <h3>{{ $emp?->employee_name ?? 'Karyawan terhapus' }} <small class="as-meta" style="display:inline">{{ $emp?->employee_pengenal }}{{ $emp?->company ? ', ' . $emp->company->name : '' }}{{ $emp && $emp->status !== 'Active' ? ', ' . $emp->status : '' }}</small></h3>
                                <span class="otr-now">@if ($now)Sekarang: <strong>{{ \App\Services\OvertimeRateService::describe($now) }}</strong>@else<span class="as-tag">Belum berlaku, masih rate company</span>@endif</span>
                            </header>
                            @include('pages.overtime-rate._history_rows', ['rows' => $rows])
                        </section>
                    @empty
                        <div class="bl-empty"><p>Belum ada pengecualian. Semua karyawan memakai rate company-nya.</p></div>
                    @endforelse
                    <div class="pr-panel-head" style="border-top:1px solid var(--pr-rule)"><div><h2 class="pr-panel-title">Tambah pengecualian</h2><span class="pr-panel-sub">Untuk karyawan yang sudah punya pengecualian, menambah di sini membuat rate baru dengan tanggal berlaku baru.</span></div></div>
                    @include('pages.overtime-rate._form', ['r' => null, 'target' => 'employee', 'companyId' => null])
                @endif

                @if ($tab === 'history')
                    <div class="pr-panel-head"><div><h2 class="pr-panel-title">Riwayat perubahan</h2><span class="pr-panel-sub">50 perubahan terakhir: siapa menambah, mengubah, atau menghapus rate, beserta nilai sebelum dan sesudahnya.</span></div></div>
                    @if ($history->isEmpty())
                        <div class="bl-empty"><p>Belum ada perubahan tercatat.</p></div>
                    @else
                        <ol class="ba-log">
                            @foreach ($history as $log)
                                @php
                                    $old = $log->properties['lama'] ?? []; $new = $log->properties['baru'] ?? [];
                                    $changed = $log->event === 'updated' ? collect($new)->filter(fn($v, $key) => ($old[$key] ?? null) != $v) : collect();
                                @endphp
                                <li class="is-{{ $log->event }}">
                                    <span class="ba-log-text">
                                        {{ $log->causer?->employee?->employee_name ?? $log->causer?->username ?? 'Sistem' }}: {{ $log->description }}
                                        @if ($changed->isNotEmpty())
                                            <ul class="otr-diff">
                                                @foreach ($changed as $key => $v)<li>{{ $fieldLabels[$key] ?? $key }}: {{ $old[$key] ?? '-' }} &rarr; {{ $v ?? '-' }}</li>@endforeach
                                            </ul>
                                        @endif
                                    </span>
                                    <time datetime="{{ $log->created_at?->toIso8601String() }}">{{ $dt($log->created_at) }}</time>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                @endif
            </section>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        (function () {
            if (window.jQuery && jQuery.fn.select2) jQuery('.otr-person').select2({ placeholder: 'Cari nama atau NIP', width: '100%' });

            document.querySelectorAll('form[data-confirm]').forEach(form => form.addEventListener('submit', function (e) {
                e.preventDefault();
                Swal.fire({ icon: 'warning', title: 'Hapus rate?', text: form.dataset.confirm, showCancelButton: true, confirmButtonText: 'Hapus', cancelButtonText: 'Batal', confirmButtonColor: '#b91c1c' })
                    .then(r => { if (r.isConfirmed) form.submit(); });
            }));

            // Metode bertingkat: tampilkan pengali & contoh perhitungan langsung
            const rp = n => 'Rp' + Math.round(n).toLocaleString('id-ID');
            const num = n => n.toLocaleString('id-ID', { maximumFractionDigits: 2 });
            document.querySelectorAll('[data-rate-form]').forEach(form => {
                const method = form.querySelector('[data-method]');
                const tiered = form.querySelector('[data-tiered]');
                const preview = form.querySelector('[data-preview]');
                const val = sel => parseFloat(form.querySelector(sel).value) || 0;
                const hMethod = form.querySelector('[data-holiday-method]');
                // Pecah jam ke tingkat [jam, pengali] (jam null = sisa), sama dengan OvertimeRateService::amount
                const split = (hours, tiers) => {
                    let left = hours; const parts = [];
                    for (const [size, mult] of tiers) {
                        const take = size === null ? left : Math.min(left, Math.max(size, 0));
                        if (take > 0) parts.push([take, mult]);
                        left -= take;
                        if (left <= 0) break;
                    }
                    return parts;
                };
                const explain = (label, hours, tiers, rate) => {
                    const parts = split(hours, tiers);
                    const total = parts.reduce((a, [h, m]) => a + h * m, 0) * rate;
                    return `${label} ${num(hours)} jam: ` + parts.map(([h, m]) => `${num(h)} jam x ${num(m)}`).join(' + ') + ` x ${rp(rate)} = ${rp(total)}`;
                };
                const update = () => {
                    const isTiered = method.value === 'tiered';
                    const isHoliday = hMethod.value === 'tiered';
                    tiered.hidden = !isTiered;
                    form.querySelectorAll('[data-holiday]').forEach(el => el.hidden = !isHoliday);
                    const rate = val('[data-rate]');
                    if (!rate) { preview.textContent = ''; return; }
                    const work = isTiered ? [[val('[data-first-hours]'), val('[data-first-mult]')], [null, val('[data-next-mult]')]] : [[null, 1]];
                    let text = explain('Contoh hari kerja', 3, work, rate);
                    const hol = isHoliday ? [[val('[data-h1]'), val('[data-hm1]')], [val('[data-h2]'), val('[data-hm2]')], [null, val('[data-hm3]')]] : work;
                    text += '. ' + explain('Hari libur', 10, hol, rate) + '.';
                    preview.textContent = text;
                };
                form.addEventListener('input', update);
                form.addEventListener('change', update);
                update();
            });
        })();
    </script>
@endpush
