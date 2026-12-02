@extends('layouts.app')
@section('title', $sop->code . ' ' . $sop->title)
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    @include('pages.Documenttype._styles')
    @include('pages.BeritaAcara._list_styles')
    @include('pages.Sop._styles')
@endpush

@section('main')
    @include('pages.Sop._protect', ['guardVersion' => $version])
    @php
        $day = fn($d) => $d ? $d->locale('id')->translatedFormat('j F Y') : '-';
        $state = $row?->state;
        $canAck = !$mobileOnly && $row && $isCurrent && !$row->acknowledged_at;
    @endphp
    <div class="main-content pr sp-guarded">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>Dokumen</li><li><a href="{{ route('sop.index') }}">SOP</a></li><li aria-current="page">{{ $sop->code }}</li></ol>
                    <h1 class="pr-title">{{ $sop->title }}</h1>
                    <p class="pr-lede">
                        @if ($row)<span class="sp-st is-{{ $state }}">{{ \App\Models\SopDistribution::STATE_LABELS[$state] }}</span>@endif
                        <span class="sp-code">{{ $sop->code }}</span> {{ $version->revision_label }}, berlaku mulai {{ $day($version->effective_date) }}.
                        @if ($row && !$row->acknowledged_at && $row->due_at) Konfirmasi paling lambat {{ $day($row->due_at) }}. @endif
                    </p>
                </div>
                <div class="pr-actions">
                    @if ($canDownload)
                        {{-- Permission DownloadSop (atau ManageSop); unduhan tercatat di riwayat SOP --}}
                        <a href="{{ route('sop.download', $version->id) }}" class="pr-btn" title="{{ $version->isPdf() ? 'Unduh file PDF SOP ini' : 'PDF salinan terkendali dengan nama Anda di setiap halaman' }}">
                            <i class="fas fa-download" aria-hidden="true"></i> Unduh PDF
                        </a>
                    @endif
                    @if ($canManageSop)
                        <a href="{{ route('sop.show', [$sop->id, 'versi' => $version->id]) }}" class="pr-btn"><i class="fas fa-sliders" aria-hidden="true"></i> Kelola SOP</a>
                    @endif
                </div>
            </header>

            @if (session('success'))<p class="bl-notice is-ok" role="status">{{ session('success') }}</p>@endif
            @if ($errors->any())<p class="bl-notice is-warn" role="alert">{{ $errors->first() }}</p>@endif
            @if (!$isCurrent)
                <p class="bl-notice is-warn" role="status">Ini bukan versi yang berlaku ({{ mb_strtolower($version->status_label) }}). Hanya untuk arsip dan peninjauan.</p>
            @endif

            <div class="sp-reader">
                <div>
                    <article class="pr-panel sp-paper" aria-labelledby="doc-title">
                        <header class="sp-doc-head">
                            <span class="sp-code">{{ $sop->code }} {{ $version->revision_label }}</span>
                            <h2 id="doc-title">{{ $sop->title }}</h2>
                            <dl class="ba-facts" style="margin:var(--pr-space-md) 0 0">
                                <div><dt>Berlaku mulai</dt><dd>{{ $day($version->effective_date) }}</dd></div>
                                <div><dt>Pemilik</dt><dd>{{ $sop->ownerDepartment?->department_name ?? '-' }}{{ $sop->owner ? ', ' . $sop->owner->employee_name : '' }}</dd></div>
                                <div><dt>Kategori</dt><dd>{{ $sop->category?->name ?? '-' }}</dd></div>
                            </dl>
                        </header>

                        @if ($mobileOnly)
                            <div class="sp-mobile-only" role="status">
                                <i class="fas fa-mobile-screen" aria-hidden="true"></i>
                                <div>
                                    <h3>Baca SOP ini di aplikasi HRX</h3>
                                    <p>Isi SOP hanya bisa dibuka di aplikasi HRX di HP Anda, di menu SOP di Beranda. Konfirmasi sudah membaca juga dilakukan di sana.{{ $row && !$row->acknowledged_at && $row->due_at ? ' Batasnya ' . $day($row->due_at) . '.' : '' }}</p>
                                </div>
                            </div>
                        @else
                            @include('pages.Sop._content', ['version' => $version])
                        @endif

                        @if (!$mobileOnly && $steps->isNotEmpty())
                            <div class="sp-signs" aria-label="Disetujui oleh">
                                @foreach ($steps as $s)
                                    <div>
                                        @if ($s->signature_path)<img src="{{ route('sop.signature', [$version->id, $s->id]) }}" alt="Tanda tangan {{ $s->employee?->employee_name }}" loading="lazy">@endif
                                        <strong>{{ $s->employee?->employee_name }}</strong>
                                        Disetujui {{ $s->acted_at?->locale('id')->translatedFormat('j M Y') }}
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </article>

                    @if ($row && $isCurrent && $version->requires_ack && ($canAck || $row->acknowledged_at))
                        @if ($canAck)
                            <form method="POST" action="{{ route('sop.acknowledge', $version->id) }}" class="sp-ackbar" id="ack-form">
                                @csrf
                                <label><input type="checkbox" name="agree" value="1" required id="ack-agree"> <span>Saya sudah membaca dan memahami SOP ini, dan akan menjalankannya.</span></label>
                                <button type="submit" class="pr-btn pr-btn-primary"><i class="fas fa-check" aria-hidden="true"></i> Konfirmasi</button>
                            </form>
                        @else
                            <div class="sp-ackbar is-done" role="status">
                                <p><i class="fas fa-circle-check" aria-hidden="true" style="color:var(--pr-success)"></i> Anda mengonfirmasi sudah membaca SOP ini pada {{ $row->acknowledged_at->locale('id')->translatedFormat('j F Y, H:i') }}.</p>
                            </div>
                        @endif
                    @endif
                </div>

                <aside>
                    @if ($version->change_summary && $version->revision_no > 0)
                        <section class="pr-panel" aria-labelledby="h-change">
                            <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-change">Yang berubah di {{ $version->revision_label }}</h2>
                                @if ($previous)<span class="pr-panel-sub">Menggantikan {{ $previous->revision_label }} yang berlaku sejak {{ $day($previous->effective_date) }}.</span>@endif</div></div>
                            <p class="sp-change">{{ $version->change_summary }}</p>
                        </section>
                    @endif

                    <section class="pr-panel" aria-labelledby="h-guard">
                        <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-guard">Dokumen terkendali</h2></div></div>
                        <ul class="dt-rules">
                            <li>Screenshot, cetak, dan salin isi tidak diizinkan dan tercatat.</li>
                            <li>Butuh salinan untuk pekerjaan? Minta salinan terkendali ke HR.</li>
                        </ul>
                    </section>

                    @if ($sop->references->isNotEmpty())
                        <section class="pr-panel" aria-labelledby="h-refs">
                            <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-refs">Terkait</h2></div></div>
                            <ul class="ba-people">
                                @foreach ($sop->references as $r)
                                    <li>
                                        @if ($r->relatedSop?->current_version_id)
                                            <a href="{{ route('sop.read', $r->relatedSop->current_version_id) }}">{{ $r->relatedSop->code }} {{ $r->relatedSop->title }}</a>
                                        @elseif ($r->relatedSop)
                                            <span>{{ $r->relatedSop->code }} {{ $r->relatedSop->title }}</span>
                                        @elseif ($r->external_url)
                                            <a href="{{ $r->external_url }}" target="_blank" rel="noopener noreferrer">{{ $r->external_title }}</a>
                                        @else
                                            <span>{{ $r->external_title }}</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    @if ($isCurrent && auth()->user()->employee_id)
                        <section class="pr-panel" aria-labelledby="h-cr">
                            <details>
                                <summary class="pr-panel-head" style="cursor:pointer;list-style:none"><div><h2 class="pr-panel-title" id="h-cr">Usulkan perubahan</h2><span class="pr-panel-sub">Langkahnya tidak sesuai kenyataan di lapangan? Beri tahu HR.</span></div></summary>
                                <form method="POST" action="{{ route('sop.changes.store') }}" class="emp-fields">
                                    @csrf
                                    <input type="hidden" name="sop_id" value="{{ $sop->id }}">
                                    <fieldset class="emp-field" style="border:0;margin:0;padding:0">
                                        <legend class="sr-only">Jenis usulan</legend>
                                        <div class="sp-seg">
                                            <label><input type="radio" name="type" value="revision" checked><span><strong>Revisi</strong></span></label>
                                            <label><input type="radio" name="type" value="obsolete"><span><strong>Cabut</strong></span></label>
                                        </div>
                                    </fieldset>
                                    <div class="emp-field">
                                        <label for="cr-title">Judul</label>
                                        <input type="text" id="cr-title" name="title" maxlength="255" required class="emp-input" style="max-width:none" placeholder="Mis. Langkah 4 sudah tidak dipakai">
                                    </div>
                                    <div class="emp-field">
                                        <label for="cr-reason">Penjelasan</label>
                                        <textarea id="cr-reason" name="reason" rows="4" minlength="10" maxlength="3000" required class="ba-textarea"></textarea>
                                    </div>
                                    <div><button type="submit" class="pr-btn pr-btn-primary">Kirim usulan</button></div>
                                </form>
                            </details>
                        </section>
                    @endif
                </aside>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        document.getElementById('ack-form')?.addEventListener('submit', e => {
            if (!document.getElementById('ack-agree').checked) {
                e.preventDefault();
                document.getElementById('ack-agree').focus();
                Swal.fire({ icon: 'info', title: 'Centang pernyataannya dulu', text: 'Konfirmasi berarti Anda sudah membaca dan memahami SOP ini.' });
            }
        });
    </script>
@endpush
