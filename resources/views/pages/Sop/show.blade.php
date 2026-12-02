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
        $dt = fn($d) => $d ? $d->copy()->timezone(config('app.timezone'))->locale('id')->translatedFormat('j M Y, H:i') : '-';
        $day = fn($d) => $d ? $d->locale('id')->translatedFormat('j F Y') : '-';
        $isCurrent = $sop->current_version_id === $version->id;
        $published = in_array($version->status, ['published', 'superseded'], true);
    @endphp
    <div class="main-content pr sp-guarded">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>Dokumen</li><li><a href="{{ route('sop.index') }}">SOP</a></li><li aria-current="page">{{ $sop->code }}</li></ol>
                    <h1 class="pr-title">{{ $sop->title }}</h1>
                    <p class="pr-lede">
                        <span class="sp-st is-{{ $sop->isReviewDue() ? 'review' : $sop->status }}">{{ $sop->isReviewDue() ? 'Jatuh tempo review' : $sop->status_label }}</span>
                        <span class="sp-code">{{ $sop->code }}</span>{{ $sop->category ? ', ' . $sop->category->name : '' }}.
                        Menampilkan {{ $version->revision_label }}: {{ mb_strtolower($version->status_label) }}{{ $version->status === 'pending' && $step ? ', menunggu ' . ($step->employee?->employee_name ?? '-') . ' sejak ' . $step->updated_at->locale('id')->diffForHumans() : '' }}.
                    </p>
                </div>
                <div class="pr-actions">
                    @if ($published && $isCurrent && $sop->status === 'active')
                        <a href="{{ route('sop.read', $version->id) }}" class="pr-btn"><i class="fas fa-book-open" aria-hidden="true"></i> Buka pembaca</a>
                    @endif
                    @if ($canEdit)
                        <a href="{{ route('sop.edit', [$sop->id, $version->id]) }}" class="pr-btn pr-btn-primary"><i class="fas fa-pen" aria-hidden="true"></i> {{ $version->status === 'revision' ? 'Revisi dan ajukan ulang' : 'Ubah draf' }}</a>
                    @endif
                    @if ($canSubmit)
                        <form method="POST" action="{{ route('sop.submit', [$sop->id, $version->id]) }}" id="submit-form">@csrf
                            <button type="submit" class="pr-btn"><i class="fas fa-paper-plane" aria-hidden="true"></i> Ajukan</button>
                        </form>
                    @endif
                    @if ($canRevise)
                        <form method="POST" action="{{ route('sop.revise', $sop->id) }}" id="revise-form">@csrf
                            <button type="submit" class="pr-btn pr-btn-primary"><i class="fas fa-code-branch" aria-hidden="true"></i> Buat revisi</button>
                        </form>
                    @endif
                    @if ($canCancel)
                        <form method="POST" action="{{ route('sop.cancel', [$sop->id, $version->id]) }}" id="cancel-form">@csrf
                            <button type="submit" class="pr-btn ba-danger">Batalkan {{ $version->revision_label }}</button>
                        </form>
                    @endif
                </div>
            </header>

            @if (session('success'))<p class="bl-notice is-ok" role="status">{{ session('success') }}</p>@endif
            @if ($errors->any())
                <div class="emp-errors" role="alert"><strong>Belum bisa diproses.</strong><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
            @endif

            <div class="dt-layout">
                <div>
                    @if ($myTurn)
                        <section class="pr-panel" aria-labelledby="h-act">
                            <div class="pr-panel-head">
                                <div>
                                    <h2 class="pr-panel-title" id="h-act">Giliran Anda menyetujui</h2>
                                    <span class="pr-panel-sub">Anda approver ke-{{ $step->sequence }} dari {{ $steps->count() }}. Baca isinya di bawah sebelum menyetujui.</span>
                                </div>
                            </div>
                            <form method="POST" action="{{ route('sop.approve', [$sop->id, $version->id]) }}" id="approve-form" class="ba-action" style="border-top:0">
                                @csrf
                                <h3>Setujui dan tandatangani</h3>
                                @if ($mySignature)
                                    <div>
                                        <span class="emp-help" style="margin:0 0 4px">Tanda tangan dari profil Anda akan dipakai:</span>
                                        <img src="{{ $mySignature }}" alt="Tanda tangan Anda" class="ba-sign">
                                    </div>
                                @else
                                    <div>
                                        <label for="ba-pad" class="emp-help" style="margin:0 0 4px;font-weight:700;color:var(--pr-ink)">Gambar tanda tangan Anda</label>
                                        <canvas id="ba-pad" class="ba-pad" tabindex="0" aria-label="Area tanda tangan. Gambar dengan jari, stylus, atau mouse."></canvas>
                                        <div class="ba-pad-bar">
                                            <span>Tanda tangan ini juga disimpan ke profil Anda untuk persetujuan berikutnya.</span>
                                            <button type="button" class="pr-btn pr-btn-sm" id="pad-clear">Hapus</button>
                                        </div>
                                        <input type="hidden" name="signature" id="signature">
                                    </div>
                                @endif
                                <label for="approve-note" class="sr-only">Catatan persetujuan</label>
                                <input type="text" id="approve-note" name="note" maxlength="1000" class="emp-input" placeholder="Catatan (opsional)" style="max-width:none">
                                <div><button type="submit" class="pr-btn pr-btn-primary"><i class="fas fa-signature" aria-hidden="true"></i> Setujui dan tandatangani</button></div>
                            </form>
                            <form method="POST" action="{{ route('sop.return', [$sop->id, $version->id]) }}" id="return-form" class="ba-action">
                                @csrf
                                <h3>Atau kembalikan ke pembuat</h3>
                                <label for="return-note" class="sr-only">Alasan dikembalikan</label>
                                <textarea id="return-note" name="note" rows="3" maxlength="1000" class="ba-textarea" style="min-height:80px"
                                    placeholder="Tulis apa yang perlu diperbaiki. Persetujuan dimulai lagi dari approver pertama setelah direvisi.">{{ old('note') }}</textarea>
                                <div><button type="submit" class="pr-btn ba-danger"><i class="fas fa-rotate-left" aria-hidden="true"></i> Kembalikan untuk revisi</button></div>
                            </form>
                        </section>
                    @endif

                    @if ($canManage && $version->status === 'approved')
                        <section class="pr-panel" aria-labelledby="h-publish">
                            <div class="pr-panel-head">
                                <div>
                                    <h2 class="pr-panel-title" id="h-publish">Terbitkan {{ $version->revision_label }}</h2>
                                    <span class="pr-panel-sub">Disetujui semua approver {{ $dt($version->approved_at) }}. Saat diterbitkan, SOP langsung terkirim ke {{ number_format($reach, 0, ',', '.') }} karyawan dalam scope{{ $sop->current_version_id && !$isCurrent ? ' dan menggantikan versi yang berlaku sekarang' : '' }}.</span>
                                </div>
                            </div>
                            <form method="POST" action="{{ route('sop.publish', [$sop->id, $version->id]) }}" id="publish-form" class="emp-fields dt-fields-2">
                                @csrf
                                <div class="emp-field">
                                    <label for="pub-date">Berlaku mulai <span class="emp-req" aria-hidden="true">*</span></label>
                                    <input type="date" id="pub-date" name="effective_date" required class="emp-input" value="{{ old('effective_date', ($version->effective_date && $version->effective_date->gte(today()) ? $version->effective_date : today())->format('Y-m-d')) }}">
                                </div>
                                <div class="emp-field">
                                    <label for="pub-due">Batas konfirmasi (hari)</label>
                                    <input type="number" id="pub-due" name="ack_due_days" min="1" max="90" class="emp-input" value="{{ old('ack_due_days', $version->ack_due_days ?? 7) }}">
                                </div>
                                <label class="dt-check dt-wide">
                                    <input type="checkbox" name="requires_ack" value="1" id="pub-ack" @checked(old('requires_ack', $version->requires_ack))>
                                    <span><strong>Wajib konfirmasi sudah membaca dan memahami</strong><small>Tanpa ini, SOP tetap terkirim dan tercatat siapa yang sudah membuka.</small></span>
                                </label>
                                <div class="dt-wide">
                                    <button type="submit" class="pr-btn pr-btn-primary" @disabled(!$reach)><i class="fas fa-bullhorn" aria-hidden="true"></i> Terbitkan dan distribusikan</button>
                                    @if (!$reach)<span class="emp-error">Scope tidak mencakup karyawan aktif mana pun. Ubah scope lewat revisi.</span>@endif
                                </div>
                            </form>
                        </section>
                    @endif

                    @if ($summary)
                        <section class="pr-panel" aria-labelledby="h-dist">
                            <div class="pr-panel-head">
                                <div>
                                    <h2 class="pr-panel-title" id="h-dist">Konfirmasi baca {{ $version->revision_label }}</h2>
                                    <span class="pr-panel-sub">
                                        Terbit {{ $dt($version->published_at) }}{{ $version->publisher ? ' oleh ' . ($version->publisher->employee?->employee_name ?? $version->publisher->username) : '' }}, berlaku {{ $day($version->effective_date) }}.
                                        {{ $version->requires_ack ? ($version->ack_due_days ? "Batas konfirmasi {$version->ack_due_days} hari setelah diterima." : 'Wajib konfirmasi.') : 'Tanpa kewajiban konfirmasi.' }}
                                    </span>
                                </div>
                                <a href="{{ route('sop.distribution.index', $version->id) }}" class="pr-btn pr-btn-sm">Lihat per karyawan</a>
                            </div>
                            @php $share = $summary['total'] ? $summary['acknowledged'] / $summary['total'] : 0; @endphp
                            <div style="padding:0 var(--pr-space-lg) var(--pr-space-md)">
                                <span class="sp-ack {{ $share < .5 ? 'is-low' : '' }}">
                                    <span class="bl-bar"><i style="transform:scaleX({{ number_format($share, 3, '.', '') }})"></i></span>
                                    {{ number_format($summary['acknowledged'], 0, ',', '.') }} dari {{ number_format($summary['total'], 0, ',', '.') }} penerima sudah konfirmasi ({{ number_format($share * 100, 0) }}%)
                                </span>
                            </div>
                            <dl class="sp-summary">
                                <div><dt>Penerima</dt><dd>{{ number_format($summary['total'], 0, ',', '.') }}</dd></div>
                                <div><dt>Sudah konfirmasi</dt><dd>{{ number_format($summary['acknowledged'], 0, ',', '.') }}</dd></div>
                                <div><dt>Dibuka saja</dt><dd>{{ number_format($summary['read'], 0, ',', '.') }}</dd></div>
                                <div><dt>Belum dibuka</dt><dd>{{ number_format($summary['unread'], 0, ',', '.') }}</dd></div>
                                <div class="{{ $summary['overdue'] ? 'is-warn' : '' }}"><dt>Lewat batas</dt><dd>{{ number_format($summary['overdue'], 0, ',', '.') }}</dd></div>
                            </dl>
                        </section>
                    @endif

                    <section class="pr-panel" aria-labelledby="h-isi">
                        <div class="pr-panel-head">
                            <div>
                                <h2 class="pr-panel-title" id="h-isi">Isi {{ $version->revision_label }}</h2>
                                <span class="pr-panel-sub">
                                    Dibuat {{ $version->creator?->employee?->employee_name ?? $version->creator?->username ?? '-' }}, {{ $dt($version->created_at) }}.
                                    {{ $version->submitted_at ? 'Diajukan ' . $dt($version->submitted_at) . ($version->round > 1 ? " (pengajuan ke-{$version->round})" : '') . '.' : '' }}
                                </span>
                            </div>
                            @if ($canManage)
                                <span class="pr-actions">
                                    @if (!$version->isPdf() && $version->hasReadableBody())
                                        <a href="{{ route('sop.download', $version->id) }}" class="pr-btn pr-btn-sm"><i class="fas fa-file-pdf" aria-hidden="true"></i> Salinan terkendali</a>
                                    @endif
                                    @if ($version->file_path)
                                        <a href="{{ route('sop.download', [$version->id, 'jenis' => 'asli']) }}" class="pr-btn pr-btn-sm"><i class="fas fa-download" aria-hidden="true"></i> File asli</a>
                                    @endif
                                </span>
                            @endif
                        </div>
                        @if ($version->change_summary)
                            <div style="padding:0 var(--pr-space-lg)">
                                <h3 class="sp-scope-title">{{ $version->revision_no > 0 ? 'Yang berubah' : 'Catatan' }}</h3>
                                <p class="sp-change" style="padding:0 0 var(--pr-space-md)">{{ $version->change_summary }}</p>
                            </div>
                        @endif
                        <div class="sp-paper" style="border-top:1px solid var(--pr-rule)">
                            @include('pages.Sop._content', ['version' => $version])
                        </div>
                    </section>
                </div>

                <aside>
                    <section class="pr-panel" aria-labelledby="h-versions">
                        <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-versions">Versi</h2><span class="pr-panel-sub">{{ $versions->count() }} revisi</span></div></div>
                        <ul class="sp-versions">
                            @foreach ($versions as $v)
                                <li>
                                    <a href="{{ route('sop.show', [$sop->id, 'versi' => $v->id]) }}" @if ($v->id === $version->id) aria-current="page" @endif>
                                        <span><strong>{{ $v->revision_label }}</strong>{{ $v->id === $sop->current_version_id ? ', berlaku' : '' }}
                                            <small>{{ $v->effective_date ? 'Berlaku ' . $day($v->effective_date) : 'Dibuat ' . $day($v->created_at) }}</small></span>
                                        <span class="sp-st is-{{ $v->status }}">{{ $v->status_label }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>

                    @if ($steps->isNotEmpty() || $history->isNotEmpty())
                        <section class="pr-panel" aria-labelledby="h-steps">
                            <div class="pr-panel-head">
                                <div>
                                    <h2 class="pr-panel-title" id="h-steps">Persetujuan</h2>
                                    <span class="pr-panel-sub">{{ $steps->where('status', 'approved')->count() }} dari {{ $steps->count() }} sudah menyetujui</span>
                                </div>
                            </div>
                            <ol class="ba-steps">
                                @foreach ($steps as $s)
                                    <li class="ba-step is-{{ $s->status }}">
                                        <span class="ba-num">{{ $s->sequence }}</span>
                                        <div>
                                            <div class="ba-step-head">
                                                <span class="ba-step-name">{{ $s->employee?->employee_name }}</span>
                                                <span class="ba-st is-{{ $s->status }}">{{ $s->status_label }}</span>
                                            </div>
                                            @if ($s->acted_at)<span class="ba-step-sub">{{ $dt($s->acted_at) }}</span>@endif
                                            @if ($s->status === 'approved' && $s->signature_path)
                                                <img src="{{ route('sop.signature', [$version->id, $s->id]) }}" alt="Tanda tangan {{ $s->employee?->employee_name }}" class="ba-sign" loading="lazy">
                                            @endif
                                            @if ($s->note)<p class="ba-step-note">{{ $s->note }}</p>@endif
                                        </div>
                                    </li>
                                @endforeach
                            </ol>
                            @if ($history->isNotEmpty())
                                <details style="padding:0 var(--pr-space-lg) var(--pr-space-md)">
                                    <summary style="cursor:pointer;font-size:var(--pr-text-sm);font-weight:600">Pengajuan sebelumnya</summary>
                                    @foreach ($history as $r => $rows)
                                        <p class="emp-help" style="margin-top:var(--pr-space-sm)">Pengajuan ke-{{ $r }}</p>
                                        <ul class="ba-people" style="padding:0">
                                            @foreach ($rows as $s)
                                                <li style="padding:2px 0"><span>{{ $s->sequence }}. {{ $s->employee?->employee_name }}@if ($s->note): {{ $s->note }}@endif</span><small>{{ $s->status_label }}</small></li>
                                            @endforeach
                                        </ul>
                                    @endforeach
                                </details>
                            @endif
                        </section>
                    @endif

                    <section class="pr-panel" aria-labelledby="h-scope">
                        <div class="pr-panel-head">
                            <div>
                                <h2 class="pr-panel-title" id="h-scope">Berlaku untuk</h2>
                                <span class="pr-panel-sub">{{ number_format($reach, 0, ',', '.') }} karyawan aktif cocok dengan scope {{ $version->revision_label }} saat ini.</span>
                            </div>
                        </div>
                        @if ($scopeText)
                            <dl class="sp-scope-list">
                                @foreach ($scopeText as [$label, $value, $isExclude])
                                    <div class="{{ $isExclude ? 'is-exclude' : '' }}"><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                                @endforeach
                            </dl>
                        @else
                            <p class="emp-help" style="padding:0 var(--pr-space-lg) var(--pr-space-md)">Scope belum ditentukan.</p>
                        @endif
                    </section>

                    <section class="pr-panel" aria-labelledby="h-about">
                        <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-about">Tentang SOP ini</h2></div></div>
                        <dl class="sp-scope-list">
                            <div><dt>Departemen pemilik</dt><dd>{{ $sop->ownerDepartment?->department_name ?? '-' }}</dd></div>
                            <div><dt>PIC</dt><dd>{{ $sop->owner?->employee_name ?? '-' }}</dd></div>
                            <div><dt>Perusahaan</dt><dd>{{ $sop->company?->name ?? 'Semua perusahaan' }}</dd></div>
                            <div><dt>Review berkala</dt><dd>{{ $sop->review_cycle_months ? 'Tiap ' . $sop->review_cycle_months . ' bulan' . ($sop->next_review_at ? ', berikutnya ' . $day($sop->next_review_at) : '') : 'Tidak dijadwalkan' }}</dd></div>
                            @if ($sop->status === 'obsolete')
                                <div class="is-exclude"><dt>Dicabut</dt><dd>{{ $dt($sop->obsoleted_at) }} oleh {{ $sop->obsoletedBy?->employee?->employee_name ?? $sop->obsoletedBy?->username ?? '-' }}. {{ $sop->obsolete_reason }}</dd></div>
                            @endif
                            @if ($sop->references->isNotEmpty())
                                <div><dt>Referensi</dt><dd>
                                    @foreach ($sop->references as $r)
                                        @if ($r->relatedSop)
                                            <a href="{{ route('sop.show', $r->relatedSop->id) }}">{{ $r->relatedSop->code }} {{ $r->relatedSop->title }}</a>@if (!$loop->last)<br>@endif
                                        @elseif ($r->external_url)
                                            <a href="{{ $r->external_url }}" target="_blank" rel="noopener noreferrer">{{ $r->external_title }}</a>@if (!$loop->last)<br>@endif
                                        @else
                                            {{ $r->external_title }}@if (!$loop->last)<br>@endif
                                        @endif
                                    @endforeach
                                </dd></div>
                            @endif
                        </dl>
                    </section>

                    @if ($canManage && $sop->status !== 'obsolete')
                        <section class="pr-panel" aria-labelledby="h-obsolete">
                            <details>
                                <summary class="pr-panel-head" style="cursor:pointer;list-style:none"><div><h2 class="pr-panel-title" id="h-obsolete">Cabut SOP</h2><span class="pr-panel-sub">Karyawan tidak lagi bisa membacanya. Riwayat tetap tersimpan.</span></div></summary>
                                <form method="POST" action="{{ route('sop.obsolete', $sop->id) }}" id="obsolete-form" class="ba-action" style="border-top:0">
                                    @csrf
                                    <label for="obsolete-reason" class="sr-only">Alasan pencabutan</label>
                                    <textarea id="obsolete-reason" name="reason" rows="3" maxlength="1000" class="ba-textarea" style="min-height:80px" placeholder="Mis. digantikan SOP-OPS-014, atau prosesnya sudah tidak dipakai."></textarea>
                                    <div><button type="submit" class="pr-btn ba-danger"><i class="fas fa-ban" aria-hidden="true"></i> Cabut SOP</button></div>
                                </form>
                            </details>
                        </section>
                    @endif

                    <section class="pr-panel" aria-labelledby="h-activity">
                        <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-activity">Riwayat</h2><span class="pr-panel-sub">Dibuat, diajukan, disetujui, terbit, distribusi, dan unduhan.</span></div></div>
                        @if ($activities->isEmpty())
                            <p class="emp-help" style="padding:0 var(--pr-space-lg) var(--pr-space-md)">Belum ada aktivitas tercatat.</p>
                        @else
                            <ol class="ba-log">
                                @foreach ($activities as $a)
                                    <li class="is-{{ $a->event }}"><span class="ba-log-text">{{ $a->description }}</span><time datetime="{{ $a->created_at?->toIso8601String() }}">{{ $dt($a->created_at) }}</time></li>
                                @endforeach
                            </ol>
                        @endif
                    </section>

                    @if ($canManage && $security->isNotEmpty())
                        <section class="pr-panel" aria-labelledby="h-security">
                            <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-security">Percobaan screenshot dan cetak</h2><span class="pr-panel-sub">20 terakhir, dari pembaca SOP ini.</span></div></div>
                            <ol class="ba-log">
                                @foreach ($security as $a)
                                    <li class="is-returned"><span class="ba-log-text">{{ $a->description }}</span><time datetime="{{ $a->created_at?->toIso8601String() }}">{{ $dt($a->created_at) }}</time></li>
                                @endforeach
                            </ol>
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
        (function() {
            const confirmForm = (id, opts, check) => {
                const f = document.getElementById(id);
                if (!f) return;
                f.addEventListener('submit', e => {
                    e.preventDefault();
                    if (check && !check(f)) return;
                    Swal.fire(Object.assign({ showCancelButton: true, cancelButtonText: 'Kembali' }, opts))
                        .then(r => { if (r.isConfirmed) { f.querySelector('button[type=submit]').disabled = true; HTMLFormElement.prototype.submit.call(f); } });
                });
            };
            const need = (f, sel, title, min = 5) => {
                const el = f.querySelector(sel);
                if (el.value.trim().length >= min) return true;
                el.focus(); Swal.fire({ icon: 'error', title, text: `Minimal ${min} karakter.` });
                return false;
            };

            // Kanvas tanda tangan (hanya kalau profil belum punya)
            const pad = document.getElementById('ba-pad');
            let drawn = false;
            if (pad) {
                const ctx = pad.getContext('2d');
                const r = pad.getBoundingClientRect(), dpr = window.devicePixelRatio || 1;
                pad.width = r.width * dpr; pad.height = r.height * dpr;
                ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
                ctx.lineWidth = 2.2; ctx.lineCap = 'round'; ctx.lineJoin = 'round';
                ctx.strokeStyle = getComputedStyle(document.documentElement).getPropertyValue('--pr-ink').trim() || 'black';
                let last = null;
                const pos = e => { const b = pad.getBoundingClientRect(); return { x: e.clientX - b.left, y: e.clientY - b.top }; };
                pad.addEventListener('pointerdown', e => { pad.setPointerCapture(e.pointerId); last = pos(e); });
                pad.addEventListener('pointermove', e => { if (!last) return; const p = pos(e); ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke(); last = p; drawn = true; });
                ['pointerup', 'pointercancel', 'pointerleave'].forEach(ev => pad.addEventListener(ev, () => { last = null; }));
                document.getElementById('pad-clear').addEventListener('click', () => { ctx.clearRect(0, 0, pad.width, pad.height); drawn = false; });
            }

            confirmForm('approve-form', { icon: 'question', title: 'Setujui SOP ini?', text: 'Tanda tangan Anda tercantum di SOP.', confirmButtonText: 'Setujui', confirmButtonColor: '#4f46e5' }, f => {
                if (pad && !drawn) { Swal.fire({ icon: 'error', title: 'Gambar tanda tangan dulu' }); return false; }
                if (pad) f.querySelector('#signature').value = pad.toDataURL('image/png');
                return true;
            });
            confirmForm('return-form', { icon: 'warning', title: 'Kembalikan ke pembuat?', text: 'Persetujuan yang sudah ada dibatalkan dan dimulai lagi dari approver pertama.', confirmButtonText: 'Kembalikan', confirmButtonColor: '#b45309' },
                f => need(f, '#return-note', 'Tulis apa yang perlu diperbaiki'));
            confirmForm('submit-form', { icon: 'question', title: 'Ajukan SOP?', text: 'Approver pertama mendapat giliran menyetujui.', confirmButtonText: 'Ajukan', confirmButtonColor: '#4f46e5' });
            confirmForm('revise-form', { icon: 'question', title: 'Buat revisi baru?', text: 'Isi, scope, lampiran, dan approver versi berlaku disalin ke draf baru. Versi berlaku tetap dipakai sampai revisi terbit.', confirmButtonText: 'Buat revisi', confirmButtonColor: '#4f46e5' });
            confirmForm('cancel-form', { icon: 'warning', title: 'Batalkan versi ini?', text: 'Versi yang dibatalkan tidak bisa dilanjutkan.', confirmButtonText: 'Batalkan', confirmButtonColor: '#b91c1c' });
            confirmForm('obsolete-form', { icon: 'warning', title: 'Cabut SOP ini?', text: 'Karyawan tidak lagi bisa membaca SOP ini dan revisi yang sedang dikerjakan dibatalkan.', confirmButtonText: 'Cabut', confirmButtonColor: '#b91c1c' },
                f => need(f, '#obsolete-reason', 'Tulis alasan pencabutan'));
            confirmForm('publish-form', { icon: 'question', title: 'Terbitkan dan distribusikan?', html: 'SOP langsung terkirim ke {{ number_format($reach, 0, ',', '.') }} karyawan dalam scope.', confirmButtonText: 'Terbitkan', confirmButtonColor: '#4f46e5' }, f => {
                if (!f.querySelector('#pub-date').value) { Swal.fire({ icon: 'error', title: 'Isi tanggal mulai berlaku' }); return false; }
                if (f.querySelector('#pub-ack').checked && !f.querySelector('#pub-due').value) { Swal.fire({ icon: 'error', title: 'Isi batas hari konfirmasi' }); return false; }
                return true;
            });
        })();
    </script>
@endpush
