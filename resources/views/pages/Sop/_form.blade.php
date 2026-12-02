{{--
    Form SOP + versinya, dipakai create & edit.
    Variabel: $sop, $version (null saat create), $categories, $companies, $departments, $stores, $positions,
    $people, $otherSops, $meEmployeeId, $manage, $returned, $statuses
--}}
@php
    $req = '<span class="emp-req" aria-hidden="true">*</span>';
    $isEdit = (bool) $version;
    $scopes = $version?->scopes ?? collect();
    $pick = fn(string $type, bool $exclude) => old(($exclude ? 'exclude' : 'scope') . '.' . $type,
        $scopes->where('scope_type', $type)->where('is_exclude', $exclude)->map(fn($s) => $type === 'status_employee' ? $s->scope_value : $s->scope_id)->values()->all());
    $scopeAll = (bool) old('scope_all', $scopes->where('scope_type', 'all')->where('is_exclude', false)->isNotEmpty());
    $contentType = old('content_type', $version->content_type ?? 'editor');
    $approvers = array_values(array_filter((array) old('approvers', $version->approver_ids ?? []), 'is_string'));
    $requiresAck = (bool) old('requires_ack', $version->requires_ack ?? true);
    $refIds = (array) old('references', $sop ? $sop->references->whereNotNull('related_sop_id')->pluck('related_sop_id')->all() : []);
    $extRefs = old('external_refs', $sop ? $sop->references->whereNull('related_sop_id')->map(fn($r) => ['title' => $r->external_title, 'url' => $r->external_url])->values()->all() : []);
    $extRefs = $extRefs ?: [['title' => '', 'url' => '']];
    $peopleMap = collect($people)->keyBy('id');
    $approverPeople = collect($people)->reject(fn($p) => $p['id'] === $meEmployeeId)->values();
    $revisionNo = $version->revision_no ?? 0;
    $scopeGroups = [
        'company'         => ['Perusahaan', $companies],
        'department'      => ['Departemen', $departments],
        'store'           => ['Lokasi', $stores],
        'position'        => ['Jabatan', $positions],
        'status_employee' => ['Status karyawan', collect($statuses)->mapWithKeys(fn($s) => [$s => $s])],
    ];
    $peopleOptions = collect($people)->mapWithKeys(fn($p) => [$p['id'] => $p['label']]);
@endphp

@if ($errors->any())
    <div class="emp-errors" role="alert">
        <strong>{{ session('warning') ? 'Draf tersimpan, tapi belum bisa diajukan.' : 'Belum bisa disimpan.' }}</strong>
        <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@elseif (session('success'))
    <p class="bl-notice is-ok" role="status">{{ session('success') }}</p>
@endif

<form id="sop-form" action="{{ $isEdit ? route('sop.update', [$sop->id, $version->id]) : route('sop.store') }}" method="POST" enctype="multipart/form-data" novalidate>
    @csrf
    @if ($isEdit) @method('PUT') @endif

    <div class="dt-layout">
        <div>
            <section class="pr-panel" aria-labelledby="h-id">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="h-id">Identitas SOP</h2>
                        <span class="pr-panel-sub">Tetap sama di setiap revisi. Tanda {!! $req !!} wajib diisi.</span>
                    </div>
                </div>
                <div class="emp-fields dt-fields-2">
                    <div class="emp-field dt-wide">
                        <label for="title">Judul {!! $req !!}</label>
                        <input type="text" id="title" name="title" maxlength="255" required class="emp-input @error('title') is-invalid @enderror" style="max-width:none"
                            value="{{ old('title', $sop?->title) }}" placeholder="Mis. Penerimaan barang dari supplier">
                    </div>
                    <div class="emp-field">
                        <label for="sop_category_id">Kategori</label>
                        <select id="sop_category_id" name="sop_category_id" class="dt-select" @disabled($isEdit && $sop->status !== 'draft')>
                            <option value="">Tanpa kategori</option>
                            @foreach ($categories as $c)
                                <option value="{{ $c->id }}" data-prefix="{{ $c->prefix }}" @selected(old('sop_category_id', $sop?->sop_category_id) === $c->id)>{{ $c->name }} ({{ $c->prefix }})</option>
                            @endforeach
                        </select>
                        @if ($isEdit && $sop->status !== 'draft')<input type="hidden" name="sop_category_id" value="{{ $sop->sop_category_id }}">@endif
                    </div>
                    <div class="emp-field">
                        <label for="code">Nomor SOP</label>
                        @if ($isEdit)
                            <input type="text" class="emp-input" value="{{ $sop->code }}" readonly style="max-width:none">
                            <span class="emp-help">Nomor tetap di setiap revisi.</span>
                        @elseif ($manage)
                            <input type="text" id="code" name="code" maxlength="50" class="emp-input @error('code') is-invalid @enderror" style="max-width:none" value="{{ old('code') }}" placeholder="Otomatis" aria-describedby="code-help">
                            <span class="emp-help" id="code-help">Kosongkan untuk nomor otomatis: <code class="sp-code" id="code-preview">SOP-001</code> dan seterusnya.</span>
                        @else
                            <input type="text" class="emp-input" value="Otomatis" readonly style="max-width:none">
                            <span class="emp-help">Diberikan saat disimpan, mengikuti kategori.</span>
                        @endif
                    </div>
                    <div class="emp-field">
                        <label for="owner_department_id">Departemen pemilik</label>
                        <select id="owner_department_id" name="owner_department_id" class="sp-select sp-single" data-placeholder="Pilih departemen">
                            <option value=""></option>
                            @foreach ($departments as $id => $name)<option value="{{ $id }}" @selected(old('owner_department_id', $sop?->owner_department_id) === $id)>{{ $name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="emp-field">
                        <label for="owner_employee_id">PIC (pemilik SOP)</label>
                        <select id="owner_employee_id" name="owner_employee_id" class="sp-select sp-single" data-placeholder="Pilih karyawan">
                            <option value=""></option>
                            @foreach ($people as $p)<option value="{{ $p['id'] }}" @selected(old('owner_employee_id', $sop?->owner_employee_id) === $p['id'])>{{ $p['label'] }}</option>@endforeach
                        </select>
                        <span class="emp-help">PIC yang punya permission CreateSop bisa membuat revisi.</span>
                    </div>
                    <div class="emp-field">
                        <label for="company_id">Perusahaan</label>
                        <select id="company_id" name="company_id" class="dt-select">
                            <option value="">Semua perusahaan</option>
                            @foreach ($companies as $id => $name)<option value="{{ $id }}" @selected(old('company_id', $sop?->company_id) === $id)>{{ $name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="emp-field">
                        <label for="review_cycle_months">Review berkala</label>
                        <select id="review_cycle_months" name="review_cycle_months" class="dt-select">
                            <option value="">Tidak dijadwalkan</option>
                            @foreach ([3 => 'Tiap 3 bulan', 6 => 'Tiap 6 bulan', 12 => 'Tiap tahun', 24 => 'Tiap 2 tahun', 36 => 'Tiap 3 tahun'] as $m => $label)
                                <option value="{{ $m }}" @selected((int) old('review_cycle_months', $sop?->review_cycle_months) === $m)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <span class="emp-help">Dihitung dari tanggal berlaku. SOP yang jatuh tempo ditandai di pustaka.</span>
                    </div>
                </div>
            </section>

            <section class="pr-panel" aria-labelledby="h-isi">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="h-isi">Isi SOP {{ $isEdit ? $version->revision_label : 'Rev. 00' }} {!! $req !!}</h2>
                        <span class="pr-panel-sub">Tulis langsung di editor, atau unggah dokumen yang sudah jadi.</span>
                    </div>
                </div>
                <div class="emp-fields">
                    <fieldset class="emp-field" style="border:0;margin:0;padding:0">
                        <legend class="sr-only">Cara mengisi SOP</legend>
                        <div class="sp-seg">
                            <label><input type="radio" name="content_type" value="editor" @checked($contentType === 'editor')><span><strong>Tulis di editor</strong><small>PDF dibuat otomatis saat SOP terbit.</small></span></label>
                            <label><input type="radio" name="content_type" value="file" @checked($contentType === 'file')><span><strong>Unggah file</strong><small>PDF, atau Word .docx yang diubah menjadi teks untuk dibaca.</small></span></label>
                        </div>
                    </fieldset>

                    <div class="emp-field" data-content="editor" @if ($contentType !== 'editor') hidden @endif>
                        <label for="body">Isi</label>
                        <textarea id="body" name="body" class="ba-textarea @error('body') is-invalid @enderror" aria-describedby="body-help"
                            placeholder="Tujuan, ruang lingkup, definisi, langkah-langkah, dan dokumen terkait.">{{ old('body', $version?->content_type === 'editor' ? $version->bodyHtml() : '') }}</textarea>
                        <span class="emp-help" id="body-help"><span id="body-count">0</span> dari {{ number_format(\App\Services\SopService::BODY_MAX_CHARS, 0, ',', '.') }} karakter. Judul, daftar bernomor, dan tabel ikut tampil di PDF.</span>
                    </div>

                    <div class="emp-field" data-content="file" @if ($contentType !== 'file') hidden @endif>
                        <label for="content_file">File SOP</label>
                        @if ($version?->file_path)
                            <p class="sp-current-file"><i class="fas {{ $version->isPdf() ? 'fa-file-pdf' : 'fa-file-word' }}" aria-hidden="true"></i> {{ $version->file_name }} ({{ number_format(max(1, $version->file_size / 1024), 0, ',', '.') }} KB). Pilih file baru untuk mengganti.</p>
                        @endif
                        <input type="file" id="content_file" name="content_file" accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                            class="emp-input @error('content_file') is-invalid @enderror" style="max-width:none;height:auto;padding:8px" aria-describedby="file-help">
                        <span class="emp-help" id="file-help">PDF atau Word .docx, maksimal 20 MB. File .doc lama: buka di Word lalu simpan sebagai .docx. Isi Word ditampilkan sebagai teks (gambar di dalamnya tidak ikut).</span>
                    </div>

                    <div class="emp-field">
                        <label for="change_summary">Ringkasan perubahan @if ($revisionNo > 0){!! $req !!}@endif</label>
                        <textarea id="change_summary" name="change_summary" rows="3" maxlength="2000" class="ba-textarea @error('change_summary') is-invalid @enderror" style="min-height:80px"
                            placeholder="{{ $revisionNo > 0 ? 'Apa yang berubah dari revisi sebelumnya. Ditampilkan ke karyawan saat membaca.' : 'Opsional untuk versi pertama, mis. latar belakang SOP ini dibuat.' }}">{{ old('change_summary', $version?->change_summary) }}</textarea>
                    </div>
                </div>
            </section>

            <section class="pr-panel" aria-labelledby="h-scope">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="h-scope">Berlaku untuk {!! $req !!}</h2>
                        <span class="pr-panel-sub">Pilihan dalam satu kotak berarti salah satunya; antar kotak berarti semuanya harus cocok. Mis. Lokasi A dan B dengan Jabatan Kasir artinya kasir di lokasi A atau B.</span>
                    </div>
                </div>
                <div class="emp-fields">
                    <label class="dt-check">
                        <input type="checkbox" name="scope_all" value="1" id="scope_all" @checked($scopeAll)>
                        <span><strong>Semua karyawan aktif</strong><small>Pengecualian di bawah tetap berlaku.</small></span>
                    </label>

                    <div id="scope-include">
                        <p class="sp-scope-title">Hanya karyawan yang cocok dengan</p>
                        <div class="sp-scope">
                            @foreach ($scopeGroups as $type => [$label, $options])
                                <div class="emp-field">
                                    <label for="scope-{{ $type }}">{{ $label }}</label>
                                    <select id="scope-{{ $type }}" name="scope[{{ $type }}][]" multiple class="sp-select sp-multi" data-placeholder="Semua {{ mb_strtolower($label) }}">
                                        @foreach ($options as $id => $name)<option value="{{ $id }}" @selected(in_array($id, $pick($type, false), true))>{{ $name }}</option>@endforeach
                                    </select>
                                </div>
                            @endforeach
                        </div>
                        <p class="sp-scope-title">Ditambah karyawan tertentu</p>
                        <div class="emp-field">
                            <label for="scope-employee" class="sr-only">Karyawan tertentu</label>
                            <select id="scope-employee" name="scope[employee][]" multiple class="sp-select sp-multi" data-placeholder="Pilih karyawan di luar filter di atas">
                                @foreach ($peopleOptions as $id => $name)<option value="{{ $id }}" @selected(in_array($id, $pick('employee', false), true))>{{ $name }}</option>@endforeach
                            </select>
                        </div>
                    </div>

                    <p class="sp-scope-title">Kecuali</p>
                    <div class="sp-scope">
                        @foreach (['department' => 'Departemen', 'store' => 'Lokasi', 'position' => 'Jabatan', 'status_employee' => 'Status karyawan'] as $type => $label)
                            <div class="emp-field">
                                <label for="exclude-{{ $type }}">{{ $label }}</label>
                                <select id="exclude-{{ $type }}" name="exclude[{{ $type }}][]" multiple class="sp-select sp-multi" data-placeholder="Tidak ada">
                                    @foreach ($scopeGroups[$type][1] as $id => $name)<option value="{{ $id }}" @selected(in_array($id, $pick($type, true), true))>{{ $name }}</option>@endforeach
                                </select>
                            </div>
                        @endforeach
                        <div class="emp-field">
                            <label for="exclude-employee">Karyawan</label>
                            <select id="exclude-employee" name="exclude[employee][]" multiple class="sp-select sp-multi" data-placeholder="Tidak ada">
                                @foreach ($peopleOptions as $id => $name)<option value="{{ $id }}" @selected(in_array($id, $pick('employee', true), true))>{{ $name }}</option>@endforeach
                            </select>
                        </div>
                    </div>

                    <div class="sp-reach" id="sp-reach" role="status" aria-live="polite">
                        <span>Mencakup</span>
                        <strong id="reach-count">-</strong>
                        <small id="reach-sample">Pilih siapa yang wajib menjalankan SOP ini.</small>
                    </div>
                    @error('scopes')<span class="emp-error">{{ $message }}</span>@enderror
                </div>
            </section>

            <section class="pr-panel" aria-labelledby="h-ack">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="h-ack">Konfirmasi baca</h2>
                        <span class="pr-panel-sub">Rencana saja; HR menetapkannya saat menerbitkan.</span>
                    </div>
                </div>
                <div class="emp-fields dt-fields-2">
                    <label class="dt-check dt-wide">
                        <input type="checkbox" name="requires_ack" value="1" id="requires_ack" @checked($requiresAck)>
                        <span><strong>Wajib konfirmasi sudah membaca dan memahami</strong><small>Karyawan menekan konfirmasi di halaman SOP, dan HR melihat siapa yang belum.</small></span>
                    </label>
                    <div class="emp-field">
                        <label for="ack_due_days">Batas konfirmasi</label>
                        <input type="number" id="ack_due_days" name="ack_due_days" min="1" max="90" class="emp-input" value="{{ old('ack_due_days', $version->ack_due_days ?? 7) }}" aria-describedby="due-help">
                        <span class="emp-help" id="due-help">Hari setelah SOP diterima.</span>
                    </div>
                    <div class="emp-field">
                        <label for="effective_date">Rencana tanggal berlaku</label>
                        <input type="date" id="effective_date" name="effective_date" class="emp-input" value="{{ old('effective_date', $version?->effective_date?->format('Y-m-d')) }}">
                    </div>
                </div>
            </section>

            <section class="pr-panel" aria-labelledby="h-approver">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="h-approver">Approver berurutan</h2>
                        <span class="pr-panel-sub">Wajib saat diajukan. Approver berikutnya mendapat giliran setelah yang sebelumnya menyetujui, dan setiap persetujuan disertai tanda tangan.</span>
                    </div>
                </div>
                <div class="emp-fields">
                    <div class="emp-field">
                        <label for="approver-select">Tambah approver</label>
                        <select id="approver-select" class="sp-select sp-person" data-placeholder="Pilih karyawan sebagai approver berikutnya">
                            <option value=""></option>
                            @foreach ($approverPeople as $p)<option value="{{ $p['id'] }}">{{ $p['label'] }}</option>@endforeach
                        </select>
                        <ol class="ba-order" id="approver-list" aria-label="Urutan approver"></ol>
                        <span class="emp-help" id="approver-empty">Belum ada approver. Maksimal {{ \App\Services\SopService::MAX_APPROVERS }}.</span>
                        @error('approvers')<span class="emp-error">{{ $message }}</span>@enderror
                        @error('approvers.*')<span class="emp-error">{{ $message }}</span>@enderror
                    </div>
                </div>
            </section>

            <section class="pr-panel" aria-labelledby="h-more">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="h-more">Lampiran dan referensi</h2>
                        <span class="pr-panel-sub">Formulir, flowchart, atau contoh; dan SOP atau aturan yang terkait.</span>
                    </div>
                </div>
                <div class="emp-fields">
                    <div class="emp-field">
                        <label for="attachments">Lampiran</label>
                        @if ($isEdit && $version->attachments->isNotEmpty())
                            <ul class="sp-att" aria-label="Lampiran tersimpan">
                                @foreach ($version->attachments as $a)
                                    <li><span><i class="fas {{ $a->isImage() ? 'fa-image' : 'fa-file-pdf' }}" aria-hidden="true"></i> {{ $a->original_name }}</span>
                                        <label><input type="checkbox" name="remove_attachments[]" value="{{ $a->id }}"> Hapus</label></li>
                                @endforeach
                            </ul>
                        @endif
                        <input type="file" id="attachments" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf" class="emp-input" style="max-width:none;height:auto;padding:8px" aria-describedby="att-help">
                        <span class="emp-help" id="att-help">Foto atau PDF, maksimal {{ \App\Services\SopService::MAX_ATTACHMENTS }} file, 10 MB per file.</span>
                    </div>
                    <div class="emp-field">
                        <label for="references">SOP terkait</label>
                        <select id="references" name="references[]" multiple class="sp-select sp-multi" data-placeholder="Pilih SOP lain">
                            @foreach ($otherSops as $o)<option value="{{ $o->id }}" @selected(in_array($o->id, $refIds, true))>{{ $o->code }} {{ $o->title }}</option>@endforeach
                        </select>
                    </div>
                    <div class="emp-field">
                        <span class="sp-scope-title" style="margin:0">Referensi luar</span>
                        <div class="sp-refs" id="ext-refs">
                            @foreach ($extRefs as $i => $r)
                                <div class="sp-ref-row">
                                    <label class="sr-only" for="ref-title-{{ $i }}">Judul referensi</label>
                                    <input type="text" id="ref-title-{{ $i }}" name="external_refs[{{ $i }}][title]" maxlength="255" class="emp-input" style="max-width:none" value="{{ $r['title'] ?? '' }}" placeholder="Mis. UU No. 13 Tahun 2003 pasal 77">
                                    <label class="sr-only" for="ref-url-{{ $i }}">Tautan</label>
                                    <input type="url" id="ref-url-{{ $i }}" name="external_refs[{{ $i }}][url]" maxlength="500" class="emp-input" style="max-width:none" value="{{ $r['url'] ?? '' }}" placeholder="https:// (opsional)">
                                    <button type="button" class="ba-icon" data-ref-del aria-label="Hapus referensi ini"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                                </div>
                            @endforeach
                        </div>
                        <div><button type="button" class="pr-btn pr-btn-sm" id="ref-add"><i class="fas fa-plus" aria-hidden="true"></i> Tambah referensi</button></div>
                        @error('external_refs.*.url')<span class="emp-error">{{ $message }}</span>@enderror
                    </div>
                </div>
            </section>

            <div id="sop-hidden"></div>
            <div class="pr-actions" style="justify-content:flex-end;margin-bottom:var(--pr-space-lg)">
                <a href="{{ $isEdit ? route('sop.show', [$sop->id, 'versi' => $version->id]) : route('sop.index') }}" class="pr-btn">Batal</a>
                <button type="submit" name="action" value="save" class="pr-btn" data-action="save"><i class="fas fa-floppy-disk" aria-hidden="true"></i> Simpan draf</button>
                <button type="submit" name="action" value="submit" class="pr-btn pr-btn-primary" data-action="submit"><i class="fas fa-paper-plane" aria-hidden="true"></i> {{ $version?->status === 'revision' ? 'Simpan dan ajukan ulang' : 'Simpan dan ajukan' }}</button>
            </div>
        </div>

        <aside class="pr-panel">
            @if ($returned)
                <div class="pr-panel-head"><div><h2 class="pr-panel-title">Alasan dikembalikan</h2>
                    <span class="pr-panel-sub">oleh {{ $returned->employee?->employee_name }}, {{ $returned->acted_at?->locale('id')->translatedFormat('j M Y H:i') }}</span></div></div>
                <p class="ba-step-note" style="margin:var(--pr-space-md) var(--pr-space-lg)">{{ $returned->note }}</p>
            @endif
            <div class="pr-panel-head"><div><h2 class="pr-panel-title">Alurnya</h2></div></div>
            <ul class="dt-rules">
                <li>Simpan draf kapan saja. Saat diajukan, approver menyetujui satu per satu sesuai urutan.</li>
                <li>Kalau dikembalikan, perbaiki lalu ajukan ulang. Persetujuan dimulai lagi dari approver pertama.</li>
                <li>Setelah semua menyetujui, HR menerbitkan dan menetapkan tanggal berlaku. SOP langsung terkirim ke semua karyawan dalam scope.</li>
                <li>Karyawan baru atau yang pindah lokasi, jabatan, atau departemen ikut menerima SOP setiap malam.</li>
                <li>Revisi baru menggantikan versi lama saat terbit, dan karyawan diminta konfirmasi lagi.</li>
            </ul>
        </aside>
    </div>
</form>

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
@endpush
@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="{{ asset('js/tinymce/tinymce.min.js') }}"></script>
    <script>
        $(function() {
            const PEOPLE = @json($approverPeople);
            const byId = Object.fromEntries(PEOPLE.map(p => [p.id, p]));
            const MAX = {{ \App\Services\SopService::MAX_APPROVERS }};
            const BODY_MAX = {{ \App\Services\SopService::BODY_MAX_CHARS }};
            const REV = {{ $revisionNo }};
            let approvers = @json($approvers).filter(id => byId[id]);
            const form = document.getElementById('sop-form');
            const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

            // ── Select2 ──
            $('.sp-single').each(function() { $(this).select2({ width: '100%', allowClear: true, placeholder: this.dataset.placeholder, language: { noResults: () => 'Tidak ditemukan' } }); });
            $('.sp-multi').each(function() { $(this).select2({ width: '100%', placeholder: this.dataset.placeholder, closeOnSelect: false, language: { noResults: () => 'Tidak ditemukan' } }); });
            $('.sp-person').select2({ width: '100%', placeholder: $('.sp-person').data('placeholder'), language: { noResults: () => 'Tidak ditemukan' } });

            // ── Nomor otomatis (pratinjau prefix) ──
            const cat = document.getElementById('sop_category_id'), codePreview = document.getElementById('code-preview');
            const updateCode = () => { if (!codePreview) return; const p = cat.selectedOptions[0]?.dataset.prefix; codePreview.textContent = p ? `SOP-${p}-001` : 'SOP-001'; };
            cat?.addEventListener('change', updateCode); updateCode();

            // ── Isi: editor atau file ──
            const showContent = () => {
                const t = form.querySelector('input[name=content_type]:checked')?.value;
                form.querySelectorAll('[data-content]').forEach(el => { el.hidden = el.dataset.content !== t; });
            };
            form.querySelectorAll('input[name=content_type]').forEach(r => r.addEventListener('change', showContent));

            const body = document.getElementById('body'), count = document.getElementById('body-count');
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
                    toolbar: 'undo redo | blocks | bold italic underline | alignleft aligncenter alignjustify | bullist numlist | table link | removeformat',
                    block_formats: 'Paragraf=p; Judul bagian=h3; Sub judul=h4',
                    valid_elements: 'p[style],br,strong/b,em/i,u,s,sub,sup,blockquote,h3,h4,ul,ol[start],li,a[href|title|target],table[style|border|cellpadding|cellspacing],thead,tbody,tfoot,tr,th[style|colspan|rowspan],td[style|colspan|rowspan]',
                    valid_styles: { '*': 'text-align,width,border-collapse' },
                    paste_data_images: false, link_default_target: '_blank',
                    table_default_styles: { width: '100%', 'border-collapse': 'collapse' }, table_default_attributes: { border: '1' },
                    min_height: 360, max_height: 800, autoresize_bottom_margin: 16,
                    placeholder: body.getAttribute('placeholder'),
                    content_style: 'body { font-family: Nunito, Arial, sans-serif; font-size: 15px; line-height: 1.6; } table { border-collapse: collapse; } td, th { border: 1px solid #c9ccd6; padding: 4px 6px; }',
                    setup: ed => { ed.on('init input change keyup undo redo SetContent', updateCount); ed.on('change', () => ed.save()); },
                });
            }
            body.addEventListener('input', updateCount); updateCount();

            // ── Approver berurutan ──
            function renderApprovers() {
                document.getElementById('approver-list').innerHTML = approvers.map((id, i) => {
                    const p = byId[id];
                    return `<li><span class="ba-num" aria-hidden="true">${i + 1}</span>
                        <span class="ba-who"><strong>${esc(p.name)}</strong><small>${esc(p.sub || p.nip || '')}</small></span>
                        <span class="ba-acts">
                            <button type="button" class="ba-icon" data-move="-1" data-i="${i}" ${i === 0 ? 'disabled' : ''} aria-label="Naikkan ${esc(p.name)}"><i class="fas fa-arrow-up" aria-hidden="true"></i></button>
                            <button type="button" class="ba-icon" data-move="1" data-i="${i}" ${i === approvers.length - 1 ? 'disabled' : ''} aria-label="Turunkan ${esc(p.name)}"><i class="fas fa-arrow-down" aria-hidden="true"></i></button>
                            <button type="button" class="ba-icon" data-remove data-i="${i}" aria-label="Hapus ${esc(p.name)} dari approver"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                        </span></li>`;
                }).join('');
                document.getElementById('approver-empty').textContent = approvers.length
                    ? `${approvers.length} approver. Urutan bisa diubah dengan tombol panah.` : `Belum ada approver. Maksimal ${MAX}.`;
                document.getElementById('sop-hidden').innerHTML = approvers.map(id => `<input type="hidden" name="approvers[]" value="${esc(id)}">`).join('');
                $('.sp-person option[value!=""]').each(function() { this.disabled = approvers.includes(this.value); });
            }
            $('.sp-person').on('select2:select', function(e) {
                const id = e.params.data.id;
                $(this).val('').trigger('change.select2');
                if (!id || approvers.includes(id)) return;
                if (approvers.length >= MAX) return Swal.fire({ icon: 'info', title: `Maksimal ${MAX} approver` });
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
                if (rm) { approvers.splice(+rm.dataset.i, 1); renderApprovers(); }
            });

            // ── Scope: pratinjau jumlah penerima ──
            const scopeAll = document.getElementById('scope_all');
            const include = document.getElementById('scope-include');
            const reach = document.getElementById('sp-reach');
            const toggleAll = () => {
                include.classList.toggle('sp-off', scopeAll.checked);
                $(include).find('select').prop('disabled', scopeAll.checked).trigger('change.select2');
            };
            let pending = null;
            async function preview() {
                const fd = new FormData();
                if (scopeAll.checked) fd.append('scope_all', '1');
                form.querySelectorAll('select[name^="scope["], select[name^="exclude["]').forEach(sel => {
                    if (sel.disabled) return;
                    [...sel.selectedOptions].forEach(o => fd.append(sel.name, o.value));
                });
                const ctrl = new AbortController();
                pending?.abort(); pending = ctrl;
                document.getElementById('reach-count').textContent = '...';
                try {
                    const r = await fetch(@json(route('sop.scope-preview')), { method: 'POST', body: fd, signal: ctrl.signal,
                        headers: { 'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/json' }, credentials: 'same-origin' });
                    if (!r.ok) throw new Error(r.status);
                    const d = await r.json();
                    document.getElementById('reach-count').textContent = `${d.count.toLocaleString('id-ID')} karyawan aktif`;
                    document.getElementById('reach-sample').textContent = d.empty
                        ? 'Belum ada yang dipilih. Centang Semua karyawan aktif, atau pilih perusahaan, departemen, lokasi, jabatan, status, atau karyawan.'
                        : (d.count ? 'Antara lain ' + d.sample.join(', ') + (d.count > d.sample.length ? ', dan lainnya.' : '.') : 'Tidak ada karyawan aktif yang cocok. Periksa lagi kombinasi pilihannya.');
                    reach.classList.toggle('is-empty', !d.count);
                } catch (e) {
                    if (e.name === 'AbortError') return;
                    document.getElementById('reach-count').textContent = '-';
                    document.getElementById('reach-sample').textContent = 'Jumlah penerima tidak bisa dihitung sekarang. Scope tetap tersimpan.';
                }
            }
            let t = null;
            const schedule = () => { clearTimeout(t); t = setTimeout(preview, 300); };
            scopeAll.addEventListener('change', () => { toggleAll(); schedule(); });
            $(form).find('select[name^="scope["], select[name^="exclude["]').on('change', schedule);
            toggleAll(); preview();

            // ── Referensi luar ──
            const refs = document.getElementById('ext-refs');
            let refIndex = refs.children.length;
            document.getElementById('ref-add').addEventListener('click', () => {
                const i = refIndex++;
                refs.insertAdjacentHTML('beforeend', `<div class="sp-ref-row">
                    <label class="sr-only" for="ref-title-${i}">Judul referensi</label>
                    <input type="text" id="ref-title-${i}" name="external_refs[${i}][title]" maxlength="255" class="emp-input" style="max-width:none" placeholder="Judul aturan atau dokumen">
                    <label class="sr-only" for="ref-url-${i}">Tautan</label>
                    <input type="url" id="ref-url-${i}" name="external_refs[${i}][url]" maxlength="500" class="emp-input" style="max-width:none" placeholder="https:// (opsional)">
                    <button type="button" class="ba-icon" data-ref-del aria-label="Hapus referensi ini"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>`);
                document.getElementById(`ref-title-${i}`).focus();
            });
            refs.addEventListener('click', e => {
                const b = e.target.closest('[data-ref-del]');
                if (!b) return;
                const row = b.closest('.sp-ref-row');
                if (refs.children.length === 1) { row.querySelectorAll('input').forEach(i => i.value = ''); return; }
                row.remove();
            });

            // ── Simpan / ajukan ──
            form.addEventListener('submit', function(e) {
                const action = e.submitter?.dataset.action || 'save';
                if (window.tinymce) tinymce.triggerSave();
                const fail = (title, text, el) => { e.preventDefault(); el?.focus?.(); Swal.fire({ icon: 'error', title, text }); };
                if (!document.getElementById('title').value.trim()) return fail('Judul SOP belum diisi', '', document.getElementById('title'));
                const type = form.querySelector('input[name=content_type]:checked').value;
                if (type === 'editor' && bodyText().length > BODY_MAX) return fail('Isi SOP terlalu panjang', `Maksimal ${BODY_MAX.toLocaleString('id-ID')} karakter.`);
                const file = document.getElementById('content_file').files[0];
                if (file && file.size > 20 * 1024 * 1024) return fail('File SOP lebih dari 20 MB', 'Kecilkan file atau pisahkan lampirannya.');
                if (file && !/\.(pdf|docx)$/i.test(file.name)) return fail('File harus PDF atau .docx', 'File .doc lama: simpan ulang sebagai .docx di Word.');
                if (action !== 'submit') return;
                e.preventDefault();
                if (type === 'editor' && !bodyText()) return fail('Isi SOP masih kosong', 'Tulis isinya dulu sebelum diajukan.');
                if (type === 'file' && !file && !@json((bool) $version?->file_path)) return fail('File SOP belum dipilih', '', document.getElementById('content_file'));
                if (REV > 0 && !document.getElementById('change_summary').value.trim()) return fail('Tulis ringkasan perubahan', 'Karyawan akan membacanya untuk tahu apa yang berubah.', document.getElementById('change_summary'));
                if (!approvers.length) { $('.sp-person').select2('open'); return Swal.fire({ icon: 'error', title: 'Pilih minimal satu approver' }); }
                const chain = approvers.map((id, i) => `${i + 1}. ${esc(byId[id].name)}`).join('<br>');
                Swal.fire({
                    icon: 'question', title: 'Simpan dan ajukan SOP?',
                    html: `Disetujui berurutan oleh:<br>${chain}<br><br>Berlaku untuk: ${esc(document.getElementById('reach-count').textContent)}`,
                    showCancelButton: true, confirmButtonText: 'Ajukan', cancelButtonText: 'Periksa lagi', confirmButtonColor: '#4f46e5',
                }).then(r => {
                    if (!r.isConfirmed) return;
                    const hidden = document.createElement('input');
                    hidden.type = 'hidden'; hidden.name = 'action'; hidden.value = 'submit';
                    form.appendChild(hidden);
                    form.querySelectorAll('button[type=submit]').forEach(b => b.disabled = true);
                    HTMLFormElement.prototype.submit.call(form);
                });
            });

            renderApprovers();
        });
    </script>
@endpush
