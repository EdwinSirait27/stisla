{{--
    Form memo, dipakai create & edit (revisi).
    Variabel: $type (internal|external), $label, $memo (null saat create), $people, $returned (edit)
--}}
@php
    $req = '<span class="emp-req" aria-hidden="true">*</span>';
    $isEdit = (bool) $memo;
    $isExternal = $type === 'external';
    $approvers = old('approvers', $isEdit ? $memo->approvals->where('round', $memo->round)->sortBy('sequence')->pluck('employee_id')->values()->all() : []);
    $toIds = old('to', $isEdit ? $memo->recipients->where('role', 'to')->pluck('employee_id')->values()->all() : []);
    $ccIds = old('cc', $isEdit ? $memo->recipients->where('role', 'cc')->pluck('employee_id')->values()->all() : []);
    $externalText = old('external_emails', $isEdit ? $memo->externalRecipients->pluck('email')->implode("\n") : '');
    $clean = fn($ids) => array_values(array_filter((array) $ids, 'is_string'));
@endphp

@if ($errors->any())
    <div class="emp-errors" role="alert">
        <strong>Belum bisa diajukan.</strong>
        <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<form id="memo-form" action="{{ $isEdit ? route('memo.update', [$type, $memo->id]) : route('memo.store', $type) }}" method="POST" novalidate>
    @csrf
    @if ($isEdit) @method('PUT') @endif

    <div class="dt-layout">
        <div>
            <section class="pr-panel" aria-labelledby="h-isi">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="h-isi">Isi {{ strtolower($label) }}</h2>
                        <span class="pr-panel-sub">Tanda {!! $req !!} wajib diisi. {{ $isEdit ? "Nomor {$memo->document_number} tetap saat revisi." : 'Nomor diberikan saat diajukan.' }}</span>
                    </div>
                </div>
                <div class="emp-fields">
                    @if ($isExternal)
                        <div class="emp-field">
                            <label for="to_text">Kepada {!! $req !!}</label>
                            <input type="text" id="to_text" name="to_text" maxlength="255" required class="emp-input @error('to_text') is-invalid @enderror" style="max-width:none"
                                value="{{ old('to_text', $memo?->to_text) }}" placeholder="Mis. Bapak Budi Santoso, PT Sumber Makmur">
                            <span class="emp-help">Nama dan instansi tujuan, tampil di PDF.</span>
                        </div>
                        <div class="emp-field">
                            <label for="external_emails">Email tujuan {!! $req !!}</label>
                            <textarea id="external_emails" name="external_emails" rows="3" class="ba-textarea @error('external') is-invalid @enderror @error('external.*') is-invalid @enderror" style="min-height:90px"
                                aria-describedby="ext-help ext-status" placeholder="nama@perusahaan.com&#10;finance@perusahaan.com">{{ $externalText }}</textarea>
                            <span class="emp-help" id="ext-help">Satu alamat per baris, atau pisahkan dengan koma. Maksimal {{ \App\Services\MemoService::MAX_EXTERNAL }}. Setelah disetujui semua, memo dikirim ke alamat ini dengan PDF terlampir.</span>
                            <span class="emp-help" id="ext-status" role="status"></span>
                            @error('external')<span class="emp-error">{{ $message }}</span>@enderror
                            @error('external.*')<span class="emp-error">{{ $message }}</span>@enderror
                        </div>
                    @endif
                    <div class="emp-field">
                        <label for="subject">Perihal {!! $req !!}</label>
                        <input type="text" id="subject" name="subject" maxlength="255" required class="emp-input @error('subject') is-invalid @enderror" style="max-width:none"
                            value="{{ old('subject', $memo?->subject) }}" placeholder="Mis. Perubahan jam operasional store">
                    </div>
                    <div class="emp-field">
                        <label for="body">Isi memo {!! $req !!}</label>
                        {{-- TinyMCE (public/js/tinymce); HTML dibersihkan lagi di server (App\Support\RichText) --}}
                        <textarea id="body" name="body" class="ba-textarea @error('body') is-invalid @enderror" aria-describedby="body-help"
                            placeholder="Tulis isi memo.">{{ old('body', $memo ? $memo->bodyHtml() : '') }}</textarea>
                        @error('body')<span class="emp-error">{{ $message }}</span>@enderror
                        <span class="emp-help" id="body-help"><span id="body-count">0</span> dari 20.000 karakter. Format (tebal, daftar, tabel, rata teks) ikut tampil di PDF.</span>
                    </div>
                </div>
            </section>

            @unless ($isExternal)
                <section class="pr-panel" aria-labelledby="h-to">
                    <div class="pr-panel-head">
                        <div>
                            <h2 class="pr-panel-title" id="h-to">Kepada {!! $req !!}</h2>
                            <span class="pr-panel-sub">Karyawan tujuan memo. Mereka mendapat email dan bisa membukanya setelah memo disetujui semua approver.</span>
                        </div>
                    </div>
                    <div class="emp-fields">
                        <div class="emp-field">
                            <label for="to-select">Tambah karyawan tujuan</label>
                            <select id="to-select" class="ba-person" data-key="to" data-placeholder="Pilih karyawan">
                                <option value=""></option>
                                @foreach ($people as $p)<option value="{{ $p['id'] }}">{{ $p['label'] }}</option>@endforeach
                            </select>
                            <div class="ba-chips" id="to-list" aria-label="Karyawan tujuan terpilih"></div>
                            @error('to')<span class="emp-error">{{ $message }}</span>@enderror
                        </div>
                    </div>
                </section>
            @endunless

            <section class="pr-panel" aria-labelledby="h-approver">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="h-approver">Approver berurutan {!! $req !!}</h2>
                        <span class="pr-panel-sub">Disetujui sesuai urutan di bawah. Approver berikutnya baru mendapat giliran setelah yang sebelumnya menyetujui.</span>
                    </div>
                </div>
                <div class="emp-fields">
                    <div class="emp-field">
                        <label for="approver-select">Tambah approver</label>
                        <select id="approver-select" class="ba-person" data-key="approvers" data-placeholder="Pilih karyawan sebagai approver berikutnya">
                            <option value=""></option>
                            @foreach ($people as $p)<option value="{{ $p['id'] }}">{{ $p['label'] }}</option>@endforeach
                        </select>
                        <ol class="ba-order" id="approver-list" aria-label="Urutan approver"></ol>
                        <span class="emp-help" id="approver-empty">Belum ada approver. Maksimal {{ \App\Services\MemoService::MAX_APPROVERS }}.</span>
                        @error('approvers')<span class="emp-error">{{ $message }}</span>@enderror
                        @error('approvers.*')<span class="emp-error">{{ $message }}</span>@enderror
                    </div>
                </div>
            </section>

            <section class="pr-panel" aria-labelledby="h-cc">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="h-cc">Tembusan</h2>
                        <span class="pr-panel-sub">Karyawan yang diberi tahu lewat email setelah memo disetujui semua approver.</span>
                    </div>
                </div>
                <div class="emp-fields">
                    <div class="emp-field">
                        <label for="cc-select">Tambah tembusan</label>
                        <select id="cc-select" class="ba-person" data-key="cc" data-placeholder="Pilih karyawan sebagai tembusan">
                            <option value=""></option>
                            @foreach ($people as $p)<option value="{{ $p['id'] }}">{{ $p['label'] }}</option>@endforeach
                        </select>
                        <div class="ba-chips" id="cc-list" aria-label="Tembusan terpilih"></div>
                        @error('cc')<span class="emp-error">{{ $message }}</span>@enderror
                    </div>
                </div>
            </section>

            <div id="memo-hidden"></div>
            <div class="pr-actions" style="justify-content:flex-end;margin-bottom:var(--pr-space-lg)">
                <a href="{{ $isEdit ? route('memo.show', [$type, $memo->id]) : route('memo.index', $type) }}" class="pr-btn">Batal</a>
                <button type="submit" id="memo-submit" class="pr-btn pr-btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> {{ $isEdit ? 'Ajukan ulang' : 'Ajukan ' . strtolower($label) }}</button>
            </div>
        </div>

        <aside class="pr-panel">
            @if ($isEdit && ($returned ?? null))
                <div class="pr-panel-head"><div><h2 class="pr-panel-title">Alasan dikembalikan</h2>
                    <span class="pr-panel-sub">oleh {{ $returned->employee?->employee_name }}, {{ $returned->acted_at?->locale('id')->translatedFormat('d M Y H:i') }}</span></div></div>
                <p class="ba-step-note" style="margin:var(--pr-space-md) var(--pr-space-lg)">{{ $returned->note }}</p>
            @endif
            <div class="pr-panel-head"><div><h2 class="pr-panel-title">Alurnya</h2></div></div>
            <ul class="dt-rules">
                <li>Approver menyetujui satu per satu sesuai urutan, dan setiap persetujuan disertai tanda tangan.</li>
                <li>Kalau dikembalikan, Anda memperbaiki lalu mengajukan ulang. Persetujuan dimulai lagi dari approver pertama.</li>
                @if ($isExternal)
                    <li>Setelah semua menyetujui, memo dikirim ke email tujuan dengan PDF terlampir, dan tembusan diberi tahu.</li>
                @else
                    <li>Setelah semua menyetujui, karyawan tujuan dan tembusan mendapat email dan bisa membuka memo di HRX.</li>
                @endif
                <li>Email ke karyawan dikirim ke email kantor (company email). PDF bisa diunduh setelah disetujui semua.</li>
            </ul>
        </aside>
    </div>
</form>

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    <style>
        .emp-field:has(> .ba-person) { min-width: 0; }
        .ba-person + .select2-container { display: block; width: 100% !important; max-width: 100%; }
        .ba-person + .select2-container .select2-selection--single { display: flex; align-items: center; height: 40px; border: 1px solid var(--pr-field-edge); border-radius: var(--pr-radius-sm); font-family: var(--pr-font); font-size: var(--pr-text-md); }
        .ba-person + .select2-container .select2-selection__arrow { height: 38px; }
        .ba-person + .select2-container .select2-selection__rendered { flex: 1; min-width: 0; }
        .ba-person + .select2-container--focus .select2-selection { outline: 2px solid var(--pr-focus); }
        .select2-results__option[aria-disabled="true"] { color: var(--pr-muted); }
        .ba-lock { flex: none; font-size: var(--pr-text-sm); color: var(--pr-muted); }
    </style>
@endpush
@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="{{ asset('js/tinymce/tinymce.min.js') }}"></script>
    <script>
        $(function() {
            const PEOPLE = @json($people);
            const byId = Object.fromEntries(PEOPLE.map(p => [p.id, p]));
            const keep = ids => ids.filter(id => byId[id]);
            const state = {
                approvers: keep(@json($clean($approvers))),
                to: keep(@json($clean($toIds))),
                cc: keep(@json($clean($ccIds))),
            };
            const MAX = { approvers: {{ \App\Services\MemoService::MAX_APPROVERS }}, to: {{ \App\Services\MemoService::MAX_TO }}, cc: {{ \App\Services\MemoService::MAX_CC }} };
            const NAMES = { approvers: 'approver', to: 'karyawan tujuan', cc: 'tembusan' };
            const IS_EXTERNAL = @json($isExternal);
            const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            const form = document.getElementById('memo-form');

            function renderHidden() {
                const box = document.getElementById('memo-hidden');
                box.innerHTML = '';
                ['approvers', 'to', 'cc'].forEach(k => state[k].forEach(id => {
                    const i = document.createElement('input');
                    i.type = 'hidden'; i.name = k + '[]'; i.value = id;
                    box.appendChild(i);
                }));
            }
            function renderApprovers() {
                document.getElementById('approver-list').innerHTML = state.approvers.map((id, i) => {
                    const p = byId[id];
                    return `<li><span class="ba-num" aria-hidden="true">${i + 1}</span>
                        <span class="ba-who"><strong>${esc(p.name)}</strong><small>${esc(p.sub || p.nip || '')}</small>${p.mail ? '' : '<em>Tanpa email kantor, diberi tahu lewat HRX saja</em>'}</span>
                        <span class="ba-acts">
                            <button type="button" class="ba-icon" data-move="-1" data-i="${i}" ${i === 0 ? 'disabled' : ''} aria-label="Naikkan ${esc(p.name)}"><i class="fas fa-arrow-up" aria-hidden="true"></i></button>
                            <button type="button" class="ba-icon" data-move="1" data-i="${i}" ${i === state.approvers.length - 1 ? 'disabled' : ''} aria-label="Turunkan ${esc(p.name)}"><i class="fas fa-arrow-down" aria-hidden="true"></i></button>
                            <button type="button" class="ba-icon" data-remove="approvers" data-i="${i}" aria-label="Hapus ${esc(p.name)} dari approver"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                        </span></li>`;
                }).join('');
                document.getElementById('approver-empty').textContent = state.approvers.length
                    ? `${state.approvers.length} approver. Urutan bisa diubah dengan tombol panah.` : `Belum ada approver. Maksimal ${MAX.approvers}.`;
            }
            function renderChips(key, el) {
                if (!el) return;
                el.innerHTML = state[key].map((id, i) => `<span class="ba-chip">${esc(byId[id].name)}<button type="button" data-remove="${key}" data-i="${i}" aria-label="Hapus ${esc(byId[id].name)}"><i class="fas fa-xmark" aria-hidden="true"></i></button></span>`).join('');
            }
            function render() {
                renderApprovers();
                renderChips('to', document.getElementById('to-list'));
                renderChips('cc', document.getElementById('cc-list'));
                renderHidden(); syncOptions();
            }

            form.addEventListener('click', e => {
                const mv = e.target.closest('[data-move]');
                if (mv) {
                    const i = +mv.dataset.i, j = i + +mv.dataset.move;
                    [state.approvers[i], state.approvers[j]] = [state.approvers[j], state.approvers[i]];
                    render();
                    return;
                }
                const rm = e.target.closest('[data-remove]');
                if (rm) { state[rm.dataset.remove].splice(+rm.dataset.i, 1); render(); }
            });

            // Approver boleh sekaligus penerima; kepada & tembusan tidak boleh orang yang sama
            const $sel = $('.ba-person');
            $sel.each(function() { $(this).select2({ width: '100%', placeholder: this.dataset.placeholder, language: { noResults: () => 'Tidak ditemukan' } }); });
            $sel.on('select2:select', function(e) {
                const key = this.dataset.key, id = e.params.data.id;
                $(this).val('').trigger('change.select2');
                if (!id || state[key].includes(id)) return;
                if (key !== 'approvers' && [...state.to, ...state.cc].includes(id)) return;
                if (state[key].length >= MAX[key]) return Swal.fire({ icon: 'info', title: `Maksimal ${MAX[key]} ${NAMES[key]}` });
                state[key].push(id); render();
            });
            function syncOptions() {
                const recipients = new Set([...state.to, ...state.cc]);
                $sel.each(function() {
                    const key = this.dataset.key;
                    $(this).find('option[value!=""]').each(function() {
                        this.disabled = key === 'approvers' ? state.approvers.includes(this.value) : recipients.has(this.value);
                    });
                });
            }

            // Email luar (external memo): hitung & tandai yang tidak valid
            const ext = document.getElementById('external_emails');
            const parseEmails = () => [...new Set((ext?.value || '').split(/[\s,;]+/).map(s => s.trim().toLowerCase()).filter(Boolean))];
            const isEmail = s => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(s);
            const updateExt = () => {
                if (!ext) return;
                const list = parseEmails(), bad = list.filter(e => !isEmail(e));
                const status = document.getElementById('ext-status');
                status.textContent = list.length ? `${list.length} alamat${bad.length ? `, tidak valid: ${bad.join(', ')}` : ''}.` : '';
                status.classList.toggle('emp-error', bad.length > 0);
            };
            ext?.addEventListener('input', updateExt); updateExt();

            // Isi: TinyMCE, hitungan karakter dari teksnya saja (sama dengan batas di server)
            const body = document.getElementById('body'), count = document.getElementById('body-count');
            const BODY_MAX = 20000;
            const bodyText = () => {
                const ed = window.tinymce && tinymce.get('body');
                return (ed ? ed.getContent({ format: 'text' }) : body.value.replace(/<[^>]*>/g, '')).replace(/ /g, ' ').trim();
            };
            const updateCount = () => {
                const n = bodyText().length;
                count.textContent = n.toLocaleString('id-ID');
                count.parentElement.classList.toggle('emp-error', n > BODY_MAX);
            };
            if (window.tinymce) {
                tinymce.init({
                    selector: '#body', license_key: 'gpl', menubar: false, branding: false, promotion: false,
                    plugins: 'lists link table autoresize',
                    toolbar: 'undo redo | bold italic underline | alignleft aligncenter alignright alignjustify | bullist numlist | table link | removeformat',
                    // Sama dengan yang diizinkan server (App\Support\RichText)
                    valid_elements: 'p[style],br,strong/b,em/i,u,s,sub,sup,blockquote,h3,h4,ul,ol[start],li,a[href|title|target],table[style|border|cellpadding|cellspacing],thead,tbody,tfoot,tr,th[style|colspan|rowspan],td[style|colspan|rowspan]',
                    valid_styles: { '*': 'text-align,width,border-collapse' },
                    paste_data_images: false, link_default_target: '_blank',
                    table_default_styles: { width: '100%', 'border-collapse': 'collapse' }, table_default_attributes: { border: '1' },
                    autoresize_bottom_margin: 16, min_height: 300, max_height: 700,
                    placeholder: body.getAttribute('placeholder'),
                    content_style: 'body { font-family: Nunito, Arial, sans-serif; font-size: 15px; line-height: 1.6; } table { border-collapse: collapse; } td, th { border: 1px solid #c9ccd6; padding: 4px 6px; }',
                    setup: ed => { ed.on('init input change keyup undo redo SetContent', updateCount); ed.on('change', () => ed.save()); },
                });
            }
            body.addEventListener('input', updateCount); updateCount();

            document.getElementById('memo-submit').addEventListener('click', function(e) {
                e.preventDefault();
                const need = (el, title) => { el.focus(); Swal.fire({ icon: 'error', title }); return false; };
                if (IS_EXTERNAL) {
                    const toText = document.getElementById('to_text');
                    if (!toText.value.trim()) return need(toText, 'Kepada belum diisi');
                    const list = parseEmails();
                    if (!list.length) return need(ext, 'Isi minimal satu email tujuan');
                    if (list.some(x => !isEmail(x))) return need(ext, 'Ada alamat email yang tidak valid');
                }
                const subject = document.getElementById('subject');
                if (!subject.value.trim()) return need(subject, 'Perihal belum diisi');
                if (window.tinymce) tinymce.triggerSave();
                const focusBody = () => (window.tinymce && tinymce.get('body') ? tinymce.get('body').focus() : body.focus());
                if (!bodyText()) { focusBody(); return Swal.fire({ icon: 'error', title: 'Isi memo belum diisi' }); }
                if (bodyText().length > BODY_MAX) { focusBody(); return Swal.fire({ icon: 'error', title: 'Isi memo terlalu panjang', text: 'Maksimal 20.000 karakter.' }); }
                if (!IS_EXTERNAL && !state.to.length) { $('#to-select').select2('open'); return Swal.fire({ icon: 'error', title: 'Pilih minimal satu karyawan tujuan' }); }
                if (!state.approvers.length) { $('#approver-select').select2('open'); return Swal.fire({ icon: 'error', title: 'Pilih minimal satu approver' }); }
                const chain = state.approvers.map((id, i) => `${i + 1}. ${esc(byId[id].name)}`).join('<br>');
                const dest = IS_EXTERNAL ? `${parseEmails().length} alamat email` : `${state.to.length} karyawan`;
                Swal.fire({
                    icon: 'question', title: @json($isEdit ? 'Ajukan ulang memo?' : 'Ajukan memo?'),
                    html: `Disetujui berurutan oleh:<br>${chain}<br><br>Dikirim ke ${dest}${state.cc.length ? `, tembusan ${state.cc.length} orang` : ''} setelah disetujui semua.`,
                    showCancelButton: true, confirmButtonText: @json($isEdit ? 'Ajukan ulang' : 'Ajukan'), cancelButtonText: 'Periksa lagi', confirmButtonColor: '#4f46e5',
                }).then(r => { if (r.isConfirmed) { this.disabled = true; form.submit(); } });
            });

            render();
        });
    </script>
@endpush
