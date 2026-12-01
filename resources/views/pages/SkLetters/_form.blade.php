{{--
    Form SK bersama untuk buat & edit (Draft).
    Variabel: $skLetter (null saat buat), $sktypes, $companies, $employees, $approvers, $positions, $departments,
              $stores, $gradings, $groups, $empTypes
--}}
@php
    $isEdit = (bool) $skLetter;
    // Dikembalikan (sudah pernah diajukan): jenis, perusahaan, dan nomor tetap
    $locked = $isEdit && $skLetter->status === 'Revision';
    $approverIds = array_values(array_filter((array) old('approvers', $isEdit ? ($skLetter->approver_ids ?? []) : []), 'is_string'));
    $people = $approvers->mapWithKeys(fn($p) => [$p->id => ['name' => $p->employee_name, 'sub' => trim(($p->position ?? '') . ($p->employee_pengenal ? ', NIP ' . $p->employee_pengenal : ''), ', ')]]);
    $req = '<span class="emp-req" aria-hidden="true">*</span>';
    $v = fn($field, $default = null) => old($field, $isEdit ? $skLetter->{$field} : $default);
    $dateVal = fn($field) => old($field, $isEdit && $skLetter->{$field} ? $skLetter->{$field}->format('Y-m-d') : null);

    // Karyawan di SK: dari old() setelah validasi gagal, atau dari SK yang diedit
    $initialRows = old('employees') ?? ($isEdit ? $skLetter->employees->map(fn($e) => [
        'employee_id'          => $e->id,
        'new_position_id'      => $e->pivot->new_position_id,
        'new_department_id'    => $e->pivot->new_department_id,
        'new_store_id'         => $e->pivot->new_store_id,
        'new_grading_id'       => $e->pivot->new_grading_id,
        'new_group_id'         => $e->pivot->new_group_id,
        'new_status_employee'  => $e->pivot->new_status_employee,
        'basic_salary'         => $e->pivot->basic_salary !== null ? (int) $e->pivot->basic_salary : null,
        'positional_allowance' => $e->pivot->positional_allowance !== null ? (int) $e->pivot->positional_allowance : null,
        'daily_rate'           => $e->pivot->daily_rate !== null ? (int) $e->pivot->daily_rate : null,
        'notes'                => $e->pivot->notes,
    ])->values()->all() : []);

    // Isi SK diedit dengan TinyMCE: isi lama berupa teks biasa diubah jadi paragraf, HTML dibersihkan (App\Support\RichText)
    $rich = fn($value) => \App\Support\RichText::toHtml(is_string($value) ? $value : null);
    $clauses = fn($key, $col) => array_map($rich, (array) (old($key) ?? ($isEdit ? $skLetter->{$key}->pluck($col)->all() : [])));
    $menetapkan = $rich(old('menetapkan_text', $isEdit ? $skLetter->menetapkan_text : ''));

    $typeData = $sktypes->mapWithKeys(fn($t) => [$t->id => [
        'salary' => (bool) $t->affects_salary, 'position' => (bool) $t->affects_position,
        'status' => (bool) $t->affects_status, 'termination' => $t->categories === 'Termination',
    ]]);
    $empData = $employees->mapWithKeys(fn($e) => [$e->id => [
        'name' => $e->employee_name, 'nip' => $e->employee_pengenal, 'type' => $e->status_employee,
        'position' => $e->position_id, 'department' => $e->department_id, 'store' => $e->store_id,
        'grading' => $e->grading?->grading_name, 'group' => $e->group?->group_name,
    ]]);
@endphp

@if ($errors->any())
    <div class="emp-errors" role="alert">
        <strong>Belum bisa disimpan.</strong>
        <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif
@if (session('error'))<p class="sk-notice is-warn" role="alert">{{ session('error') }}</p>@endif
@if ($locked)
    <p class="sk-notice is-warn" role="status"><strong>Dikembalikan untuk diperbaiki:</strong> {{ $skLetter->returned_note }}</p>
@endif

<form id="sk-form" method="POST" action="{{ $isEdit ? route('SkLetters.update', $skLetter->id) : route('SkLetters.store') }}" novalidate>
    @csrf
    @if ($isEdit) @method('PUT') @endif

    {{-- 1. Data SK --}}
    <section class="pr-panel" aria-labelledby="h-data">
        <div class="pr-panel-head">
            <div>
                <h2 class="pr-panel-title" id="h-data">Data SK</h2>
                <span class="pr-panel-sub">{{ !$isEdit ? 'Nomor SK dibuat otomatis saat disimpan.' : ($locked ? 'Nomor ' . $skLetter->sk_number . ', jenis, dan perusahaan tetap karena SK sudah pernah diajukan.' : 'Nomor ' . $skLetter->sk_number . '; berubah kalau jenis atau perusahaan diganti.') }} Tanda {!! $req !!} wajib diisi.</span>
            </div>
        </div>
        <div class="emp-fields sk-fields-3">
            <div class="emp-field">
                <label for="sk_type_id">Jenis SK {!! $req !!}</label>
                @if ($locked)<input type="hidden" name="sk_type_id" value="{{ $skLetter->sk_type_id }}">@endif
                <select id="sk_type_id" @unless ($locked) name="sk_type_id" @endunless class="emp-input sk-select2" data-placeholder="Pilih jenis SK" required @disabled($locked)>
                    <option value=""></option>
                    @foreach ($sktypes as $t)
                        <option value="{{ $t->id }}" @selected($v('sk_type_id') == $t->id)>{{ $t->sk_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="emp-field">
                <label for="company_id">Perusahaan penerbit {!! $req !!}</label>
                @if ($locked)<input type="hidden" name="company_id" value="{{ $skLetter->company_id }}">@endif
                <select id="company_id" @unless ($locked) name="company_id" @endunless class="emp-input sk-select2" data-placeholder="Pilih perusahaan" required @disabled($locked)>
                    <option value=""></option>
                    @foreach ($companies as $id => $name)
                        <option value="{{ $id }}" @selected($v('company_id') == $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="emp-field">
                <label for="location">Ditetapkan di</label>
                <input type="text" id="location" name="location" class="emp-input" maxlength="255" value="{{ $v('location', 'Denpasar') }}">
            </div>
            <div class="emp-field sk-span-all">
                <label for="title">Judul SK {!! $req !!}</label>
                <input type="text" id="title" name="title" class="emp-input" maxlength="255" required value="{{ $v('title') }}" placeholder="Mis. Promosi jabatan Supervisor Store">
                <span class="emp-help">Dicetak di PDF dengan huruf kapital.</span>
            </div>
            <div class="emp-field">
                <label for="effective_date">Berlaku mulai {!! $req !!}</label>
                <input type="date" id="effective_date" name="effective_date" class="emp-input" required value="{{ $dateVal('effective_date') }}">
                <span class="emp-help">Jabatan dan penempatan berubah pada tanggal ini; gaji baru berlaku mulai tanggal ini.</span>
            </div>
            <div class="emp-field">
                <label for="inactive_date">Berlaku sampai</label>
                <input type="date" id="inactive_date" name="inactive_date" class="emp-input" value="{{ $dateVal('inactive_date') }}">
                <span class="emp-help">Kosongkan kalau tanpa batas waktu.</span>
            </div>
            <div class="emp-field">
                <label>Yang diubah jenis ini</label>
                <p class="sk-effects" id="sk-effects">Pilih jenis SK dulu.</p>
            </div>
        </div>
    </section>

    {{-- 2. Karyawan --}}
    <section class="pr-panel" aria-labelledby="h-people">
        <div class="pr-panel-head">
            <div>
                <h2 class="pr-panel-title" id="h-people">Karyawan {!! $req !!}</h2>
                <span class="pr-panel-sub" id="people-sub">Isi hanya yang berubah; kolom kosong berarti tetap.</span>
            </div>
        </div>
        <div class="sk-add">
            <div class="emp-field">
                <label for="add-employee">Tambah karyawan</label>
                <select id="add-employee" data-placeholder="Cari nama atau NIP">
                    <option value=""></option>
                    @foreach ($employees as $e)
                        <option value="{{ $e->id }}">{{ $e->employee_name }}{{ $e->employee_pengenal ? ' (' . $e->employee_pengenal . ')' : '' }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <ul class="sk-people" id="people" aria-live="polite"></ul>
        <p class="sk-empty" id="people-empty">Belum ada karyawan. Pilih dari daftar di atas.</p>
    </section>

    {{-- 3. Isi SK --}}
    <section class="pr-panel" aria-labelledby="h-content">
        <div class="pr-panel-head">
            <div>
                <h2 class="pr-panel-title" id="h-content">Isi SK</h2>
                <span class="pr-panel-sub">Urutan di sini sama dengan urutan di PDF. Baris kosong diabaikan. Format (tebal, miring, garis bawah, daftar, rata teks) ikut tampil di PDF.</span>
            </div>
        </div>
        <div class="emp-fields">
            @foreach ([['menimbang', 'Menimbang', 'content_menimbang', 'Mis. bahwa karyawan menunjukkan kinerja baik selama masa percobaan'],
                       ['mengingat', 'Mengingat', 'content_mengingat', 'Mis. Peraturan Perusahaan pasal 12']] as [$key, $label, $col, $ph])
                <div class="emp-field">
                    <label>{{ $label }}</label>
                    <ol class="sk-clauses" data-clauses="{{ $key }}" data-label="{{ $label }}" data-placeholder="{{ $ph }}">
                        @foreach ($clauses($key, $col) as $text)
                            <li class="sk-clause"><span class="sk-clause-num"></span><textarea class="emp-input sk-rich" name="{{ $key }}[]" rows="2" aria-label="{{ $label }}" placeholder="{{ $ph }}">{{ $text }}</textarea><button type="button" class="sk-icon" data-remove-clause aria-label="Hapus baris"><i class="fas fa-xmark" aria-hidden="true"></i></button></li>
                        @endforeach
                    </ol>
                    <button type="button" class="pr-btn pr-btn-sm" data-add-clause="{{ $key }}" style="margin-top:8px"><i class="fas fa-plus" aria-hidden="true"></i> Tambah {{ strtolower($label) }}</button>
                </div>
            @endforeach
            <div class="emp-field">
                <label for="menetapkan_text">Menetapkan</label>
                <textarea id="menetapkan_text" name="menetapkan_text" class="emp-input sk-rich" rows="3" aria-label="Menetapkan" placeholder="Mis. Keputusan Direksi tentang pengangkatan karyawan tetap">{{ $menetapkan }}</textarea>
                <span class="emp-help">Kosongkan untuk memakai judul SK.</span>
            </div>
            <div class="emp-field">
                <label>Memutuskan</label>
                <ol class="sk-clauses" data-clauses="keputusan" data-label="Keputusan" data-placeholder="Mis. Terhitung mulai tanggal berlaku, karyawan tersebut menjabat sebagai ...">
                    @foreach ($clauses('keputusan', 'content_keputusan') as $text)
                        <li class="sk-clause"><span class="sk-clause-num"></span><textarea class="emp-input sk-rich" name="keputusan[]" rows="2" aria-label="Keputusan" placeholder="Mis. Terhitung mulai tanggal berlaku, karyawan tersebut menjabat sebagai ...">{{ $text }}</textarea><button type="button" class="sk-icon" data-remove-clause aria-label="Hapus baris"><i class="fas fa-xmark" aria-hidden="true"></i></button></li>
                    @endforeach
                </ol>
                <button type="button" class="pr-btn pr-btn-sm" data-add-clause="keputusan" style="margin-top:8px"><i class="fas fa-plus" aria-hidden="true"></i> Tambah keputusan</button>
            </div>
        </div>
    </section>

    {{-- 4. Persetujuan berurutan (seperti berita acara) --}}
    <section class="pr-panel" aria-labelledby="h-approval">
        <div class="pr-panel-head">
            <div>
                <h2 class="pr-panel-title" id="h-approval">Approver berurutan {!! $req !!}</h2>
                <span class="pr-panel-sub">Yang mengajukan tercatat sebagai penanda tangan pertama. Approver di bawah menyetujui sesuai urutan; yang berikutnya baru mendapat giliran setelah yang sebelumnya menyetujui.</span>
            </div>
        </div>
        <div class="emp-fields sk-fields-2">
            <div class="emp-field">
                <label for="approver-select">Tambah approver</label>
                <select id="approver-select" data-placeholder="Pilih karyawan sebagai approver berikutnya">
                    <option value=""></option>
                    @foreach ($people as $id => $p)<option value="{{ $id }}">{{ $p['name'] }}{{ $p['sub'] ? ' (' . $p['sub'] . ')' : '' }}</option>@endforeach
                </select>
                <ol class="ba-order" id="approver-list" aria-label="Urutan approver"></ol>
                <span class="emp-help" id="approver-empty">Belum ada approver. Maksimal {{ \App\Models\SkLetter::MAX_APPROVERS }}.</span>
                <div id="approver-hidden"></div>
            </div>
            <div class="emp-field">
                <label for="notes">Catatan internal</label>
                <textarea id="notes" name="notes" class="emp-input" rows="3" maxlength="2000">{{ $v('notes') }}</textarea>
                <span class="emp-help">Tidak dicetak di PDF.</span>
            </div>
        </div>
    </section>

    <div class="sk-savebar">
        <span class="sk-savebar-note" id="save-note">Disimpan sebagai Draft. Ajukan untuk persetujuan dari halaman detail.</span>
        <a href="{{ $isEdit ? route('SkLetters.show', $skLetter->id) : route('SkLetters') }}" class="pr-btn">Batal</a>
        <button type="submit" class="pr-btn pr-btn-primary"><i class="fas fa-check" aria-hidden="true"></i> {{ $isEdit ? 'Simpan perubahan' : 'Simpan Draft' }}</button>
    </div>
</form>

<template id="clause-template">
    <li class="sk-clause"><span class="sk-clause-num"></span><textarea class="emp-input sk-rich" rows="2"></textarea><button type="button" class="sk-icon" data-remove-clause aria-label="Hapus baris"><i class="fas fa-xmark" aria-hidden="true"></i></button></li>
</template>

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="{{ asset('js/tinymce/tinymce.min.js') }}"></script>
    <script>
        // Setelah ready: inisialisasi global Stisla sudah jalan, jadi select2 di sini tidak dibungkus ulang
        $(function() {
            const TYPES = @json($typeData);
            const EMP = @json($empData);
            const LISTS = {
                position: @json($positions->pluck('name', 'id')),
                department: @json($departments->pluck('department_name', 'id')),
                store: @json($stores->pluck('name', 'id')),
                grading: @json($gradings->pluck('grading_name', 'id')),
                group: @json($groups->pluck('group_name', 'id')),
            };
            const EMP_TYPES = @json($empTypes);
            let rows = @json(array_values($initialRows));
            const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            const money = v => (v === null || v === undefined || v === '') ? '' : Number(String(v).replace(/\D/g, '')).toLocaleString('id-ID');
            const peopleEl = document.getElementById('people');

            const type = () => TYPES[$('#sk_type_id').val()] || null;

            function effectsText() {
                const t = type();
                if (!t) return 'Pilih jenis SK dulu.';
                const parts = [];
                if (t.position) parts.push('jabatan, departemen, lokasi, grading, dan group');
                if (t.salary) parts.push('gaji');
                if (t.status) parts.push(t.termination ? 'status karyawan menjadi Resign' : 'jenis karyawan');
                return parts.length ? 'Setelah disetujui penuh, sistem mengubah ' + parts.join(', ') + ' karyawan sesuai isian di bawah.' : 'Jenis ini tidak mengubah data karyawan.';
            }

            const options = (list, selected, empty) => `<option value="">${empty}</option>` + Object.entries(list)
                .sort((a, b) => String(a[1]).localeCompare(String(b[1])))
                .map(([id, name]) => `<option value="${esc(id)}" ${id === selected ? 'selected' : ''}>${esc(name)}</option>`).join('');

            function rowHtml(r, i) {
                const e = EMP[r.employee_id] || { name: 'Karyawan tidak aktif', nip: '' };
                const t = type() || {};
                const now = [LISTS.position[e.position], LISTS.department[e.department], LISTS.store[e.store]].filter(Boolean).map(esc).join(', ');
                const f = (name) => `employees[${i}][${name}]`;
                const sel = (key, name, label) => `<div class="emp-field"><label for="r${i}-${name}">${label}</label><select id="r${i}-${name}" class="emp-input sk-row-select" name="${f(name)}">${options(LISTS[key], r[name] || '', 'Tetap')}</select></div>`;
                const amount = (name, label) => `<div class="emp-field"><label for="r${i}-${name}">${label}</label><input id="r${i}-${name}" class="emp-input sk-money" name="${f(name)}" inputmode="numeric" autocomplete="off" placeholder="Tetap" value="${esc(money(r[name]))}"></div>`;
                return `<li class="sk-person" data-i="${i}">
                    <div class="sk-person-head">
                        <div><strong>${esc(e.name)}</strong><span class="sk-person-now">${e.nip ? 'NIP ' + esc(e.nip) + '. ' : ''}Sekarang: ${now || 'penempatan belum diisi'}${e.type ? ', ' + esc(e.type) : ''}${e.grading ? ', grading ' + esc(e.grading) : ''}</span></div>
                        <button type="button" class="pr-btn pr-btn-sm pr-btn-danger" data-remove-person="${i}" aria-label="Keluarkan ${esc(e.name)} dari SK"><i class="fas fa-xmark" aria-hidden="true"></i> Keluarkan</button>
                    </div>
                    <input type="hidden" name="${f('employee_id')}" value="${esc(r.employee_id)}">
                    <div class="emp-fields">
                        <fieldset class="sk-span-all" ${t.position ? '' : 'disabled hidden'} style="display:contents">
                            <p class="sk-group-title">Jabatan dan penempatan baru</p>
                            ${sel('position', 'new_position_id', 'Jabatan')}${sel('department', 'new_department_id', 'Departemen')}${sel('store', 'new_store_id', 'Lokasi')}
                            ${sel('grading', 'new_grading_id', 'Grading')}${sel('group', 'new_group_id', 'Group')}
                        </fieldset>
                        <fieldset ${t.status && !t.termination ? '' : 'disabled hidden'} style="display:contents">
                            <div class="emp-field"><label for="r${i}-type">Jenis karyawan baru</label><select id="r${i}-type" class="emp-input sk-row-select" name="${f('new_status_employee')}"><option value="">Tetap</option>${EMP_TYPES.map(x => `<option ${r.new_status_employee === x ? 'selected' : ''}>${esc(x)}</option>`).join('')}</select></div>
                        </fieldset>
                        <fieldset ${t.salary ? '' : 'disabled hidden'} style="display:contents">
                            <p class="sk-group-title">Gaji baru (Rupiah)</p>
                            ${(r.new_status_employee || e.type) === 'DW'
                                ? amount('daily_rate', 'Daily rate per hari (DW)')
                                : amount('basic_salary', 'Gaji pokok per bulan') + amount('positional_allowance', 'Tunjangan jabatan per bulan')}
                        </fieldset>
                        <div class="emp-field sk-span-all"><label for="r${i}-notes">Keterangan di PDF</label><input id="r${i}-notes" class="emp-input" name="${f('notes')}" maxlength="1000" value="${esc(r.notes)}"></div>
                    </div>
                </li>`;
            }

            // Simpan isian yang sedang diketik sebelum menggambar ulang (ganti jenis / tambah / keluarkan)
            function collect() {
                peopleEl.querySelectorAll('.sk-person').forEach(li => {
                    const r = rows[+li.dataset.i]; if (!r) return;
                    li.querySelectorAll('[name]').forEach(el => {
                        const m = el.name.match(/\[([a-z_]+)\]$/); if (m) r[m[1]] = el.value;
                    });
                });
            }
            function render() {
                peopleEl.innerHTML = rows.map(rowHtml).join('');
                document.getElementById('people-empty').hidden = rows.length > 0;
                document.getElementById('people-sub').textContent = rows.length
                    ? `${rows.length} karyawan. Isi hanya yang berubah; kolom kosong berarti tetap.`
                    : 'Isi hanya yang berubah; kolom kosong berarti tetap.';
                $('#sk-effects').text(effectsText());
                // Karyawan yang sudah ada tidak bisa ditambah dua kali
                $('#add-employee option').each(function() { this.disabled = !!this.value && rows.some(r => r.employee_id === this.value); });
                // Semua pilihan per karyawan memakai select2 (dibuat ulang setiap daftar digambar ulang)
                $(peopleEl).find('select.sk-row-select').each(function() {
                    $(this).select2({ width: '100%', placeholder: 'Tetap', allowClear: true });
                });
            }

            $('#add-employee').select2({ width: '100%', placeholder: 'Cari nama atau NIP' }).on('select2:select', function(e) {
                collect();
                rows.push({ employee_id: e.params.data.id });
                $(this).val('').trigger('change.select2');
                render();
                peopleEl.lastElementChild?.querySelector('select, input:not([type=hidden])')?.focus();
            });
            $('select.sk-select2').each(function() {
                $(this).select2({ width: '100%', placeholder: this.dataset.placeholder });
            });

            // ── Approver berurutan ──
            const PEOPLE = @json($people);
            const MAX_APPROVERS = {{ \App\Models\SkLetter::MAX_APPROVERS }};
            let approvers = @json($approverIds).filter(id => PEOPLE[id]);
            function renderApprovers() {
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
                    : `Belum ada approver. Maksimal ${MAX_APPROVERS}.`;
                const box = document.getElementById('approver-hidden');
                box.innerHTML = '';
                approvers.forEach(id => { const h = document.createElement('input'); h.type = 'hidden'; h.name = 'approvers[]'; h.value = id; box.appendChild(h); });
                $('#approver-select option').each(function() { this.disabled = !!this.value && approvers.includes(this.value); });
            }
            $('#approver-select').select2({ width: '100%', placeholder: 'Pilih karyawan sebagai approver berikutnya' }).on('select2:select', function(e) {
                const id = e.params.data.id;
                $(this).val('').trigger('change.select2');
                if (!id || approvers.includes(id)) return;
                if (approvers.length >= MAX_APPROVERS) return Swal.fire({ icon: 'info', title: `Maksimal ${MAX_APPROVERS} approver` });
                approvers.push(id); renderApprovers();
            });
            document.getElementById('approver-list').addEventListener('click', e => {
                const mv = e.target.closest('[data-move]');
                if (mv) {
                    const i = +mv.dataset.i, j = i + +mv.dataset.move;
                    [approvers[i], approvers[j]] = [approvers[j], approvers[i]];
                    renderApprovers();
                    document.querySelectorAll('#approver-list li')[j]?.querySelector(`[data-move="${mv.dataset.move}"]:not(:disabled)`)?.focus();
                    return;
                }
                const rm = e.target.closest('[data-remove]');
                if (rm) { approvers.splice(+rm.dataset.remove, 1); renderApprovers(); }
            });
            renderApprovers();
            $('#sk_type_id').on('change', () => { collect(); render(); });
            // Jenis karyawan baru menentukan kolom gaji (DW: daily rate; selain DW: gaji pokok + tunjangan jabatan)
            $(peopleEl).on('change', 'select[name$="[new_status_employee]"]', () => { collect(); render(); });
            peopleEl.addEventListener('click', e => {
                const b = e.target.closest('[data-remove-person]'); if (!b) return;
                collect(); rows.splice(+b.dataset.removePerson, 1); render();
            });
            // Nominal: titik ribuan saat diketik
            peopleEl.addEventListener('input', e => {
                if (!e.target.classList.contains('sk-money')) return;
                const pos = e.target.value.length - e.target.selectionStart;
                e.target.value = money(e.target.value);
                const p = Math.max(0, e.target.value.length - pos); e.target.setSelectionRange(p, p);
            });

            // ── Isi SK: menimbang, mengingat, menetapkan, keputusan memakai TinyMCE (public/js/tinymce) ──
            // Toolbar ringkas; tag yang diizinkan sama dengan App\Support\RichText di server (tanpa gambar, warna, font).
            const RICH = {
                license_key: 'gpl', menubar: false, branding: false, promotion: false, statusbar: false,
                plugins: 'lists link autoresize',
                toolbar: 'bold italic underline | bullist numlist | alignleft alignjustify | link | removeformat',
                valid_elements: 'p[style],br,strong/b,em/i,u,s,sub,sup,ul,ol[start],li,a[href|title|target]',
                valid_styles: { '*': 'text-align' },
                paste_data_images: false,
                link_default_target: '_blank',
                min_height: 110, max_height: 420, autoresize_bottom_margin: 8,
                content_style: 'body { font-family: Nunito, Arial, sans-serif; font-size: 14px; line-height: 1.55; margin: 8px 10px; } p { margin: 0 0 .4em; } ul, ol { margin: 0 0 .4em; padding-left: 1.4em; }',
                setup: ed => ed.on('change input undo redo', () => ed.save()),
            };
            const LIMITS = { menetapkan_text: 5000, menimbang: 1000, mengingat: 1000, keputusan: 2000 };
            let richSeq = 0;
            function richInit(ta, focus = false) {
                if (!ta.id) ta.id = 'sk-rich-' + (++richSeq);
                if (!window.tinymce) { if (focus) ta.focus(); return; }
                tinymce.init({ ...RICH, target: ta, placeholder: ta.getAttribute('placeholder') || '', iframe_aria_text: ta.getAttribute('aria-label') || 'Isi SK' })
                    .then(([ed]) => { if (focus && ed) ed.focus(); });
            }
            const richText = ta => {
                const ed = window.tinymce && tinymce.get(ta.id);
                return (ed ? ed.getContent({ format: 'text' }) : ta.value.replace(/<[^>]*>/g, '')).replace(/\u00a0/g, ' ').trim();
            };

            // Daftar pasal
            const tpl = document.getElementById('clause-template');
            function renumber(list) {
                list.querySelectorAll('.sk-clause').forEach((li, i) => {
                    li.querySelector('.sk-clause-num').textContent = (i + 1) + '.';
                    const ta = li.querySelector('textarea');
                    ta.setAttribute('aria-label', `${list.dataset.label} nomor ${i + 1}`);
                });
            }
            document.querySelectorAll('[data-clauses]').forEach(list => {
                if (!list.children.length) addClause(list, false);
                renumber(list);
            });
            document.querySelectorAll('#sk-form textarea.sk-rich').forEach(ta => richInit(ta));
            function addClause(list, focus = true) {
                const li = tpl.content.firstElementChild.cloneNode(true);
                const ta = li.querySelector('textarea');
                ta.name = list.dataset.clauses + '[]'; ta.placeholder = list.dataset.placeholder;
                list.appendChild(li); renumber(list);
                if (focus) richInit(ta, true);
            }
            document.querySelectorAll('[data-add-clause]').forEach(b => b.addEventListener('click', () => addClause(document.querySelector(`[data-clauses="${b.dataset.addClause}"]`))));
            document.getElementById('sk-form').addEventListener('click', e => {
                const b = e.target.closest('[data-remove-clause]'); if (!b) return;
                const list = b.closest('[data-clauses]'); const li = b.closest('li');
                const ta = li.querySelector('textarea');
                if (window.tinymce && ta.id) tinymce.get(ta.id)?.remove();
                li.remove();
                if (!list.children.length) { addClause(list, false); richInit(list.querySelector('textarea')); }
                renumber(list);
            });

            document.getElementById('sk-form').addEventListener('submit', e => {
                if (window.tinymce) tinymce.triggerSave(); // salin isi editor ke textarea sebelum dikirim
                for (const ta of document.querySelectorAll('#sk-form textarea.sk-rich')) {
                    const key = ta.id === 'menetapkan_text' ? 'menetapkan_text' : ta.name.replace('[]', '');
                    if (richText(ta).length <= LIMITS[key]) continue;
                    e.preventDefault();
                    const ed = window.tinymce && tinymce.get(ta.id); ed ? ed.focus() : ta.focus();
                    return Swal.fire({ icon: 'error', title: `${ta.getAttribute('aria-label')} terlalu panjang`, text: `Maksimal ${LIMITS[key].toLocaleString('id-ID')} karakter.` });
                }
                collect();
                if (!rows.length) { e.preventDefault(); $('#add-employee').select2('open'); $('#people-empty').text('Tambahkan minimal satu karyawan sebelum menyimpan.'); return; }
                if (!approvers.length) { e.preventDefault(); $('#approver-select').select2('open'); document.getElementById('approver-empty').textContent = 'Pilih minimal satu approver sebelum menyimpan.'; }
            });

            render();
        });
    </script>
@endpush
