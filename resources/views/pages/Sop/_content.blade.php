{{--
    Isi satu versi SOP di dalam area terproteksi.
    - Editor / Word: HTML yang sudah disaring (RichText). Word dikonversi saat diunggah.
    - PDF: digambar ke canvas dengan PDF.js (tanpa toolbar unduh / cetak bawaan browser, tanpa lapisan teks).
    Variabel: $version, $attachments (bool, default true)
--}}
@php $showAttachments = $attachments ?? true; @endphp

@if ($version->isPdf())
    <div class="sp-pdf sp-protect" data-src="{{ route('sop.file', $version->id) }}">
        <div class="sp-pdf-skel" aria-hidden="true"></div>
        <p class="sp-pdf-msg" role="status">Memuat PDF</p>
    </div>
@elseif ($version->hasReadableBody())
    @if ($version->content_type === 'file')
        <p class="emp-help" style="max-width:var(--sp-measure);margin:0 auto var(--pr-space-md)">Dikonversi dari file Word {{ $version->file_name }}. Gambar dan tata letak khusus dari Word tidak ikut tampil.</p>
    @endif
    <div class="sp-doc ba-rich sp-protect">{!! $version->bodyHtml() !!}</div>
@else
    <p class="emp-help" style="max-width:var(--sp-measure);margin:0 auto">Isi SOP belum ditulis.</p>
@endif

@if ($showAttachments && $version->attachments->isNotEmpty())
    <section aria-labelledby="h-att-{{ $version->id }}" style="max-width:var(--sp-measure);margin:var(--pr-space-lg) auto 0">
        <h3 class="sp-scope-title" id="h-att-{{ $version->id }}">Lampiran</h3>
        <div class="sp-att-view sp-protect" style="padding:0">
            @foreach ($version->attachments as $a)
                <details @if ($loop->first && $a->isImage()) open @endif>
                    <summary>{{ $a->title ?: $a->original_name }} <span class="emp-help" style="display:inline">({{ number_format(max(1, $a->size / 1024), 0, ',', '.') }} KB)</span></summary>
                    @if ($a->isImage())
                        <img alt="{{ $a->title ?: $a->original_name }}" data-sop-src="{{ route('sop.attachment', [$version->id, $a->id]) }}">
                    @else
                        <div class="sp-pdf" data-src="{{ route('sop.attachment', [$version->id, $a->id]) }}">
                            <div class="sp-pdf-skel" aria-hidden="true"></div>
                            <p class="sp-pdf-msg" role="status">Buka untuk memuat PDF</p>
                        </div>
                    @endif
                </details>
            @endforeach
        </div>
    </section>
@endif

@once
    @push('scripts')
        <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
        <script>
            (function() {
                const HEADERS = { 'X-SOP-Viewer': '1' };
                const fail = (box, text) => {
                    box.querySelector('.sp-pdf-skel')?.remove();
                    const msg = box.querySelector('.sp-pdf-msg');
                    msg.textContent = text;
                    msg.classList.add('is-error');
                };
                async function render(box) {
                    if (box.dataset.loaded) return;
                    box.dataset.loaded = '1';
                    const msg = box.querySelector('.sp-pdf-msg');
                    if (!window.pdfjsLib) return fail(box, 'Pembaca PDF tidak termuat. Periksa koneksi internet lalu muat ulang halaman.');
                    pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
                    msg.textContent = 'Memuat PDF';
                    try {
                        const pdf = await pdfjsLib.getDocument({ url: box.dataset.src, httpHeaders: HEADERS, withCredentials: true, isEvalSupported: false }).promise;
                        box.querySelector('.sp-pdf-skel')?.remove();
                        const width = Math.min(box.clientWidth || 720, 900);
                        const dpr = Math.min(window.devicePixelRatio || 1, 2);
                        for (let n = 1; n <= pdf.numPages; n++) {
                            const page = await pdf.getPage(n);
                            const scale = width / page.getViewport({ scale: 1 }).width;
                            const vp = page.getViewport({ scale: scale * dpr });
                            const canvas = document.createElement('canvas');
                            canvas.width = vp.width; canvas.height = vp.height;
                            canvas.style.width = Math.floor(vp.width / dpr) + 'px';
                            canvas.setAttribute('role', 'img');
                            canvas.setAttribute('aria-label', `Halaman ${n} dari ${pdf.numPages}`);
                            box.insertBefore(canvas, msg);
                            await page.render({ canvasContext: canvas.getContext('2d'), viewport: vp }).promise;
                        }
                        msg.textContent = `${pdf.numPages} halaman`;
                    } catch (e) {
                        fail(box, 'PDF tidak bisa dimuat. Muat ulang halaman; kalau masih gagal, hubungi HR.');
                    }
                }
                document.querySelectorAll('.sp-pdf[data-src]').forEach(box => {
                    const d = box.closest('details');
                    if (d) d.addEventListener('toggle', () => { if (d.open) render(box); });
                    else render(box);
                });
                // Gambar lampiran diambil lewat fetch (dengan header pembaca), bukan tautan langsung
                document.querySelectorAll('img[data-sop-src]').forEach(async img => {
                    try {
                        const r = await fetch(img.dataset.sopSrc, { headers: HEADERS, credentials: 'same-origin' });
                        if (!r.ok) throw new Error(r.status);
                        img.src = URL.createObjectURL(await r.blob());
                    } catch (e) {
                        img.replaceWith(Object.assign(document.createElement('p'), { className: 'sp-pdf-msg is-error', textContent: 'Gambar tidak bisa dimuat.' }));
                    }
                });
            })();
        </script>
    @endpush
@endonce
