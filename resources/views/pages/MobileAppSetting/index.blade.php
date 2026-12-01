@extends('layouts.app')
@section('title', 'Mobile App Setting')
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    @include('pages.SkLetters._styles')
    <style>
        /* Mobile App Setting: memakai token pr-* bersama (SkLetters._styles), sama dengan Attendance Mobile Setting */
        .ma-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr)); margin: 0; }
        .ma-stats > div { padding: var(--pr-space-md) var(--pr-space-lg); border-right: 1px solid var(--pr-rule); }
        .ma-stats > div:last-child { border-right: 0; }
        .ma-stats > div.is-warn { background: var(--pr-warn-soft); }
        .ma-stats dt { font-size: var(--pr-text-sm); font-weight: 600; color: var(--pr-ink-2); }
        .ma-stats dd { margin: 2px 0 0; font-size: var(--pr-text-xl); font-weight: 800; font-variant-numeric: tabular-nums; }
        .ma-stats span { display: block; font-size: var(--pr-text-xs); line-height: 1.45; color: var(--pr-ink-2); }

        .ma-choice { display: grid; gap: var(--pr-space-xs); margin: 0; padding: 0; border: 0; }
        .ma-choice legend { margin-bottom: var(--pr-space-2xs); font-size: var(--pr-text-sm); font-weight: 700; color: var(--pr-ink); }
        .ma-option { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--pr-space-xs); align-items: start; padding: var(--pr-space-sm) var(--pr-space-md); border: 1px solid var(--pr-rule); border-radius: var(--pr-radius-sm); cursor: pointer; }
        .ma-option:has(input:checked) { border-color: var(--pr-accent-strong); background: var(--pr-accent-soft); }
        .ma-option input { width: 18px; height: 18px; margin-top: 2px; accent-color: var(--pr-accent-strong); }
        .ma-option input:focus-visible { outline: 2px solid var(--pr-focus); outline-offset: 2px; }
        .ma-option strong { display: block; font-size: var(--pr-text-md); color: var(--pr-ink); }
        .ma-option span { display: block; font-size: var(--pr-text-sm); line-height: 1.5; color: var(--pr-ink-2); }

        .ma-add { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) auto; gap: var(--pr-space-md); align-items: end; padding: 0 var(--pr-space-lg) var(--pr-space-lg); }
        .ma-add .emp-field { margin: 0; }
        .ma-table { width: 100%; border-collapse: collapse; font-size: var(--pr-text-sm); }
        .ma-table th { padding: var(--pr-space-xs) var(--pr-space-lg); border-bottom: 1px solid var(--pr-rule); font-weight: 600; text-align: left; color: var(--pr-ink-2); }
        .ma-table td { padding: var(--pr-space-sm) var(--pr-space-lg); border-bottom: 1px solid var(--pr-rule); vertical-align: top; color: var(--pr-ink); }
        .ma-table tr:last-child td { border-bottom: 0; }
        .ma-name { font-weight: 700; overflow-wrap: anywhere; }
        .ma-meta { display: block; font-size: var(--pr-text-xs); color: var(--pr-ink-2); }
        .ma-table form { margin: 0; }
        .ma-empty { margin: 0; padding: var(--pr-space-md) var(--pr-space-lg) var(--pr-space-lg); font-size: var(--pr-text-sm); line-height: 1.6; color: var(--pr-ink-2); }
        .ma-off { margin: 0 var(--pr-space-lg) var(--pr-space-md); }
        .ma-error { display: block; margin-top: var(--pr-space-2xs); font-size: var(--pr-text-xs); color: var(--pr-error); }

        @media (max-width: 64rem) {
            .ma-stats > div { border-right: 0; border-bottom: 1px solid var(--pr-rule); }
            .ma-add { grid-template-columns: minmax(0, 1fr); }
            .ma-table thead { display: none; }
            .ma-table tr { display: grid; gap: var(--pr-space-2xs); padding: var(--pr-space-sm) 0; border-bottom: 1px solid var(--pr-rule); }
            .ma-table td { padding: 0 var(--pr-space-lg); border: 0; }
        }
    </style>
@endpush

@section('main')
    @php
        $enabled = (bool) old('app_lock_enabled', $setting->app_lock_enabled ? '1' : '0');
        $grace = (int) old('app_lock_grace_seconds', $setting->app_lock_grace_seconds);
        // users tidak punya kolom nama: pakai nama karyawan, atau username
        $who = fn($u) => $u?->employee?->employee_name ?? $u?->username;
        $when = fn($d) => $d?->timezone(config('app.timezone'))->locale('id')->translatedFormat('j M Y, H:i');
    @endphp
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>Attendance Mobile</li><li aria-current="page">App Setting</li></ol>
                    <h1 class="pr-title">Kunci aplikasi mobile</h1>
                    <p class="pr-lede">
                        Karyawan tetap masuk di aplikasi supaya notifikasi absen dan lembur tidak terlewat, jadi aplikasi dikunci dengan sidik jari, wajah, atau PIN HP setiap kali dibuka.
                        Perubahan berlaku saat aplikasi karyawan dibuka berikutnya.
                        @if ($saved && $setting->updated_at)
                            Terakhir diubah {{ $when($setting->updated_at) }}@if ($who($setting->updatedBy)) oleh {{ $who($setting->updatedBy) }}@endif.
                        @endif
                    </p>
                </div>
            </header>

            @if (session('success'))<p class="sk-notice is-ok" role="status">{{ session('success') }}</p>@endif

            <section class="pr-panel" aria-label="Ringkasan">
                <dl class="ma-stats">
                    <div><dt>Pengguna aplikasi</dt><dd>{{ $stats['app_users'] }}</dd><span>karyawan aktif dengan akses aplikasi mobile</span></div>
                    <div class="{{ $setting->app_lock_enabled ? '' : 'is-warn' }}"><dt>Wajib membuka dengan kunci</dt><dd>{{ $stats['locked'] }}</dd><span>{{ $setting->app_lock_enabled ? 'semua pengguna kecuali yang dikecualikan' : 'kunci sedang tidak diwajibkan' }}</span></div>
                    <div><dt>Dikecualikan</dt><dd>{{ $stats['exempt'] }}</dd><span>bisa membuka aplikasi tanpa kunci</span></div>
                </dl>
            </section>

            <form action="{{ route('mobileappsetting.update') }}" method="POST" novalidate>
                @csrf
                @method('PUT')
                @if ($errors->hasAny(['app_lock_enabled', 'app_lock_grace_seconds']))
                    <div class="emp-errors" role="alert">
                        <strong>Pengaturan belum tersimpan.</strong>
                        <ul>@foreach (['app_lock_enabled', 'app_lock_grace_seconds'] as $key)@error($key)<li>{{ $message }}</li>@enderror @endforeach</ul>
                    </div>
                @endif

                <section class="pr-panel" aria-labelledby="h-rule">
                    <div class="pr-panel-head"><div>
                        <h2 class="pr-panel-title" id="h-rule">Aturan untuk semua karyawan</h2>
                        <span class="pr-panel-sub">Kunci hanya menutup tampilan aplikasi. Notifikasi dan pelacakan lokasi jam kerja tetap berjalan saat aplikasi terkunci.</span>
                    </div></div>
                    <div class="emp-fields">
                        <fieldset class="ma-choice">
                            <legend>Kunci aplikasi</legend>
                            <label class="ma-option">
                                <input type="radio" name="app_lock_enabled" value="1" @checked($enabled)>
                                <span><strong>Wajib</strong><span>Aplikasi dibuka dengan sidik jari, wajah, atau PIN / pola HP. HP tanpa kunci layar harus mengaktifkannya dulu.</span></span>
                            </label>
                            <label class="ma-option">
                                <input type="radio" name="app_lock_enabled" value="0" @checked(!$enabled)>
                                <span><strong>Tidak wajib</strong><span>Aplikasi langsung terbuka tanpa kunci. Siapa pun yang memegang HP karyawan bisa membuka akunnya.</span></span>
                            </label>
                        </fieldset>
                        <div class="emp-field">
                            <label for="app_lock_grace_seconds">Jeda sebelum terkunci lagi</label>
                            <select id="app_lock_grace_seconds" name="app_lock_grace_seconds" class="emp-input @error('app_lock_grace_seconds') is-invalid @enderror" aria-describedby="grace-help">
                                @foreach (\App\Models\MobileAppSetting::GRACE_OPTIONS as $sec => $label)
                                    <option value="{{ $sec }}" @selected($grace === $sec)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <span class="emp-help" id="grace-help">Aplikasi yang ditinggal ke latar belakang lebih lama dari ini terkunci lagi saat dibuka. Membuka aplikasi dari awal selalu terkunci. Bawaan: 30 detik.</span>
                        </div>
                    </div>
                </section>

                <div class="sk-savebar">
                    <span class="sk-savebar-note">Berlaku saat aplikasi karyawan dibuka berikutnya.</span>
                    <div class="pr-actions">
                        <a href="{{ route('mobileappsetting.index') }}" class="pr-btn">Batalkan perubahan</a>
                        <button type="submit" class="pr-btn pr-btn-primary">Simpan pengaturan</button>
                    </div>
                </div>
            </form>

            <section class="pr-panel" aria-labelledby="h-exempt" style="margin-top:var(--pr-space-lg)">
                <div class="pr-panel-head"><div>
                    <h2 class="pr-panel-title" id="h-exempt">Karyawan yang dikecualikan ({{ $exemptions->count() }})</h2>
                    <span class="pr-panel-sub">Karyawan ini bisa membuka aplikasi tanpa sidik jari / PIN walau kunci diwajibkan. Pakai seperlunya, misalnya HP yang sensor dan kunci layarnya bermasalah.</span>
                </div></div>

                @if (!$setting->app_lock_enabled)
                    <p class="sk-notice is-warn ma-off">Kunci sedang tidak diwajibkan untuk siapa pun. Daftar ini baru berpengaruh kalau kunci diwajibkan lagi.</p>
                @endif

                <form action="{{ route('mobileappsetting.exemptions.store') }}" method="POST" class="ma-add" novalidate>
                    @csrf
                    <div class="emp-field">
                        <label for="employee_ids">Tambah karyawan</label>
                        <select id="employee_ids" name="employee_ids[]" multiple data-placeholder="Cari nama atau NIP">
                            @foreach ($candidates as $e)
                                <option value="{{ $e->id }}" @selected(in_array($e->id, old('employee_ids', []), true))>{{ $e->employee_name }}{{ $e->employee_pengenal ? ' (' . $e->employee_pengenal . ')' : '' }}{{ $e->company ? ', ' . $e->company->name : '' }}</option>
                            @endforeach
                        </select>
                        @error('employee_ids')<span class="ma-error">{{ $message }}</span>@enderror
                        @error('employee_ids.*')<span class="ma-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="emp-field">
                        <label for="reason">Alasan</label>
                        <input type="text" id="reason" name="reason" class="emp-input @error('reason') is-invalid @enderror" maxlength="255" value="{{ old('reason') }}" placeholder="Opsional">
                        @error('reason')<span class="ma-error">{{ $message }}</span>@enderror
                    </div>
                    <button type="submit" class="pr-btn pr-btn-primary" @disabled($candidates->isEmpty())><i class="fas fa-plus" aria-hidden="true"></i> Kecualikan</button>
                </form>

                @if ($exemptions->isEmpty())
                    <p class="ma-empty">Belum ada karyawan yang dikecualikan. Semua pengguna aplikasi mengikuti aturan di atas.</p>
                @else
                    <div style="overflow-x:auto">
                        <table class="ma-table">
                            <thead><tr><th scope="col">Karyawan</th><th scope="col">Alasan</th><th scope="col">Ditambahkan</th><th scope="col"><span class="sr-only">Aksi</span></th></tr></thead>
                            <tbody>
                                @foreach ($exemptions as $x)
                                    <tr>
                                        <td>
                                            <span class="ma-name">{{ $x->employee?->employee_name ?? 'Karyawan dihapus' }}</span>
                                            <span class="ma-meta">{{ collect([$x->employee?->employee_pengenal, $x->employee?->company?->name])->filter()->implode(', ') }}{{ $x->employee && $x->employee->status !== 'Active' ? ' (status ' . $x->employee->status . ')' : '' }}</span>
                                        </td>
                                        <td>{{ $x->reason ?: '-' }}</td>
                                        <td>{{ $when($x->created_at) }}<span class="ma-meta">{{ $who($x->createdBy) }}</span></td>
                                        <td style="text-align:right">
                                            <form method="POST" action="{{ route('mobileappsetting.exemptions.destroy', $x->id) }}" onsubmit="return confirm('Cabut pengecualian {{ addslashes($x->employee?->employee_name ?? 'karyawan ini') }}? Karyawan ini kembali wajib membuka aplikasi dengan sidik jari / PIN.')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="pr-btn pr-btn-danger">Cabut</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="pr-panel" aria-labelledby="h-history" style="margin-top:var(--pr-space-lg)">
                <div class="pr-panel-head"><div>
                    <h2 class="pr-panel-title" id="h-history">Riwayat perubahan</h2>
                    <span class="pr-panel-sub">10 perubahan terakhir, juga tercatat di Activity Logs.</span>
                </div></div>
                @if ($history->isEmpty())
                    <p class="ma-empty">Belum ada perubahan.</p>
                @else
                    <ol class="sk-log">
                        @foreach ($history as $log)<li>{{ $log->description }}, oleh {{ $who($log->causer) ?? 'Sistem' }}<time datetime="{{ $log->created_at?->toIso8601String() }}">{{ $when($log->created_at) }}</time></li>@endforeach
                    </ol>
                @endif
            </section>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        $(function() {
            $('#employee_ids').select2({ width: '100%', placeholder: 'Cari nama atau NIP', closeOnSelect: false });
        });
    </script>
@endpush
