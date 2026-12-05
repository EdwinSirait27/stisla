@extends('layouts.app')
@section('title', 'Isi KPI')
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    @include('pages.Documenttype._styles')
    @include('pages.BeritaAcara._list_styles')
    @include('pages.Kpi._styles')
@endpush

@section('main')
    @php $fmtDate = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('d M Y') : '-'; @endphp
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>People</li><li><a href="{{ route('kpi.index') }}">KPI</a></li><li aria-current="page">{{ $kpi->status === 'revision' ? 'Revisi' : 'Isi' }}</li></ol>
                    <h1 class="pr-title">KPI {{ $kpi->period?->name }}</h1>
                    <p class="pr-lede">
                        <span class="ba-st is-{{ $kpi->status === 'draft' ? 'waiting' : 'revision' }}">{{ $kpi->status_label }}</span>
                        Nomor {{ $kpi->document_number }}{{ $kpi->revision_number ? ', revisi ' . $kpi->revision_label : '' }}. Position {{ $kpi->position_name ?: '-' }}.
                        Periode {{ $fmtDate($kpi->period?->start_date) }} s/d {{ $fmtDate($kpi->period?->end_date) }}{{ $kpi->status === 'draft' ? ', isi dan ajukan sampai ' . $fmtDate($kpi->period?->submit_until) : '' }}.
                    </p>
                </div>
                <div class="pr-actions">
                    <a href="{{ route('kpi.show', $kpi->id) }}" class="pr-btn">Lihat detail</a>
                    <form method="POST" action="{{ route('kpi.cancel', $kpi->id) }}" id="cancel-form">@csrf<button type="submit" class="pr-btn ba-danger">Batalkan</button></form>
                </div>
            </header>

            @if (session('success'))<p class="bl-notice is-ok" role="status">{{ session('success') }}</p>@endif
            @if ($returned)
                <p class="bl-notice is-warn" role="alert"><strong>Dikembalikan oleh {{ $returned->employee?->employee_name }} ({{ $returned->stage_label }}):</strong> {{ $returned->note }}</p>
            @endif
            @if ($errors->any())
                <div class="emp-errors" role="alert"><strong>Belum bisa disimpan.</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif

            <form method="POST" action="{{ route('kpi.update', $kpi->id) }}" id="kpi-form" novalidate>
                @csrf @method('PUT')
                <input type="hidden" name="action" value="save" id="kpi-action">

                <section class="pr-panel" aria-labelledby="h-items">
                    <div class="pr-panel-head">
                        <div>
                            <h2 class="pr-panel-title" id="h-items">Target dan realisasi</h2>
                            <span class="pr-panel-sub">Tulis angka saja, boleh dengan titik ribuan (1.500.000) atau koma desimal (95,5). Capaian dan skor dihitung otomatis. Bobot ditentukan HR.</span>
                        </div>
                    </div>
                    @include('pages.Kpi._items', ['editable' => true])
                </section>

                <section class="pr-panel" aria-labelledby="h-note">
                    <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-note">Catatan karyawan</h2><span class="pr-panel-sub">Opsional: konteks capaian, kendala, atau rencana perbaikan.</span></div></div>
                    <div class="emp-fields">
                        <label for="employee_note" class="sr-only">Catatan karyawan</label>
                        <textarea id="employee_note" name="employee_note" maxlength="3000" class="ba-textarea ap-textarea">{{ old('employee_note', $kpi->employee_note) }}</textarea>
                    </div>
                </section>

                <section class="pr-panel" aria-labelledby="h-submit">
                    <div class="pr-panel-head">
                        <div>
                            <h2 class="pr-panel-title" id="h-submit">Simpan atau ajukan</h2>
                            <span class="pr-panel-sub">
                                Diajukan ke {{ $manager ? 'atasan Anda (' . $manager->employee_name . '), lalu HR' : 'HR (Anda tidak punya atasan dengan hak menyetujui KPI)' }}.
                                Setelah diajukan, isian tidak bisa diubah kecuali dikembalikan.
                            </span>
                        </div>
                    </div>
                    <div class="ba-action" style="border-top:0">
                        @include('pages.Appraisal._signature', ['padId' => 'kp-pad'])
                        <div style="display:flex;flex-wrap:wrap;gap:var(--pr-space-xs)">
                            <button type="submit" class="pr-btn" data-action="save"><i class="fas fa-floppy-disk" aria-hidden="true"></i> Simpan draf</button>
                            <button type="submit" class="pr-btn pr-btn-primary" data-action="submit"><i class="fas fa-paper-plane" aria-hidden="true"></i> {{ $kpi->status === 'revision' ? 'Ajukan ulang' : 'Ajukan' }}</button>
                        </div>
                    </div>
                </section>
            </form>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        (function () {
            const form = document.getElementById('kpi-form');
            const action = document.getElementById('kpi-action');
            let chosen = 'save';
            form.querySelectorAll('button[data-action]').forEach(b => b.addEventListener('click', () => { chosen = b.dataset.action; }));
            form.addEventListener('submit', function (e) {
                action.value = chosen;
                if (chosen === 'save') return;
                e.preventDefault();
                const empty = [...form.querySelectorAll('[data-target],[data-actual]')].find(el => !el.value.trim());
                if (empty) { empty.focus(); return Swal.fire({ icon: 'error', title: 'Belum lengkap', text: 'Isi target dan realisasi semua indikator sebelum mengajukan.' }); }
                const pad = window.apPads && window.apPads['kp-pad'];
                if (pad && !pad.commit()) return Swal.fire({ icon: 'error', title: 'Gambar tanda tangan dulu', text: 'Tanda tangan dibutuhkan untuk mengajukan.' });
                Swal.fire({
                    icon: 'question', title: 'Ajukan KPI?', text: 'Nilai akhir: ' + document.getElementById('kp-total').textContent + '. Isian tidak bisa diubah lagi kecuali dikembalikan.',
                    showCancelButton: true, confirmButtonText: 'Ajukan', cancelButtonText: 'Periksa lagi', confirmButtonColor: '#4f46e5',
                }).then(r => { if (r.isConfirmed) { form.querySelectorAll('button[type=submit]').forEach(b => b.disabled = true); form.submit(); } });
            });

            const cancel = document.getElementById('cancel-form');
            cancel.addEventListener('submit', function (e) {
                e.preventDefault();
                Swal.fire({
                    icon: 'warning', title: 'Batalkan KPI?', text: 'KPI ini tidak bisa dilanjutkan. Anda bisa membuat KPI baru di periode yang sama selama masih dibuka.',
                    showCancelButton: true, confirmButtonText: 'Batalkan', cancelButtonText: 'Kembali', confirmButtonColor: '#b91c1c',
                }).then(r => { if (r.isConfirmed) cancel.submit(); });
            });
        })();
    </script>
@endpush
