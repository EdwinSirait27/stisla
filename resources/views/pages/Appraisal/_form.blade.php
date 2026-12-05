{{--
    Form karyawan (create & revisi): identitas + Bagian IV. Nilai faktor, Bagian II, III dan V diisi penilai.
    Variabel: $appraisal (null saat create), $period, $me, $position, $manager, $mySignature, $returned (edit)
--}}
@php
    $req = '<span class="emp-req" aria-hidden="true">*</span>';
    $isEdit = (bool) $appraisal;
    $fmt = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('d F Y') : '-';
@endphp

@if ($errors->any())
    <div class="emp-errors" role="alert">
        <strong>Belum bisa diajukan.</strong>
        <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

@if ($isEdit && $returned)
    <p class="bl-notice is-warn" role="status">
        Dikembalikan oleh {{ $returned->employee?->employee_name ?? '-' }} ({{ $returned->stage_label }}): {{ $returned->note }}
    </p>
@endif

<form id="ap-form" action="{{ $isEdit ? route('appraisal.update', $appraisal->id) : route('appraisal.store') }}" method="POST" novalidate>
    @csrf
    @if ($isEdit) @method('PUT') @endif

    <div class="dt-layout">
        <div>
            <section class="pr-panel" aria-labelledby="h-id">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="h-id">Identitas</h2>
                        <span class="pr-panel-sub">Diambil dari data karyawan. Tanda {!! $req !!} wajib diisi.</span>
                    </div>
                </div>
                <div class="ap-sections">
                    <dl class="ba-facts">
                        <div><dt>Nama</dt><dd>{{ $me->employee_name }}</dd></div>
                        <div><dt>Nomor induk pegawai</dt><dd>{{ $me->employee_pengenal ?: '-' }}</dd></div>
                        <div><dt>Posisi</dt><dd>{{ $position ?: '-' }}</dd></div>
                        <div><dt>Tanggal bergabung</dt><dd>{{ $fmt($me->getRawOriginal('join_date')) }}</dd></div>
                        <div><dt>Periode</dt><dd>{{ $period?->name }} ({{ $fmt($period?->start_date) }} s/d {{ $fmt($period?->end_date) }})</dd></div>
                        @if ($isEdit)<div><dt>Nomor</dt><dd>{{ $appraisal->document_number }}, revisi {{ $appraisal->revision_label }}</dd></div>@endif
                    </dl>
                    <div class="emp-fields dt-fields-2" style="padding:0">
                        <div class="emp-field">
                            <label for="rated_position_name">Dinilai berdasarkan posisi</label>
                            <input type="text" id="rated_position_name" name="rated_position_name" maxlength="150" class="emp-input @error('rated_position_name') is-invalid @enderror"
                                value="{{ old('rated_position_name', $appraisal?->rated_position_name ?? $position) }}">
                        </div>
                        <div class="emp-field">
                            <label for="position_since">Tanggal dalam posisi</label>
                            <input type="date" id="position_since" name="position_since" max="{{ today()->toDateString() }}" class="emp-input @error('position_since') is-invalid @enderror"
                                value="{{ old('position_since', $appraisal?->position_since?->toDateString()) }}">
                            <span class="emp-help">Sejak kapan Anda di posisi ini. Kosongkan kalau tidak tahu.</span>
                        </div>
                    </div>
                </div>
            </section>

            <section class="pr-panel" aria-labelledby="h-iv">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="h-iv">Bagian IV: diskusi karyawan dan penilai</h2>
                        <span class="pr-panel-sub">Diisi oleh Anda. Nilai faktor dan Bagian II, III, V diisi penilai saat menyetujui.</span>
                    </div>
                </div>
                <div class="emp-fields">
                    <div class="emp-field">
                        <label for="career_target">Target/tujuan {!! $req !!}</label>
                        <textarea id="career_target" name="career_target" rows="4" maxlength="3000" class="ba-textarea ap-textarea @error('career_target') is-invalid @enderror"
                            placeholder="Apa yang ingin Anda capai dalam pekerjaan ke depan">{{ old('career_target', $appraisal?->career_target) }}</textarea>
                    </div>
                    <div class="emp-field">
                        <label for="career_goal">Karir {!! $req !!}</label>
                        <input type="text" id="career_goal" name="career_goal" maxlength="500" class="emp-input @error('career_goal') is-invalid @enderror" style="max-width:none"
                            value="{{ old('career_goal', $appraisal?->career_goal) }}" placeholder="Mis. Senior IT Full Stack Developer / Ast Manager">
                    </div>
                    <div class="emp-field">
                        <label for="employee_comment">Komentar karyawan</label>
                        <textarea id="employee_comment" name="employee_comment" rows="5" maxlength="5000" class="ba-textarea ap-textarea @error('employee_comment') is-invalid @enderror">{{ old('employee_comment', $appraisal?->employee_comment) }}</textarea>
                    </div>
                </div>
            </section>
        </div>

        <aside>
            <section class="pr-panel" aria-labelledby="h-flow">
                <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-flow">Alur persetujuan</h2></div></div>
                <ol class="ba-steps">
                    @php $flow = array_values(array_filter([$manager ? ['Atasan (penilai)', $manager->employee_name] : null, ['HR' . ($manager ? '' : ' (penilai)'), 'Siapa saja yang berwenang'], ['Direktur', 'Siapa saja yang berwenang']])); @endphp
                    @foreach ($flow as $i => [$stage, $who])
                        <li class="ba-step is-waiting">
                            <span class="ba-num">{{ $i + 1 }}</span>
                            <div><span class="ba-step-name">{{ $stage }}</span><span class="ba-step-sub">{{ $who }}</span></div>
                        </li>
                    @endforeach
                </ol>
                @unless ($manager)
                    <p class="emp-help" style="padding:0 var(--pr-space-lg) var(--pr-space-md)">Anda tidak punya atasan yang berwenang menilai, jadi appraisal langsung ke HR.</p>
                @endunless
            </section>

            <section class="pr-panel" aria-labelledby="h-sign">
                <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-sign">Tanda tangan</h2></div></div>
                <div class="emp-fields">
                    @include('pages.Appraisal._signature', ['padId' => 'ap-pad-form'])
                    <button type="submit" class="pr-btn pr-btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> {{ $isEdit ? 'Ajukan ulang' : 'Ajukan appraisal' }}</button>
                </div>
            </section>
        </aside>
    </div>
</form>

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        document.getElementById('ap-form').addEventListener('submit', function (e) {
            const pad = window.apPads && window.apPads['ap-pad-form'];
            if (pad && !pad.commit()) {
                e.preventDefault();
                Swal.fire({ icon: 'error', title: 'Gambar tanda tangan dulu', text: 'Tanda tangan dibutuhkan untuk mengajukan appraisal.' });
                return;
            }
            this.querySelector('button[type=submit]').disabled = true;
        });
    </script>
@endpush
