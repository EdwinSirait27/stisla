@extends('layouts.app')
@section('title', $training->title)
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    @include('pages.Documenttype._styles')
    @include('pages.BeritaAcara._list_styles')
    @include('pages.Sop._styles')
    @include('pages.Training._styles')
@endpush

@section('main')
    @php
        $day = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('j F Y') : '-';
        $dt = fn($d) => $d ? \Carbon\Carbon::parse($d)->timezone(config('app.timezone'))->locale('id')->translatedFormat('j M Y, H:i') : '-';
        $hasQuiz = $training->questions->isNotEmpty();
        $state = $row?->state;
        $done = (bool) $row?->completed_at;
        $out = $row && $row->outOfAttempts($training);
        $kb = fn($b) => number_format(max(1, $b / 1024), 0, ',', '.') . ' KB';
    @endphp
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>Dokumen</li><li><a href="{{ route('training.index') }}">Training</a></li><li aria-current="page">{{ $training->code }}</li></ol>
                    <h1 class="pr-title">{{ $training->title }}</h1>
                    <p class="pr-lede">
                        @if ($row)<span class="tr-st is-{{ $state }}">{{ \App\Models\TrainingAssignment::STATE_LABELS[$state] }}</span>@endif
                        <span class="sp-code">{{ $training->code }}</span>{{ $training->category ? ', ' . $training->category : '' }}{{ $training->duration_minutes ? '. Sekitar ' . $training->duration_minutes . ' menit' : '' }}.
                        @if ($row && !$done && $row->due_at) Selesaikan paling lambat {{ $day($row->due_at) }}. @endif
                    </p>
                </div>
                @if ($manage)
                    <div class="pr-actions"><a href="{{ route('training.show', $training->id) }}" class="pr-btn"><i class="fas fa-chart-simple" aria-hidden="true"></i> Laporan</a></div>
                @endif
            </header>

            @if (session('success'))<p class="bl-notice is-ok" role="status">{{ session('success') }}</p>@endif
            @if (session('warning'))<p class="bl-notice is-warn" role="status">{{ session('warning') }}</p>@endif
            @if ($errors->any())<p class="bl-notice is-warn" role="alert">{{ $errors->first() }}</p>@endif
            @if ($preview)
                <p class="bl-notice is-warn" role="status">Pratinjau: training ini {{ $training->status === 'published' ? 'tidak ditujukan kepada Anda' : 'berstatus ' . mb_strtolower($training->status_label) }}, jadi kuis tidak bisa dikerjakan dari sini.</p>
            @endif

            @if ($row)
                <ol class="tr-steps" aria-label="Langkah">
                    <li class="is-done"><i class="fas fa-check" aria-hidden="true"></i> Buka materi</li>
                    <li class="{{ $done ? 'is-done' : 'is-now' }}">@if ($done)<i class="fas fa-check" aria-hidden="true"></i>@endif {{ $hasQuiz ? 'Kerjakan kuis' : 'Nyatakan sudah mempelajari' }}</li>
                    <li class="{{ $done ? 'is-done' : '' }}">@if ($done)<i class="fas fa-check" aria-hidden="true"></i>@endif Selesai</li>
                </ol>
            @endif

            <div class="sp-reader">
                <div>
                    <article class="pr-panel sp-paper" aria-labelledby="doc-title">
                        <header class="sp-doc-head">
                            <span class="sp-code">{{ $training->code }}</span>
                            <h2 id="doc-title">{{ $training->title }}</h2>
                            @if ($training->summary)<p style="margin:var(--pr-space-xs) 0 0;color:var(--pr-ink-2)">{{ $training->summary }}</p>@endif
                        </header>

                        @if ($training->isPdf())
                            <div class="sp-pdf" data-src="{{ route('training.file', $training->id) }}">
                                <div class="sp-pdf-skel" aria-hidden="true"></div>
                                <p class="sp-pdf-msg" role="status">Memuat PDF</p>
                            </div>
                            <noscript><p><a href="{{ route('training.file', $training->id) }}" target="_blank" rel="noopener">Buka file materi (PDF)</a></p></noscript>
                        @elseif ($training->hasReadableBody())
                            @if ($training->content_type === 'file')
                                <p class="emp-help" style="max-width:var(--sp-measure);margin:0 auto var(--pr-space-md)">Dikonversi dari file Word {{ $training->file_name }}. Gambar dan tata letak khusus tidak ikut tampil.</p>
                            @endif
                            <div class="sp-doc ba-rich">{!! $training->bodyHtml() !!}</div>
                        @else
                            <p class="emp-help" style="max-width:var(--sp-measure);margin:0 auto">Materi ada di lampiran.</p>
                        @endif

                        @php $media = $training->attachments->filter(fn($a) => in_array($a->view_kind, ['image', 'video'], true)); @endphp
                        @if ($media->isNotEmpty())
                            <div class="sp-att-view" style="max-width:var(--sp-measure);margin:var(--pr-space-lg) auto 0;padding:0">
                                @foreach ($media as $a)
                                    <figure style="margin:0">
                                        @if ($a->view_kind === 'image')
                                            <img src="{{ route('training.attachment', [$training->id, $a->id]) }}" alt="{{ $a->display_name }}" loading="lazy">
                                        @else
                                            <video class="tr-video" controls preload="metadata" src="{{ route('training.attachment', [$training->id, $a->id]) }}"></video>
                                        @endif
                                        <figcaption class="emp-help">{{ $a->display_name }}</figcaption>
                                    </figure>
                                @endforeach
                            </div>
                        @endif
                    </article>

                    @if ($row && $done)
                        <div class="sp-ackbar is-done" role="status">
                            <p><i class="fas fa-circle-check" aria-hidden="true" style="color:var(--pr-success)"></i>
                                Selesai {{ $dt($row->completed_at) }}{{ $row->best_score !== null ? ' dengan nilai ' . $row->best_score : '' }}. Materi tetap bisa dibuka kapan saja.</p>
                        </div>
                    @elseif ($row && !$hasQuiz)
                        <form method="POST" action="{{ route('training.complete', $training->id) }}" class="sp-ackbar">
                            @csrf
                            <label><input type="checkbox" name="agree" value="1" required> <span>Saya sudah mempelajari materi ini dan akan menerapkannya dalam pekerjaan.</span></label>
                            <button type="submit" class="pr-btn pr-btn-primary"><i class="fas fa-check" aria-hidden="true"></i> Selesai</button>
                        </form>
                    @endif

                    @if ($last)
                        <section class="pr-panel" aria-labelledby="h-result" style="margin-top:var(--pr-space-lg)">
                            <div class="tr-result {{ $last->passed ? 'is-pass' : '' }}">
                                <span class="tr-score">{{ $last->score }}</span>
                                <div>
                                    <h2 class="pr-panel-title" id="h-result">{{ $last->passed ? 'Lulus' : 'Belum lulus' }}</h2>
                                    <p>{{ $last->correct }} dari {{ $last->total }} jawaban benar. Nilai lulus {{ $training->passing_score }}.
                                        {{ $last->passed ? 'Pembahasan setiap soal ada di bawah.' : 'Jawaban yang salah ditandai; kunci jawaban baru ditampilkan setelah Anda lulus.' }}</p>
                                </div>
                            </div>
                            <ol class="tr-review">
                                @foreach ($review as $r)
                                    <li class="{{ $r['correct'] ? 'is-ok' : '' }}">
                                        <strong>{{ $r['no'] }}. {{ $r['question'] }}</strong>
                                        <small>Jawaban Anda: {{ $r['chosen'] ?? 'tidak dijawab' }} ({{ $r['correct'] ? 'benar' : 'salah' }})</small>
                                        @if ($r['answer'] && !$r['correct'])<small>Jawaban benar: {{ $r['answer'] }}</small>@endif
                                        @if ($r['explanation'])<small>{{ $r['explanation'] }}</small>@endif
                                    </li>
                                @endforeach
                            </ol>
                        </section>
                    @endif

                    @if ($row && $hasQuiz && !$done)
                        <section class="pr-panel" aria-labelledby="h-quiz" style="margin-top:var(--pr-space-lg)">
                            <div class="pr-panel-head"><div>
                                <h2 class="pr-panel-title" id="h-quiz">Kuis</h2>
                                <span class="pr-panel-sub">
                                    {{ $training->questions->count() }} soal, nilai lulus {{ $training->passing_score }}.
                                    @if ($training->max_attempts) Kesempatan {{ max(0, $training->max_attempts - $row->attempts) }} dari {{ $training->max_attempts }} kali. @else Boleh diulang sampai lulus. @endif
                                </span>
                            </div></div>
                            @if ($out)
                                <div class="bl-empty"><p>Kesempatan mengerjakan sudah habis dengan nilai terbaik {{ $row->best_score }}. Hubungi HR untuk diberi kesempatan lagi.</p></div>
                            @else
                                <form method="POST" action="{{ route('training.quiz', $training->id) }}" id="quiz-form">
                                    @csrf
                                    <ol class="tr-quiz">
                                        @foreach ($quiz as $q)
                                            <li>
                                                <fieldset>
                                                    <legend>{{ $q['no'] }}. {{ $q['question'] }}</legend>
                                                    @foreach ($q['options'] as $o)
                                                        <label class="tr-choice"><input type="radio" name="answers[{{ $q['id'] }}]" value="{{ $o['i'] }}"> <span>{{ $o['text'] }}</span></label>
                                                    @endforeach
                                                </fieldset>
                                            </li>
                                        @endforeach
                                    </ol>
                                    <div class="pr-actions" style="justify-content:space-between;align-items:center;padding:0 var(--pr-space-lg) var(--pr-space-md)">
                                        <span class="emp-help" id="quiz-left" aria-live="polite"></span>
                                        <button type="submit" class="pr-btn pr-btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> Kirim jawaban</button>
                                    </div>
                                </form>
                            @endif
                        </section>
                    @endif
                </div>

                <aside>
                    @php $files = $training->attachments->reject(fn($a) => in_array($a->view_kind, ['image', 'video'], true)); @endphp
                    @if ($files->isNotEmpty())
                        <section class="pr-panel" aria-labelledby="h-files">
                            <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-files">Lampiran</h2><span class="pr-panel-sub">Bagian dari materi. Dibuka di tab baru.</span></div></div>
                            <ul class="tr-files">
                                @foreach ($files as $a)
                                    <li><a href="{{ $a->isLink() ? $a->url : route('training.attachment', [$training->id, $a->id]) }}" target="_blank" rel="noopener">
                                        <i class="fas {{ $a->icon }}" aria-hidden="true"></i><span>{{ $a->display_name }}</span><small>{{ $a->isLink() ? 'Tautan' : $kb($a->size) }}</small>
                                    </a></li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    <section class="pr-panel" aria-labelledby="h-how">
                        <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-how">Cara menyelesaikan</h2></div></div>
                        <ul class="dt-rules">
                            <li>Pelajari materi dan lampirannya sampai habis.</li>
                            @if ($hasQuiz)
                                <li>Kerjakan kuis di bawah materi. Lulus kalau nilai Anda {{ $training->passing_score }} atau lebih.</li>
                                <li>{{ $training->max_attempts ? 'Anda punya ' . $training->max_attempts . ' kesempatan.' : 'Kalau belum lulus, pelajari lagi lalu coba lagi.' }} Kunci jawaban ditampilkan setelah lulus.</li>
                            @else
                                <li>Centang pernyataan di bawah materi lalu tekan Selesai.</li>
                            @endif
                            <li>Bisa juga dari aplikasi HRX di HP, menu Training di Beranda.</li>
                        </ul>
                    </section>

                    @if ($attempts->isNotEmpty())
                        <section class="pr-panel" aria-labelledby="h-att">
                            <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-att">Percobaan Anda</h2></div></div>
                            <ul class="dt-rules">
                                @foreach ($attempts as $a)
                                    <li>Nilai {{ $a->score }}, {{ $a->passed ? 'lulus' : 'belum lulus' }}<br><small class="emp-help">{{ $dt($a->created_at) }}{{ $a->revision_no !== $training->revision_no ? ', materi versi lama' : '' }}</small></li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                </aside>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    @if ($training->isPdf())
        <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    @endif
    <script>
        (function() {
            // ── PDF materi ──
            const box = document.querySelector('.sp-pdf[data-src]');
            if (box) (async function() {
                const msg = box.querySelector('.sp-pdf-msg');
                const fail = text => { box.querySelector('.sp-pdf-skel')?.remove(); msg.textContent = text; msg.classList.add('is-error'); };
                if (!window.pdfjsLib) return fail('Pembaca PDF tidak termuat. Periksa koneksi internet lalu muat ulang halaman.');
                pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
                try {
                    const pdf = await pdfjsLib.getDocument({ url: box.dataset.src, withCredentials: true, isEvalSupported: false }).promise;
                    box.querySelector('.sp-pdf-skel')?.remove();
                    const width = Math.min(box.clientWidth || 720, 900), dpr = Math.min(window.devicePixelRatio || 1, 2);
                    for (let n = 1; n <= pdf.numPages; n++) {
                        const page = await pdf.getPage(n);
                        const vp = page.getViewport({ scale: width / page.getViewport({ scale: 1 }).width * dpr });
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
                    fail('PDF tidak bisa dimuat. Muat ulang halaman; kalau masih gagal, hubungi HR.');
                }
            })();

            // ── Kuis: hitung soal yang belum dijawab ──
            const form = document.getElementById('quiz-form');
            if (!form) return;
            const total = form.querySelectorAll('fieldset').length;
            const left = () => total - new Set([...form.querySelectorAll('input[type=radio]:checked')].map(i => i.name)).size;
            const show = () => { const n = left(); document.getElementById('quiz-left').textContent = n ? `${n} dari ${total} soal belum dijawab` : 'Semua soal sudah dijawab'; };
            form.addEventListener('change', show); show();
            form.addEventListener('submit', e => {
                if (form.dataset.ok) return;
                e.preventDefault();
                const n = left();
                Swal.fire({ icon: 'question', title: 'Kirim jawaban?', text: n ? `${n} soal belum dijawab dan akan dihitung salah.` : 'Jawaban tidak bisa diubah setelah dikirim.',
                    showCancelButton: true, confirmButtonText: 'Kirim', cancelButtonText: 'Periksa lagi', confirmButtonColor: '#4f46e5' })
                    .then(r => { if (r.isConfirmed) { form.dataset.ok = '1'; form.querySelector('button[type=submit]').disabled = true; HTMLFormElement.prototype.submit.call(form); } });
            });
        })();
    </script>
@endpush
