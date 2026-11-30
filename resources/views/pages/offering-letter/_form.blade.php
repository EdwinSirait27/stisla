{{--
    Form offering letter untuk buat & ubah (Draft / dikembalikan).
    Variabel: $letter (null saat buat), $companies, $gradings, $positions, $departments, $stores, $people (calon approver)
--}}
@php
    $isEdit = (bool) $letter;
    $req = '<span class="emp-req" aria-hidden="true">*</span>';
    $v = fn($field, $default = null) => old($field, $isEdit ? $letter->{$field} : $default);
    $money = fn($field) => is_numeric($x = $v($field)) ? number_format((float) $x, 0, ',', '.') : '';
    $multi = fn($field) => collect(old($field, $isEdit ? ($letter->{$field} ?? []) : []))->all();
    // Draft: semua field bisa diubah. Dikembalikan (sudah pernah diajukan): perusahaan & jenis tetap.
    $lockHeader = $isEdit && $letter->status !== 'Draft';
    $type = old('letter_type', $isEdit ? $letter->letter_type : null);
    $approvers = array_values(array_filter((array) old('approvers', $isEdit ? ($letter->approver_ids ?? []) : []), 'is_string'));
    $saveText = $isEdit
        ? ['title' => 'Simpan perubahan?', 'confirm' => 'Ya, simpan', 'note' => $letter->status === 'Revision' ? 'Setelah disimpan, ajukan ulang dari halaman detail.' : 'Belum diajukan; ajukan dari halaman detail setelah diperiksa.']
        : ['title' => 'Simpan sebagai Draft?', 'confirm' => 'Ya, simpan draft', 'note' => 'Belum diajukan; ajukan dari halaman detail setelah diperiksa.'];
    $fixedType = $lockHeader ? $letter->letter_type : null;
    // Komponen upah tambahan; null = surat baru yang belum disentuh (diisi contoh OJT saat jenis dipilih)
    $wageComponents = old('wage_components', $isEdit ? ($letter->wage_components ?? []) : null);
    $wageConfig = [
        'units'    => \App\Models\OfferingLetter::WAGE_UNITS,
        'max'      => \App\Models\OfferingLetter::MAX_WAGE_COMPONENTS,
        'defaults' => \App\Models\OfferingLetter::DEFAULT_OJT_COMPONENTS,
        'quick'    => ['Tunjangan lembur', 'Tunjangan transportasi', 'Tunjangan komunikasi', 'Tunjangan makan', 'Tunjangan kehadiran', 'Insentif'],
    ];
@endphp

@if ($errors->any())
    <div class="emp-errors" role="alert">
        <strong>Belum bisa disimpan.</strong>
        <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif
@if ($isEdit && $letter->status === 'Revision')
    @php $returned = $letter->approvals->where('round', $letter->round)->firstWhere('status', 'returned'); @endphp
    @if ($returned)
        <p class="sk-notice is-warn" role="status"><strong>Dikembalikan oleh {{ $returned->employee?->employee_name }}:</strong> {{ $returned->note }}</p>
    @endif
@endif

<form id="ol-form" method="POST" action="{{ $isEdit ? route('offeringletter.update', $letter->id) : route('offeringletter.store') }}" novalidate>
    @csrf
    @if ($isEdit) @method('PUT') @endif

    {{-- 1. Kandidat --}}
    <section class="pr-panel" aria-labelledby="h-cand">
        <div class="pr-panel-head">
            <div>
                <h2 class="pr-panel-title" id="h-cand">Kandidat</h2>
                <span class="pr-panel-sub">Kandidat belum menjadi karyawan, jadi datanya diisi manual. Tanda {!! $req !!} wajib diisi.</span>
            </div>
        </div>
        <div class="emp-fields sk-fields-3">
            <div class="emp-field">
                <label for="candidate_name">Nama kandidat {!! $req !!}</label>
                <input type="text" id="candidate_name" name="candidate_name" class="emp-input" maxlength="150" required value="{{ $v('candidate_name') }}" autocomplete="off">
                <span class="emp-help">Dicetak di surat sebagai penerima penawaran.</span>
            </div>
            <div class="emp-field">
                <label for="candidate_email">Email {!! $req !!}</label>
                <input type="email" id="candidate_email" name="candidate_email" class="emp-input" maxlength="255" required value="{{ $v('candidate_email') }}" autocomplete="off">
                <span class="emp-help">PDF dikirim ke sini setelah terbit.</span>
            </div>
            <div class="emp-field">
                <label for="candidate_phone">Telepon</label>
                <input type="tel" id="candidate_phone" name="candidate_phone" class="emp-input" maxlength="30" value="{{ $v('candidate_phone') }}" autocomplete="off">
            </div>
            <div class="emp-field">
                <label for="candidate_date_of_birth">Tanggal lahir {!! $req !!}</label>
                <input type="date" id="candidate_date_of_birth" name="candidate_date_of_birth" class="emp-input" required min="1940-01-02" max="{{ now()->subDay()->format('Y-m-d') }}" value="{{ old('candidate_date_of_birth', $isEdit ? $letter->candidate_date_of_birth?->format('Y-m-d') : '') }}">
                <span class="emp-help">Password PDF setelah terbit (YYYYMMDD). Tidak dicetak di surat.</span>
            </div>
            <div class="emp-field ol-span-2">
                <label for="candidate_address">Alamat</label>
                <input type="text" id="candidate_address" name="candidate_address" class="emp-input" maxlength="255" value="{{ $v('candidate_address') }}">
            </div>
        </div>
    </section>

    {{-- 2. Penawaran --}}
    <section class="pr-panel" aria-labelledby="h-offer">
        <div class="pr-panel-head">
            <div>
                <h2 class="pr-panel-title" id="h-offer">Penawaran</h2>
                <span class="pr-panel-sub">{{ $lockHeader ? 'Nomor ' . $letter->letter_number . '; perusahaan dan jenis tetap karena sudah pernah diajukan.' : ($isEdit ? 'Nomor ' . $letter->letter_number . '. Kalau perusahaan atau jenis diubah, nomor surat dibuat ulang.' : 'Nomor surat dibuat otomatis dari perusahaan dan jenis saat disimpan.') }} Jabatan, departemen, dan lokasi kerja bisa lebih dari satu.</span>
            </div>
        </div>
        <div class="emp-fields sk-fields-3">
            @if ($lockHeader)
                <div class="emp-field">
                    <label>Perusahaan</label>
                    <p class="ol-pick"><strong>{{ $letter->company?->name }}</strong></p>
                </div>
                <div class="emp-field">
                    <label>Jenis</label>
                    <p class="ol-pick"><strong>{{ $letter->letter_type }}</strong></p>
                </div>
            @else
                <div class="emp-field">
                    <label for="company_id">Perusahaan penerbit {!! $req !!}</label>
                    <select id="company_id" name="company_id" class="emp-input" required>
                        <option value="">Pilih perusahaan</option>
                        @foreach ($companies as $id => $name)<option value="{{ $id }}" @selected(old('company_id', $isEdit ? $letter->company_id : null) === $id)>{{ $name }}</option>@endforeach
                    </select>
                </div>
                <div class="emp-field">
                    <span class="emp-label" id="l-type">Jenis {!! $req !!}</span>
                    <div class="ol-types" role="radiogroup" aria-labelledby="l-type">
                        @foreach (\App\Services\OfferingLetterService::TYPES as $t)
                            <label class="emp-check"><input type="radio" name="letter_type" value="{{ $t }}" @checked($type === $t) required> <span><strong>{{ $t }}</strong><small>{{ $t === 'DW' ? 'Dibayar per hari kerja' : 'Gaji pokok + tunjangan per bulan' }}</small></span></label>
                        @endforeach
                    </div>
                </div>
            @endif
            <div class="emp-field">
                <label for="grading_id">Grade jabatan</label>
                <select id="grading_id" name="grading_id" class="emp-input">
                    <option value="">Tidak dicantumkan</option>
                    @foreach ($gradings as $id => $name)<option value="{{ $id }}" @selected($v('grading_id') === $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="emp-field">
                <label for="join_date">Tanggal mulai kerja {!! $req !!}</label>
                <input type="date" id="join_date" name="join_date" class="emp-input" required value="{{ old('join_date', $isEdit ? $letter->join_date?->format('Y-m-d') : '') }}">
            </div>
            <div class="emp-field">
                <label for="point_of_hire">Point of hire {!! $req !!}</label>
                <input type="text" id="point_of_hire" name="point_of_hire" class="emp-input" maxlength="255" required value="{{ $v('point_of_hire') }}" placeholder="Mis. Denpasar">
            </div>
            <div class="emp-field sk-span-all">
                <label for="position_ids">Jabatan {!! $req !!}</label>
                <select id="position_ids" name="position_ids[]" class="ol-multi" multiple required data-placeholder="Pilih satu atau lebih jabatan">
                    @foreach ($positions as $id => $name)<option value="{{ $id }}" @selected(in_array($id, $multi('position_ids'), true))>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="emp-field sk-span-all">
                <label for="department_ids">Departemen</label>
                <select id="department_ids" name="department_ids[]" class="ol-multi" multiple data-placeholder="Pilih satu atau lebih departemen">
                    @foreach ($departments as $id => $name)<option value="{{ $id }}" @selected(in_array($id, $multi('department_ids'), true))>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="emp-field sk-span-all">
                <label for="store_ids">Lokasi kerja</label>
                <select id="store_ids" name="store_ids[]" class="ol-multi" multiple data-placeholder="Pilih satu atau lebih lokasi">
                    @foreach ($stores as $id => $name)<option value="{{ $id }}" @selected(in_array($id, $multi('store_ids'), true))>{{ $name }}</option>@endforeach
                </select>
            </div>
        </div>
    </section>

    {{-- 3. Gaji & komponen upah --}}
    <section class="pr-panel" aria-labelledby="h-pay">
        <div class="pr-panel-head">
            <div>
                <h2 class="pr-panel-title" id="h-pay">Komponen upah</h2>
                <span class="pr-panel-sub" id="pay-sub">{{ $type === 'DW' ? 'DW dibayar per hari kerja.' : ($type ? 'On Job Training: gaji pokok ditambah tunjangan per bulan.' : 'Pilih jenis dulu; isian menyesuaikan.') }} Semua nominal gross, sebelum potongan BPJS.</span>
            </div>
        </div>
        <p class="emp-help ol-pay-empty" data-for="" @if ($type) hidden @endif>Pilih jenis dulu. DW diisi upah harian; On Job Training diisi gaji pokok dan tunjangan jabatan.</p>
        <div class="ol-paygrid" data-when-type @if (!$type) hidden @endif>
            <div class="ol-payedit">
                <div class="emp-fields sk-fields-2">
                    <div class="emp-field" data-for="DW" @if ($type !== 'DW') hidden @endif>
                        <label for="daily_rate">Upah harian {!! $req !!}</label>
                        <div class="ol-money"><span aria-hidden="true">Rp</span><input type="text" inputmode="numeric" id="daily_rate" name="daily_rate" class="emp-input" value="{{ $money('daily_rate') }}" autocomplete="off"></div>
                        <span class="emp-help">Per hari kerja.</span>
                    </div>
                    <div class="emp-field" data-for="On Job Training" @if ($type !== 'On Job Training') hidden @endif>
                        <label for="basic_salary">Gaji pokok {!! $req !!}</label>
                        <div class="ol-money"><span aria-hidden="true">Rp</span><input type="text" inputmode="numeric" id="basic_salary" name="basic_salary" class="emp-input" value="{{ $money('basic_salary') }}" autocomplete="off"></div>
                        <span class="emp-help">Per bulan.</span>
                    </div>
                    <div class="emp-field" data-for="On Job Training" @if ($type !== 'On Job Training') hidden @endif>
                        <label for="position_allowance">Tunjangan jabatan</label>
                        <div class="ol-money"><span aria-hidden="true">Rp</span><input type="text" inputmode="numeric" id="position_allowance" name="position_allowance" class="emp-input" value="{{ $money('position_allowance') }}" autocomplete="off"></div>
                        <span class="emp-help">Per bulan. Kosong dicetak "-".</span>
                    </div>
                </div>

                <div class="ol-wage">
                    <div class="ol-wage-title">
                        <span class="emp-label" id="l-wage">Komponen tambahan</span>
                        <span class="emp-help">Mis. lembur, transportasi, makan. Nominal kosong dicetak "-". Urutan di sini sama dengan urutan di surat.</span>
                    </div>
                    <div class="ol-wage-head" aria-hidden="true"><span>No</span><span>Nama komponen</span><span>Nominal</span><span>Satuan</span><span></span></div>
                    <ol class="ol-wage-list" id="wage-list" aria-labelledby="l-wage"></ol>
                    <p class="emp-help ol-wage-none" id="wage-none">Belum ada komponen tambahan.</p>
                    <div class="ol-wage-add">
                        <button type="button" class="pr-btn pr-btn-sm" id="wage-add"><i class="fas fa-plus" aria-hidden="true"></i> Tambah komponen</button>
                        <span class="ol-wage-quick" id="wage-quick" aria-label="Tambah cepat"></span>
                    </div>
                    <div id="wage-hidden"></div>
                </div>
            </div>

            <aside class="ol-paypreview" aria-labelledby="h-preview">
                <h3 id="h-preview">Tercetak di surat</h3>
                <table class="ol-paytable">
                    <thead><tr><th scope="col">Komponen</th><th scope="col" class="is-num">Nominal</th><th scope="col">Satuan</th></tr></thead>
                    <tbody id="pay-preview"></tbody>
                    <tfoot><tr><th scope="row" id="pay-total-label">Total</th><td class="is-num" id="pay-total">Rp 0</td><td id="pay-total-unit"></td></tr></tfoot>
                </table>
                <p class="emp-help" id="pay-note"></p>
            </aside>
        </div>
    </section>

    {{-- 4. Approver berurutan (seperti berita acara) --}}
    <section class="pr-panel" aria-labelledby="h-approver">
        <div class="pr-panel-head">
            <div>
                <h2 class="pr-panel-title" id="h-approver">Approver berurutan {!! $req !!}</h2>
                <span class="pr-panel-sub">Disetujui sesuai urutan di bawah. Approver berikutnya baru mendapat giliran setelah yang sebelumnya menyetujui. Yang membuat dan mengajukan surat tidak ikut tanda tangan, dan tidak boleh menjadi approver.</span>
            </div>
        </div>
        <div class="emp-fields">
            <div class="emp-field">
                <label for="approver-select">Tambah approver</label>
                <select id="approver-select" class="ol-person" data-placeholder="Pilih karyawan sebagai approver berikutnya">
                    <option value=""></option>
                    @foreach ($people as $p)<option value="{{ $p['id'] }}">{{ $p['name'] }}{{ $p['sub'] ? ' (' . $p['sub'] . ')' : '' }}</option>@endforeach
                </select>
                <ol class="ba-order" id="approver-list" aria-label="Urutan approver"></ol>
                <span class="emp-help" id="approver-empty">Belum ada approver. Maksimal {{ \App\Services\OfferingLetterService::MAX_APPROVERS }}.</span>
                <div id="approver-hidden"></div>
            </div>
            <div class="emp-field">
                <label for="notes">Catatan internal</label>
                <textarea id="notes" name="notes" class="emp-input" rows="2" maxlength="2000" placeholder="Tidak dicetak di surat">{{ $v('notes') }}</textarea>
            </div>
        </div>
    </section>

    <datalist id="wage-names">@foreach ($wageConfig['quick'] as $n)<option value="{{ $n }}">@endforeach</datalist>

    <div class="sk-savebar">
        <span class="sk-savebar-note">{{ $isEdit && $letter->status === 'Revision' ? 'Setelah disimpan, ajukan ulang dari halaman detail; persetujuan dimulai lagi dari approver pertama.' : 'Disimpan sebagai Draft. Ajukan untuk persetujuan dari halaman detail.' }}</span>
        <div class="pr-actions">
            <a href="{{ $isEdit ? route('offeringletter.show', $letter->id) : route('offeringletter.index') }}" class="pr-btn">Batal</a>
            <button type="submit" class="pr-btn pr-btn-primary">{{ $isEdit ? 'Simpan perubahan' : 'Simpan draft' }}</button>
        </div>
    </div>
</form>

@include('pages.offering-letter._swal')

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        $(function() {
            const PEOPLE = @json($people->keyBy('id'));
            const MAX = {{ \App\Services\OfferingLetterService::MAX_APPROVERS }};
            let approvers = @json($approvers).filter(id => PEOPLE[id]);
            const SAVE_TEXT = @json($saveText);
            const FIXED_TYPE = @json($fixedType);
            const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            const digits = v => String(v || '').replace(/\D/g, '');
            const rp = n => 'Rp ' + Number(n || 0).toLocaleString('id-ID');

            $('.ol-multi').each(function() { $(this).select2({ width: '100%', placeholder: this.dataset.placeholder, closeOnSelect: false }); });

            // ── Jenis & komponen upah ──
            const WAGE = @json($wageConfig);
            let wages = @json($wageComponents);
            let wagesTouched = Array.isArray(wages);
            wages = (wages || []).map(c => ({ name: c.name || '', amount: digits(c.amount), unit: c.unit || 'bulan' }));
            const fmt = d => d ? Number(d).toLocaleString('id-ID') : '';
            const currentType = () => (document.querySelector('input[name=letter_type]:checked') || {}).value || FIXED_TYPE;
            const baseUnit = () => currentType() === 'DW' ? 'hari' : 'bulan';
            const unitOptions = sel => Object.entries(WAGE.units).map(([k, label]) => `<option value="${k}" ${k === sel ? 'selected' : ''}>${esc(label)}</option>`).join('');

            function renderWages(focus) {
                const list = document.getElementById('wage-list');
                list.innerHTML = wages.map((c, i) => `<li data-i="${i}">
                    <span class="ol-wage-no" aria-hidden="true">${i + 1}</span>
                    <input type="text" class="emp-input" data-k="name" value="${esc(c.name)}" maxlength="80" list="wage-names" placeholder="Nama komponen" aria-label="Nama komponen ${i + 1}">
                    <div class="ol-money"><span aria-hidden="true">Rp</span><input type="text" inputmode="numeric" class="emp-input" data-k="amount" value="${fmt(c.amount)}" placeholder="-" autocomplete="off" aria-label="Nominal ${esc(c.name || 'komponen ' + (i + 1))}"></div>
                    <select class="emp-input" data-k="unit" aria-label="Satuan ${esc(c.name || 'komponen ' + (i + 1))}">${unitOptions(c.unit)}</select>
                    <span class="ba-acts">
                        <button type="button" class="ba-icon" data-wmove="-1" ${i === 0 ? 'disabled' : ''} aria-label="Naikkan ${esc(c.name || 'komponen')}"><i class="fas fa-arrow-up" aria-hidden="true"></i></button>
                        <button type="button" class="ba-icon" data-wmove="1" ${i === wages.length - 1 ? 'disabled' : ''} aria-label="Turunkan ${esc(c.name || 'komponen')}"><i class="fas fa-arrow-down" aria-hidden="true"></i></button>
                        <button type="button" class="ba-icon" data-wremove aria-label="Hapus ${esc(c.name || 'komponen')}"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    </span></li>`).join('');
                document.getElementById('wage-none').hidden = wages.length > 0;
                document.querySelector('.ol-wage-head').hidden = wages.length === 0;
                document.getElementById('wage-add').disabled = wages.length >= WAGE.max;
                renderQuick();
                if (focus) list.querySelectorAll('li')[focus.i]?.querySelector(focus.sel)?.focus();
                preview();
            }

            /** Tombol tambah cepat untuk komponen umum yang belum ada di daftar. */
            function renderQuick() {
                const have = wages.map(c => c.name.trim().toLowerCase());
                document.getElementById('wage-quick').innerHTML = wages.length >= WAGE.max ? '' : WAGE.quick
                    .filter(n => !have.includes(n.toLowerCase()))
                    .map(n => `<button type="button" class="ol-chip" data-wquick="${esc(n)}"><i class="fas fa-plus" aria-hidden="true"></i> ${esc(n)}</button>`).join('');
            }

            function preview() {
                const type = currentType();
                if (!type) return;
                const base = baseUnit();
                const rows = type === 'DW'
                    ? [{ name: 'Upah harian', amount: digits($('#daily_rate').val()), unit: 'hari' }]
                    : [{ name: 'Gaji pokok', amount: digits($('#basic_salary').val()), unit: 'bulan' },
                       { name: 'Tunjangan jabatan', amount: digits($('#position_allowance').val()), unit: 'bulan' }];
                wages.forEach(c => { if (c.name.trim() || c.amount) rows.push(c); });
                let sum = 0, other = 0;
                document.getElementById('pay-preview').innerHTML = rows.map(r => {
                    const counted = r.unit === base && Number(r.amount) > 0;
                    if (counted) sum += Number(r.amount); else if (Number(r.amount) > 0) other++;
                    return `<tr class="${counted ? '' : 'is-aside'}"><th scope="row">${esc(r.name.trim() || 'Tanpa nama')}</th>
                        <td class="is-num">${Number(r.amount) > 0 ? rp(r.amount) : '-'}</td><td>${Number(r.amount) > 0 ? esc(WAGE.units[r.unit] || '') : ''}</td></tr>`;
                }).join('');
                document.getElementById('pay-total-label').textContent = type === 'DW' ? 'Total upah per hari' : 'Total gaji per bulan';
                document.getElementById('pay-total').textContent = rp(sum);
                document.getElementById('pay-total-unit').textContent = type === 'DW' ? 'x hari kerja' : 'per bulan';
                document.getElementById('pay-note').textContent = other
                    ? `Total hanya menjumlahkan komponen ${WAGE.units[base]}. ${other} komponen lain dibayar sesuai realisasi dan tidak masuk total.`
                    : `Total menjumlahkan semua komponen ${WAGE.units[base]} yang bernominal.`;
            }

            function addWage(name) {
                if (wages.length >= WAGE.max) return Swal.fire({ icon: 'info', title: `Maksimal ${WAGE.max} komponen` });
                const preset = WAGE.defaults.find(d => d.name.toLowerCase() === (name || '').toLowerCase());
                wages.push({ name: name || '', amount: preset ? digits(preset.amount) : '', unit: preset ? preset.unit : baseUnit() });
                wagesTouched = true;
                renderWages({ i: wages.length - 1, sel: name ? '[data-k=amount]' : '[data-k=name]' });
            }

            const wageList = document.getElementById('wage-list');
            wageList.addEventListener('input', e => {
                const li = e.target.closest('li'); if (!li) return;
                const c = wages[+li.dataset.i], k = e.target.dataset.k;
                if (k === 'amount') { c.amount = digits(e.target.value); e.target.value = fmt(c.amount); }
                else if (k === 'name') c.name = e.target.value;
                wagesTouched = true; preview();
            });
            wageList.addEventListener('change', e => {
                const li = e.target.closest('li');
                if (li && e.target.dataset.k === 'unit') { wages[+li.dataset.i].unit = e.target.value; preview(); }
                if (li && e.target.dataset.k === 'name') renderQuick();
            });
            wageList.addEventListener('click', e => {
                const li = e.target.closest('li'); if (!li) return;
                const i = +li.dataset.i;
                const mv = e.target.closest('[data-wmove]');
                if (mv) {
                    const j = i + +mv.dataset.wmove;
                    [wages[i], wages[j]] = [wages[j], wages[i]];
                    return renderWages({ i: j, sel: `[data-wmove="${mv.dataset.wmove}"]:not(:disabled)` });
                }
                if (e.target.closest('[data-wremove]')) {
                    wages.splice(i, 1); wagesTouched = true;
                    renderWages(wages.length ? { i: Math.min(i, wages.length - 1), sel: '[data-k=name]' } : null);
                    if (!wages.length) document.getElementById('wage-add').focus();
                }
            });
            document.getElementById('wage-add').addEventListener('click', () => addWage(''));
            document.getElementById('wage-quick').addEventListener('click', e => { const b = e.target.closest('[data-wquick]'); if (b) addWage(b.dataset.wquick); });

            function setType(type) {
                document.querySelectorAll('[data-for]').forEach(el => { el.hidden = el.dataset.for !== (type || ''); });
                document.querySelectorAll('[data-when-type]').forEach(el => { el.hidden = !type; });
                const sub = document.getElementById('pay-sub');
                if (sub) sub.textContent = (type === 'DW' ? 'DW dibayar per hari kerja.' : type ? 'On Job Training: gaji pokok ditambah tunjangan per bulan.' : 'Pilih jenis dulu; isian menyesuaikan.') + ' Semua nominal gross, sebelum potongan BPJS.';
                // Surat baru: isi contoh komponen On Job Training sekali, selama belum diubah
                if (type === 'On Job Training' && !wagesTouched && !wages.length) {
                    wages = WAGE.defaults.map(d => ({ name: d.name, amount: digits(d.amount), unit: d.unit }));
                }
                renderWages();
            }
            document.querySelectorAll('input[name=letter_type]').forEach(r => r.addEventListener('change', () => setType(r.value)));
            document.querySelectorAll('.ol-payedit > .emp-fields .ol-money input').forEach(el => el.addEventListener('input', () => {
                const d = digits(el.value); el.value = fmt(d); preview();
            }));
            setType(currentType());

            /** Komponen tambahan dikirim sebagai input tersembunyi berurutan (angka tanpa titik). */
            function wageInputs() {
                const box = document.getElementById('wage-hidden');
                box.innerHTML = '';
                wages.filter(c => c.name.trim() || c.amount).forEach((c, i) => ['name', 'amount', 'unit'].forEach(k => {
                    const h = document.createElement('input'); h.type = 'hidden'; h.name = `wage_components[${i}][${k}]`; h.value = c[k]; box.appendChild(h);
                }));
            }

            // ── Approver berurutan ──
            function render() {
                document.getElementById('approver-list').innerHTML = approvers.map((id, i) => {
                    const p = PEOPLE[id];
                    return `<li><span class="ba-num" aria-hidden="true">${i + 1}</span>
                        <span class="ba-who"><strong>${esc(p.name)}</strong><small>${esc(p.sub || '')}</small></span>
                        <span class="ba-acts">
                            <button type="button" class="ba-icon" data-move="-1" data-i="${i}" ${i === 0 ? 'disabled' : ''} aria-label="Naikkan ${esc(p.name)}"><i class="fas fa-arrow-up" aria-hidden="true"></i></button>
                            <button type="button" class="ba-icon" data-move="1" data-i="${i}" ${i === approvers.length - 1 ? 'disabled' : ''} aria-label="Turunkan ${esc(p.name)}"><i class="fas fa-arrow-down" aria-hidden="true"></i></button>
                            <button type="button" class="ba-icon" data-remove="${i}" aria-label="Hapus ${esc(p.name)} dari approver"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                        </span></li>`;
                }).join('');
                document.getElementById('approver-empty').textContent = approvers.length
                    ? `${approvers.length} approver. Urutan bisa diubah dengan tombol panah.`
                    : `Belum ada approver. Maksimal ${MAX}.`;
                const box = document.getElementById('approver-hidden');
                box.innerHTML = '';
                approvers.forEach(id => { const h = document.createElement('input'); h.type = 'hidden'; h.name = 'approvers[]'; h.value = id; box.appendChild(h); });
                $('#approver-select option').each(function() { this.disabled = !!this.value && approvers.includes(this.value); });
            }
            $('#approver-select').select2({ width: '100%', placeholder: 'Pilih karyawan sebagai approver berikutnya' }).on('select2:select', function(e) {
                const id = e.params.data.id;
                $(this).val('').trigger('change.select2');
                if (!id || approvers.includes(id)) return;
                if (approvers.length >= MAX) return Swal.fire({ icon: 'info', title: `Maksimal ${MAX} approver` });
                approvers.push(id); render();
            });
            document.getElementById('approver-list').addEventListener('click', e => {
                const mv = e.target.closest('[data-move]');
                if (mv) {
                    const i = +mv.dataset.i, j = i + +mv.dataset.move;
                    [approvers[i], approvers[j]] = [approvers[j], approvers[i]];
                    render();
                    document.querySelectorAll('#approver-list li')[j]?.querySelector(`[data-move="${mv.dataset.move}"]:not(:disabled)`)?.focus();
                    return;
                }
                const rm = e.target.closest('[data-remove]');
                if (rm) { approvers.splice(+rm.dataset.remove, 1); render(); }
            });
            render();

            // Simpan lewat konfirmasi SweetAlert, setelah isian utama dicek di browser
            const form = document.getElementById('ol-form');
            form.addEventListener('submit', function(e) {
                if (form.dataset.swalOk) return;
                e.preventDefault();
                const name = (form.elements['candidate_name']?.value || '').trim();
                const typeEl = form.querySelector('input[name=letter_type]:checked');
                const type = typeEl ? typeEl.value : FIXED_TYPE;
                const missing = [];
                if (!name) missing.push('nama kandidat');
                const mail = (form.elements['candidate_email']?.value || '').trim();
                if (!mail) missing.push('email kandidat');
                else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(mail)) missing.push('email kandidat yang valid');
                if (!form.elements['candidate_date_of_birth'].value) missing.push('tanggal lahir kandidat');
                if (form.elements['company_id'] && !form.elements['company_id'].value) missing.push('perusahaan penerbit');
                if (!type) missing.push('jenis (DW / On Job Training)');
                if (!form.elements['join_date'].value) missing.push('tanggal mulai kerja');
                if (!form.elements['point_of_hire'].value.trim()) missing.push('point of hire');
                if (!($('#position_ids').val() || []).length) missing.push('jabatan');
                if (type === 'DW' && !digits($('#daily_rate').val())) missing.push('daily rate');
                if (type === 'On Job Training' && !digits($('#basic_salary').val())) missing.push('gaji pokok');
                if (wages.some(c => c.amount && !c.name.trim())) missing.push('nama komponen upah tambahan yang bernominal');
                const names = wages.map(c => c.name.trim().toLowerCase()).filter(Boolean);
                if (new Set(names).size !== names.length) missing.push('nama komponen upah yang berbeda (ada yang sama)');
                if (!approvers.length) missing.push('approver');
                if (missing.length) {
                    return Swal.fire({ icon: 'error', title: 'Belum lengkap', text: 'Isi dulu: ' + missing.join(', ') + '.' });
                }
                const chain = approvers.map((id, i) => `${i + 1}. ${esc(PEOPLE[id].name)}`).join('<br>');
                olConfirm(form, {
                    title: SAVE_TEXT.title,
                    html: `<strong>${esc(name)}</strong>, ${esc(type)}.<br><br>Approver berurutan:<br>${chain}<br><br>${esc(SAVE_TEXT.note)}`,
                    confirm: SAVE_TEXT.confirm,
                    before: () => { form.querySelectorAll('.ol-payedit > .emp-fields .ol-money input').forEach(el => { el.value = digits(el.value); }); wageInputs(); },
                });
            });
        });
    </script>
@endpush
