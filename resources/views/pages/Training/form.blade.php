@extends('layouts.app')
@section('title', $training ? 'Ubah ' . $training->code : 'Buat training')
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    @include('pages.Documenttype._styles')
    @include('pages.BeritaAcara._list_styles')
    @include('pages.Sop._styles')
    @include('pages.Training._styles')
@endpush

@section('main')
    @php
        $req = '<span class="emp-req" aria-hidden="true">*</span>';
        $isEdit = (bool) $training;
        $published = $isEdit && $training->status === 'published';
        $scopes = $training?->scopes ?? collect();
        $pick = fn(string $type, bool $exclude) => old(($exclude ? 'exclude' : 'scope') . '.' . $type,
            $scopes->where('scope_type', $type)->where('is_exclude', $exclude)->map(fn($s) => $type === 'status_employee' ? $s->scope_value : $s->scope_id)->values()->all());
        $scopeAll = (bool) old('scope_all', $scopes->where('scope_type', 'all')->where('is_exclude', false)->isNotEmpty());
        $contentType = old('content_type', $training->content_type ?? 'editor');
        $scopeGroups = [
            'company'         => ['Perusahaan', $companies],
            'department'      => ['Departemen', $departments],
            'store'           => ['Lokasi', $stores],
            'position'        => ['Jabatan', $positions],
            'status_employee' => ['Status karyawan', collect($statuses)->mapWithKeys(fn($s) => [$s => $s])],
        ];
        $peopleOptions = collect($people)->mapWithKeys(fn($p) => [$p['id'] => $p['label']]);
        $questions = old('questions', $training ? $training->questions->map(fn($q) => [
            'id' => $q->id, 'question' => $q->question, 'options' => $q->options, 'correct' => $q->correct_index, 'explanation' => $q->explanation,
        ])->values()->all() : []);
        $links = old('links', []);
        $links = $links ?: [['title' => '', 'url' => '']];
        $removed = (array) old('remove_attachments', []);
        $kb = fn($b) => number_format(max(1, $b / 1024), 0, ',', '.') . ' KB';
    @endphp
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>Dokumen</li><li><a href="{{ route('training.index', ['tab' => 'all']) }}">Training</a></li><li aria-current="page">{{ $isEdit ? $training->code : 'Buat' }}</li></ol>
                    <h1 class="pr-title">{{ $isEdit ? 'Ubah training' : 'Buat training' }}</h1>
                    <p class="pr-lede">
                        @if ($published)
                            Training ini sedang berjalan untuk {{ number_format($summary['total'] ?? 0, 0, ',', '.') }} karyawan. Perubahan langsung terlihat oleh mereka.
                        @else
                            Simpan sebagai draf kapan saja. Karyawan baru menerima training setelah Anda menerbitkannya.
                        @endif
                    </p>
                </div>
                @if ($isEdit)
                    <div class="pr-actions"><a href="{{ route('training.show', $training->id) }}" class="pr-btn">Kembali ke laporan</a></div>
                @endif
            </header>

            @if ($errors->any())
                <div class="emp-errors" role="alert">
                    <strong>{{ session('warning') ?: 'Belum bisa disimpan.' }}</strong>
                    <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @elseif (session('success'))
                <p class="bl-notice is-ok" role="status">{{ session('success') }}</p>
            @endif

            <form id="tr-form" action="{{ $isEdit ? route('training.update', $training->id) : route('training.store') }}" method="POST" enctype="multipart/form-data" novalidate>
                @csrf
                @if ($isEdit) @method('PUT') @endif

                <div class="dt-layout">
                    <div>
                        <section class="pr-panel" aria-labelledby="h-id">
                            <div class="pr-panel-head"><div>
                                <h2 class="pr-panel-title" id="h-id">Identitas</h2>
                                <span class="pr-panel-sub">Tanda {!! $req !!} wajib diisi.</span>
                            </div></div>
                            <div class="emp-fields dt-fields-2">
                                <div class="emp-field dt-wide">
                                    <label for="title">Judul {!! $req !!}</label>
                                    <input type="text" id="title" name="title" maxlength="255" required class="emp-input @error('title') is-invalid @enderror" style="max-width:none"
                                        value="{{ old('title', $training?->title) }}" placeholder="Mis. Pelayanan pelanggan di kasir">
                                </div>
                                <div class="emp-field">
                                    <label for="category">Kategori</label>
                                    <input type="text" id="category" name="category" maxlength="100" list="tr-categories" class="emp-input" style="max-width:none"
                                        value="{{ old('category', $training?->category) }}" placeholder="Mis. Onboarding, K3, Produk">
                                    <datalist id="tr-categories">@foreach ($categories as $c)<option value="{{ $c }}">@endforeach</datalist>
                                    <span class="emp-help">Pilih yang sudah ada atau ketik kategori baru.</span>
                                </div>
                                <div class="emp-field">
                                    <label for="code">Nomor</label>
                                    <input type="text" id="code" class="emp-input" style="max-width:none" value="{{ $training->code ?? 'Otomatis (TRN-001 dan seterusnya)' }}" readonly>
                                </div>
                                <div class="emp-field dt-wide">
                                    <label for="summary">Ringkasan</label>
                                    <textarea id="summary" name="summary" rows="2" maxlength="2000" class="ba-textarea" style="min-height:64px"
                                        placeholder="Satu atau dua kalimat: apa yang dipelajari dan kenapa penting. Tampil di daftar training karyawan.">{{ old('summary', $training?->summary) }}</textarea>
                                </div>
                            </div>
                        </section>

                        <section class="pr-panel" aria-labelledby="h-isi">
                            <div class="pr-panel-head"><div>
                                <h2 class="pr-panel-title" id="h-isi">Materi {!! $req !!}</h2>
                                <span class="pr-panel-sub">Tulis langsung di editor, atau unggah dokumen yang sudah jadi.</span>
                            </div></div>
                            <div class="emp-fields">
                                <fieldset class="emp-field" style="border:0;margin:0;padding:0">
                                    <legend class="sr-only">Cara mengisi materi</legend>
                                    <div class="sp-seg">
                                        <label><input type="radio" name="content_type" value="editor" @checked($contentType === 'editor')><span><strong>Tulis di editor</strong><small>Judul, daftar, tabel, dan tautan.</small></span></label>
                                        <label><input type="radio" name="content_type" value="file" @checked($contentType === 'file')><span><strong>Unggah file</strong><small>PDF ditampilkan apa adanya; Word .docx diubah menjadi teks.</small></span></label>
                                    </div>
                                </fieldset>

                                <div class="emp-field" data-content="editor" @if ($contentType !== 'editor') hidden @endif>
                                    <label for="body">Isi materi</label>
                                    <textarea id="body" name="body" class="ba-textarea @error('body') is-invalid @enderror" aria-describedby="body-help"
                                        placeholder="Tujuan, langkah-langkah, contoh, dan hal yang sering keliru.">{{ old('body', $training?->content_type === 'editor' ? $training->bodyHtml() : '') }}</textarea>
                                    <span class="emp-help" id="body-help"><span id="body-count">0</span> dari {{ number_format(\App\Services\TrainingService::BODY_MAX_CHARS, 0, ',', '.') }} karakter. Gambar dan video: tambahkan sebagai lampiran di bawah.</span>
                                </div>

                                <div class="emp-field" data-content="file" @if ($contentType !== 'file') hidden @endif>
                                    <label for="content_file">File materi</label>
                                    @if ($training?->file_path)
                                        <p class="sp-current-file"><i class="fas {{ $training->isPdf() ? 'fa-file-pdf' : 'fa-file-word' }}" aria-hidden="true"></i> {{ $training->file_name }} ({{ $kb($training->file_size) }}). Pilih file baru untuk mengganti.</p>
                                    @endif
                                    <input type="file" id="content_file" name="content_file" accept=".pdf,.docx" class="emp-input @error('content_file') is-invalid @enderror" style="max-width:none;height:auto;padding:8px" aria-describedby="file-help">
                                    <span class="emp-help" id="file-help">PDF atau Word .docx, maksimal 15 MB. Slide PowerPoint: simpan sebagai PDF dulu, atau unggah .pptx sebagai lampiran.</span>
                                </div>
                            </div>
                        </section>

                        <section class="pr-panel" aria-labelledby="h-att">
                            <div class="pr-panel-head"><div>
                                <h2 class="pr-panel-title" id="h-att">Lampiran dan tautan</h2>
                                <span class="pr-panel-sub">Bahan pendukung: foto, PDF, Word, Excel, PowerPoint, video MP4, atau tautan video. Maksimal {{ \App\Services\TrainingService::MAX_ATTACHMENTS }}.</span>
                            </div></div>
                            <div class="emp-fields">
                                @if ($training && $training->attachments->isNotEmpty())
                                    <ul class="sp-att">
                                        @foreach ($training->attachments as $a)
                                            <li>
                                                <span><i class="fas {{ $a->icon }}" aria-hidden="true"></i> {{ $a->display_name }} @if ($a->size)<span class="emp-help" style="display:inline">({{ $kb($a->size) }})</span>@endif</span>
                                                <label><input type="checkbox" name="remove_attachments[]" value="{{ $a->id }}" @checked(in_array($a->id, $removed, true))> Hapus</label>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                                <div class="emp-field">
                                    <label for="attachments">Tambah file</label>
                                    <input type="file" id="attachments" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.docx,.xlsx,.pptx,.mp4" class="emp-input" style="max-width:none;height:auto;padding:8px" aria-describedby="att-help">
                                    <span class="emp-help" id="att-help">Setiap file maksimal 15 MB. Video yang lebih besar: unggah ke YouTube atau Google Drive, lalu tempel tautannya di bawah.</span>
                                </div>
                                <div class="emp-field">
                                    <span class="sp-scope-title" style="margin:0">Tautan</span>
                                    <div class="sp-refs" id="tr-links">
                                        @foreach ($links as $i => $l)
                                            <div class="sp-ref-row">
                                                <label class="sr-only" for="link-title-{{ $i }}">Judul tautan</label>
                                                <input type="text" id="link-title-{{ $i }}" name="links[{{ $i }}][title]" maxlength="255" class="emp-input" style="max-width:none" value="{{ $l['title'] ?? '' }}" placeholder="Judul, mis. Video cara membuka kasir">
                                                <label class="sr-only" for="link-url-{{ $i }}">Alamat tautan</label>
                                                <input type="url" id="link-url-{{ $i }}" name="links[{{ $i }}][url]" maxlength="500" class="emp-input" style="max-width:none" value="{{ $l['url'] ?? '' }}" placeholder="https://">
                                                <button type="button" class="ba-icon" data-link-del aria-label="Hapus tautan ini"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                                            </div>
                                        @endforeach
                                    </div>
                                    <div><button type="button" class="pr-btn pr-btn-sm" id="link-add"><i class="fas fa-plus" aria-hidden="true"></i> Tambah tautan</button></div>
                                </div>
                            </div>
                        </section>

                        <section class="pr-panel" aria-labelledby="h-quiz">
                            <div class="pr-panel-head"><div>
                                <h2 class="pr-panel-title" id="h-quiz">Kuis</h2>
                                <span class="pr-panel-sub">Opsional. Tanpa soal, karyawan menyelesaikan training dengan menyatakan sudah mempelajarinya. Tandai jawaban benar dengan bulatan di kiri pilihan.</span>
                            </div></div>
                            <div class="emp-fields">
                                <ol class="tr-qs" id="tr-qs"></ol>
                                <p class="emp-help" id="tr-qs-empty">Belum ada soal.</p>
                                <div><button type="button" class="pr-btn pr-btn-sm" id="q-add"><i class="fas fa-plus" aria-hidden="true"></i> Tambah soal</button></div>
                                <noscript><p class="emp-help">Pembuat kuis membutuhkan JavaScript.</p></noscript>
                                <div class="dt-fields-2" style="display:grid;gap:var(--pr-space-sm) var(--pr-space-md)" id="quiz-settings">
                                    <div class="emp-field">
                                        <label for="passing_score">Nilai lulus {!! $req !!}</label>
                                        <input type="number" id="passing_score" name="passing_score" min="1" max="100" class="emp-input" value="{{ old('passing_score', $training->passing_score ?? 70) }}" aria-describedby="pass-help">
                                        <span class="emp-help" id="pass-help">Dari 100. Mis. 70 artinya 7 dari 10 soal benar.</span>
                                    </div>
                                    <div class="emp-field">
                                        <label for="max_attempts">Kesempatan mengerjakan</label>
                                        <input type="number" id="max_attempts" name="max_attempts" min="1" max="20" class="emp-input" value="{{ old('max_attempts', $training?->max_attempts) }}" placeholder="Tidak dibatasi" aria-describedby="att-max-help">
                                        <span class="emp-help" id="att-max-help">Kalau habis, HR bisa memberi kesempatan lagi dari laporan.</span>
                                    </div>
                                    <label class="dt-check dt-wide">
                                        <input type="checkbox" name="shuffle" value="1" @checked(old('shuffle', $training->shuffle ?? false))>
                                        <span><strong>Acak urutan soal dan pilihan</strong><small>Setiap karyawan mendapat urutan berbeda.</small></span>
                                    </label>
                                </div>
                            </div>
                        </section>

                        <section class="pr-panel" aria-labelledby="h-scope">
                            <div class="pr-panel-head"><div>
                                <h2 class="pr-panel-title" id="h-scope">Wajib diikuti oleh {!! $req !!}</h2>
                                <span class="pr-panel-sub">Pilihan dalam satu kotak berarti salah satunya; antar kotak berarti semuanya harus cocok. Karyawan baru atau yang pindah ikut menerima setiap pagi.</span>
                            </div></div>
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
                                    <small id="reach-sample">Pilih siapa yang wajib mengikuti training ini.</small>
                                </div>
                                @error('scopes')<span class="emp-error">{{ $message }}</span>@enderror
                            </div>
                        </section>

                        <section class="pr-panel" aria-labelledby="h-time">
                            <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-time">Waktu</h2></div></div>
                            <div class="emp-fields dt-fields-2">
                                <div class="emp-field">
                                    <label for="due_days">Batas selesai</label>
                                    <input type="number" id="due_days" name="due_days" min="1" max="365" class="emp-input" value="{{ old('due_days', $training?->due_days ?? 14) }}" placeholder="Tanpa batas" aria-describedby="due-help">
                                    <span class="emp-help" id="due-help">Hari setelah karyawan menerima training. Pengingat dikirim sehari sebelumnya.</span>
                                </div>
                                <div class="emp-field">
                                    <label for="duration_minutes">Perkiraan lama belajar</label>
                                    <input type="number" id="duration_minutes" name="duration_minutes" min="1" max="600" class="emp-input" value="{{ old('duration_minutes', $training?->duration_minutes) }}" placeholder="Menit" aria-describedby="dur-help">
                                    <span class="emp-help" id="dur-help">Menit. Hanya informasi untuk karyawan.</span>
                                </div>
                                @if ($published)
                                    <label class="dt-check dt-wide">
                                        <input type="checkbox" name="retake" value="1" @checked(old('retake'))>
                                        <span><strong>Minta semua penerima mengulang</strong><small>Untuk perubahan materi yang penting. {{ number_format($summary['completed'] ?? 0, 0, ',', '.') }} karyawan yang sudah selesai harus mempelajari dan mengerjakan lagi, batasnya dihitung ulang dari hari ini, dan mereka mendapat notifikasi. Riwayat nilai lama tetap tersimpan.</small></span>
                                    </label>
                                @endif
                            </div>
                        </section>

                        <div class="pr-actions" style="justify-content:flex-end;margin-bottom:var(--pr-space-lg)">
                            <a href="{{ $isEdit ? route('training.show', $training->id) : route('training.index', ['tab' => 'all']) }}" class="pr-btn">Batal</a>
                            @if ($published)
                                <button type="submit" name="action" value="save" class="pr-btn pr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> Simpan perubahan</button>
                            @else
                                <button type="submit" name="action" value="save" class="pr-btn"><i class="fas fa-floppy-disk" aria-hidden="true"></i> Simpan draf</button>
                                <button type="submit" name="action" value="publish" class="pr-btn pr-btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> Simpan dan terbitkan</button>
                            @endif
                        </div>
                    </div>

                    <aside class="pr-panel">
                        <div class="pr-panel-head"><div><h2 class="pr-panel-title">Alurnya</h2></div></div>
                        <ul class="dt-rules">
                            <li>Simpan draf kapan saja. Draf belum terlihat oleh karyawan.</li>
                            <li>Saat diterbitkan, semua karyawan dalam scope menerima training dan notifikasi di aplikasi HRX.</li>
                            <li>Karyawan mempelajari materi di web atau aplikasi, lalu mengerjakan kuis. Lulus kalau nilainya mencapai nilai lulus.</li>
                            <li>Tanpa kuis, karyawan cukup menyatakan sudah mempelajari materinya.</li>
                            <li>Kunci jawaban baru ditampilkan setelah karyawan lulus.</li>
                            <li>Training yang sudah tidak dipakai diarsipkan; laporan nilainya tetap ada.</li>
                        </ul>
                    </aside>
                </div>
            </form>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="{{ asset('js/tinymce/tinymce.min.js') }}"></script>
    <script>
        $(function() {
            const form = document.getElementById('tr-form');
            const BODY_MAX = {{ \App\Services\TrainingService::BODY_MAX_CHARS }};
            const MAX_Q = {{ \App\Services\TrainingService::MAX_QUESTIONS }};
            const MIN_OPT = {{ \App\Models\TrainingQuestion::MIN_OPTIONS }}, MAX_OPT = {{ \App\Models\TrainingQuestion::MAX_OPTIONS }};
            const HAS_FILE = @json((bool) $training?->file_path);
            const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

            $('.sp-multi').each(function() { $(this).select2({ width: '100%', placeholder: this.dataset.placeholder, closeOnSelect: false, language: { noResults: () => 'Tidak ditemukan' } }); });

            // ── Materi: editor atau file ──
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
                    min_height: 320, max_height: 800, autoresize_bottom_margin: 16,
                    placeholder: body.getAttribute('placeholder'),
                    content_style: 'body { font-family: Nunito, Arial, sans-serif; font-size: 15px; line-height: 1.6; } table { border-collapse: collapse; } td, th { border: 1px solid #c9ccd6; padding: 4px 6px; }',
                    setup: ed => { ed.on('init input change keyup undo redo SetContent', updateCount); ed.on('change', () => ed.save()); },
                });
            }
            body.addEventListener('input', updateCount); updateCount();

            // ── Tautan ──
            const links = document.getElementById('tr-links');
            let linkIndex = links.children.length;
            document.getElementById('link-add').addEventListener('click', () => {
                const i = linkIndex++;
                links.insertAdjacentHTML('beforeend', `<div class="sp-ref-row">
                    <label class="sr-only" for="link-title-${i}">Judul tautan</label>
                    <input type="text" id="link-title-${i}" name="links[${i}][title]" maxlength="255" class="emp-input" style="max-width:none" placeholder="Judul, mis. Video cara membuka kasir">
                    <label class="sr-only" for="link-url-${i}">Alamat tautan</label>
                    <input type="url" id="link-url-${i}" name="links[${i}][url]" maxlength="500" class="emp-input" style="max-width:none" placeholder="https://">
                    <button type="button" class="ba-icon" data-link-del aria-label="Hapus tautan ini"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>`);
                document.getElementById(`link-title-${i}`).focus();
            });
            links.addEventListener('click', e => {
                const b = e.target.closest('[data-link-del]');
                if (!b) return;
                const row = b.closest('.sp-ref-row');
                if (links.children.length === 1) { row.querySelectorAll('input').forEach(i => i.value = ''); return; }
                row.remove();
            });

            // ── Pembuat kuis ──
            let qs = @json(array_values($questions)).map(q => ({
                id: q.id || '', question: q.question || '', explanation: q.explanation || '',
                options: (q.options && q.options.length ? q.options : ['', '']).map(String), correct: q.correct === undefined || q.correct === null || q.correct === '' ? null : +q.correct,
            }));
            const list = document.getElementById('tr-qs');
            function render(focus) {
                list.innerHTML = qs.map((q, n) => `<li class="tr-q" data-q="${n}">
                    <div class="tr-q-head"><strong>Soal ${n + 1}</strong>
                        <span>
                            <button type="button" class="ba-icon" data-q-move="-1" ${n === 0 ? 'disabled' : ''} aria-label="Naikkan soal ${n + 1}"><i class="fas fa-arrow-up" aria-hidden="true"></i></button>
                            <button type="button" class="ba-icon" data-q-move="1" ${n === qs.length - 1 ? 'disabled' : ''} aria-label="Turunkan soal ${n + 1}"><i class="fas fa-arrow-down" aria-hidden="true"></i></button>
                            <button type="button" class="ba-icon" data-q-del aria-label="Hapus soal ${n + 1}"><i class="fas fa-trash" aria-hidden="true"></i></button>
                        </span></div>
                    <input type="hidden" name="questions[${n}][id]" value="${esc(q.id)}">
                    <label class="sr-only" for="q-${n}">Pertanyaan soal ${n + 1}</label>
                    <textarea id="q-${n}" name="questions[${n}][question]" rows="2" maxlength="1000" class="ba-textarea" style="min-height:56px" data-f="question" placeholder="Tulis pertanyaannya">${esc(q.question)}</textarea>
                    <fieldset style="border:0;margin:0;padding:0;min-width:0"><legend class="emp-help">Pilihan jawaban. Bulatan hijau = jawaban benar.</legend>
                    <ol class="tr-opts">${q.options.map((o, i) => `<li class="tr-opt">
                        <input type="radio" name="questions[${n}][correct]" value="${i}" ${q.correct === i ? 'checked' : ''} aria-label="Jawaban benar: pilihan ${i + 1}" data-correct="${i}">
                        <input type="text" name="questions[${n}][options][]" maxlength="300" class="emp-input" style="max-width:none" value="${esc(o)}" placeholder="Pilihan ${String.fromCharCode(65 + i)}" data-opt="${i}" aria-label="Pilihan ${i + 1} soal ${n + 1}">
                        <button type="button" class="ba-icon" data-opt-del="${i}" ${q.options.length <= MIN_OPT ? 'disabled' : ''} aria-label="Hapus pilihan ${i + 1}"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    </li>`).join('')}</ol></fieldset>
                    <div class="tr-q-foot"><button type="button" class="pr-btn pr-btn-sm" data-opt-add ${q.options.length >= MAX_OPT ? 'disabled' : ''}><i class="fas fa-plus" aria-hidden="true"></i> Pilihan</button></div>
                    <label class="sr-only" for="qe-${n}">Pembahasan soal ${n + 1}</label>
                    <input type="text" id="qe-${n}" name="questions[${n}][explanation]" maxlength="1000" class="emp-input" style="max-width:none" value="${esc(q.explanation)}" placeholder="Pembahasan (opsional), tampil setelah karyawan lulus" data-f="explanation">
                </li>`).join('');
                document.getElementById('tr-qs-empty').hidden = qs.length > 0;
                document.getElementById('q-add').disabled = qs.length >= MAX_Q;
                if (focus) list.querySelector(focus)?.focus();
            }
            list.addEventListener('input', e => {
                const li = e.target.closest('[data-q]'); if (!li) return;
                const q = qs[+li.dataset.q];
                if (e.target.dataset.f) q[e.target.dataset.f] = e.target.value;
                if (e.target.dataset.opt !== undefined) q.options[+e.target.dataset.opt] = e.target.value;
            });
            list.addEventListener('change', e => {
                const li = e.target.closest('[data-q]'); if (!li) return;
                if (e.target.dataset.correct !== undefined) qs[+li.dataset.q].correct = +e.target.dataset.correct;
            });
            list.addEventListener('click', e => {
                const li = e.target.closest('[data-q]'); if (!li) return;
                const n = +li.dataset.q, q = qs[n];
                const mv = e.target.closest('[data-q-move]');
                if (mv) { const j = n + +mv.dataset.qMove; [qs[n], qs[j]] = [qs[j], qs[n]]; return render(`[data-q="${j}"] [data-q-move="${mv.dataset.qMove}"]:not(:disabled)`); }
                if (e.target.closest('[data-q-del]')) {
                    if (q.question.trim() && !confirm(`Hapus soal ${n + 1}?`)) return;
                    qs.splice(n, 1); return render('#q-add');
                }
                const od = e.target.closest('[data-opt-del]');
                if (od) {
                    const i = +od.dataset.optDel;
                    q.options.splice(i, 1);
                    if (q.correct === i) q.correct = null; else if (q.correct > i) q.correct--;
                    return render(`[data-q="${n}"] [data-opt="${Math.max(0, i - 1)}"]`);
                }
                if (e.target.closest('[data-opt-add]')) { q.options.push(''); return render(`[data-q="${n}"] [data-opt="${q.options.length - 1}"]`); }
            });
            document.getElementById('q-add').addEventListener('click', () => {
                qs.push({ id: '', question: '', explanation: '', options: ['', '', '', ''], correct: null });
                render(`#q-${qs.length - 1}`);
            });
            render();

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
                    const r = await fetch(@json(route('training.scope-preview')), { method: 'POST', body: fd, signal: ctrl.signal,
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

            // ── Simpan / terbitkan ──
            form.addEventListener('submit', function(e) {
                const action = e.submitter?.value || 'save';
                if (window.tinymce) tinymce.triggerSave();
                const fail = (title, text, el) => { e.preventDefault(); el?.focus?.(); Swal.fire({ icon: 'error', title, text }); };
                if (!document.getElementById('title').value.trim()) return fail('Judul training belum diisi', '', document.getElementById('title'));
                const type = form.querySelector('input[name=content_type]:checked').value;
                if (type === 'editor' && bodyText().length > BODY_MAX) return fail('Materi terlalu panjang', `Maksimal ${BODY_MAX.toLocaleString('id-ID')} karakter. Pindahkan sebagian ke lampiran.`);
                const file = document.getElementById('content_file').files[0];
                if (type === 'file' && file && file.size > 15 * 1024 * 1024) return fail('File materi lebih dari 15 MB', 'Kecilkan file, atau pisahkan menjadi beberapa lampiran.');
                if (type === 'file' && file && !/\.(pdf|docx)$/i.test(file.name)) return fail('File materi harus PDF atau .docx', '');
                if (type === 'file' && !file && !HAS_FILE) return fail('File materi belum dipilih', '', document.getElementById('content_file'));
                const big = [...document.getElementById('attachments').files].find(f => f.size > 15 * 1024 * 1024);
                if (big) return fail('Lampiran lebih dari 15 MB', `${big.name}. Unggah video besar ke YouTube atau Google Drive lalu tempel tautannya.`);
                for (let n = 0; n < qs.length; n++) {
                    const q = qs[n];
                    if (!q.question.trim()) return fail(`Soal ${n + 1} belum ada pertanyaannya`, '', document.getElementById(`q-${n}`));
                    if (q.options.some(o => !o.trim())) return fail(`Soal ${n + 1}: ada pilihan yang kosong`, 'Isi atau hapus pilihan tersebut.', list.querySelector(`[data-q="${n}"] [data-opt="${q.options.findIndex(o => !o.trim())}"]`));
                    if (q.correct === null || q.correct >= q.options.length) return fail(`Soal ${n + 1}: tandai jawaban yang benar`, 'Klik bulatan di kiri pilihan yang benar.', list.querySelector(`[data-q="${n}"] [data-correct]`));
                }
                const retake = form.querySelector('input[name=retake]');
                if (action === 'publish' || retake?.checked) {
                    e.preventDefault();
                    const quiz = qs.length ? `${qs.length} soal, nilai lulus ${document.getElementById('passing_score').value}` : 'tanpa kuis (konfirmasi sudah mempelajari)';
                    Swal.fire({
                        icon: 'question',
                        title: action === 'publish' ? 'Terbitkan training ini?' : 'Minta semua penerima mengulang?',
                        html: action === 'publish'
                            ? `Dikirim ke: ${esc(document.getElementById('reach-count').textContent)}<br>Kuis: ${esc(quiz)}<br><br>Mereka langsung mendapat notifikasi di aplikasi HRX.`
                            : 'Semua yang sudah selesai harus mempelajari dan mengerjakan lagi, dan mendapat notifikasi.',
                        showCancelButton: true, confirmButtonText: action === 'publish' ? 'Terbitkan' : 'Ya, simpan', cancelButtonText: 'Periksa lagi', confirmButtonColor: '#4f46e5',
                    }).then(r => {
                        if (!r.isConfirmed) return;
                        const hidden = Object.assign(document.createElement('input'), { type: 'hidden', name: 'action', value: action });
                        form.appendChild(hidden);
                        form.querySelectorAll('button[type=submit]').forEach(b => b.disabled = true);
                        HTMLFormElement.prototype.submit.call(form);
                    });
                    return;
                }
                setTimeout(() => form.querySelectorAll('button[type=submit]').forEach(b => b.disabled = true));
            });
        });
    </script>
@endpush
