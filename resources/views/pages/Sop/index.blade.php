@extends('layouts.app')
@section('title', 'SOP')
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    @include('pages.Documenttype._styles')
    @include('pages.BeritaAcara._list_styles')
    @include('pages.Sop._styles')
@endpush

@section('main')
    @include('pages.Sop._protect', ['guardVersion' => null])
    @php
        $tabLabels = ['mine' => 'SOP untuk saya', 'approval' => 'Perlu persetujuan saya', 'work' => 'Sedang dikerjakan', 'all' => 'Pustaka SOP', 'changes' => 'Usulan perubahan', 'activity' => 'Riwayat aktivitas'];
        $tabCount = ['mine' => $counts['mine_open'], 'approval' => $counts['approval'], 'work' => $counts['work_revision'], 'all' => $overall['review_due'] ?? 0, 'changes' => $counts['changes'], 'activity' => 0];
        $tabHint = ['mine' => 'belum dikonfirmasi', 'approval' => 'menunggu persetujuan Anda', 'work' => 'perlu revisi', 'all' => 'jatuh tempo review', 'changes' => 'belum ditinjau', 'activity' => ''];
        $tabSub = [
            'mine'     => auth()->user()->can('ReadSopWeb') ? 'SOP yang wajib Anda jalankan. Baca lalu konfirmasi sebelum batas waktunya.' : 'SOP yang wajib Anda jalankan. Baca dan konfirmasi di aplikasi HRX di HP sebelum batas waktunya.',
            'approval' => 'Versi SOP yang sedang menunggu persetujuan Anda. Baca isinya sebelum menyetujui.',
            'work'     => $manage ? 'Semua versi yang belum terbit: draf, menunggu persetujuan, perlu revisi, dan siap diterbitkan.' : 'Draf dan pengajuan SOP milik Anda yang belum terbit.',
            'all'      => 'Semua SOP beserta versi berlaku dan berapa penerimanya yang sudah mengonfirmasi.',
            'changes'  => 'Usulan SOP baru, revisi, atau pencabutan dari karyawan.',
        ];
        $fmt = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('j M Y') : '-';
        $ago = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->diffForHumans() : '';
        $filtered = request('q') || request('status') || request('category') || request('department');
        $tabUrl = fn($t, $extra = []) => route('sop.index', ['tab' => $t] + $extra);
    @endphp
    <div class="main-content pr sp-guarded">
        <section class="section">
            <header class="pr-head">
                <div>
                    <ol class="pr-crumbs"><li>Dokumen</li><li aria-current="page">SOP</li></ol>
                    <h1 class="pr-title">Standard operating procedure</h1>
                    <p class="pr-lede">Prosedur kerja yang berlaku, siapa yang wajib menjalankannya, dan siapa yang sudah membaca.</p>
                </div>
                <div class="pr-actions">
                    @if ($manage)
                        <a href="{{ route('sop.categories.index') }}" class="pr-btn"><i class="fas fa-tags" aria-hidden="true"></i> Kategori</a>
                    @endif
                    @if ($canCreate)
                        <a href="{{ route('sop.create') }}" class="pr-btn pr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> Buat SOP</a>
                    @endif
                </div>
            </header>

            @if (session('success'))<p class="bl-notice is-ok" role="status">{{ session('success') }}</p>@endif
            @if ($errors->any())<p class="bl-notice is-warn" role="alert">{{ $errors->first() }}</p>@endif

            <section class="pr-panel" aria-label="Ringkasan">
                @if (in_array($tab, ['all', 'changes'], true) && $overall)
                    <dl class="bl-stats">
                        <a href="{{ $tabUrl('all', ['status' => 'active']) }}"><dt>SOP berlaku</dt><dd>{{ $overall['active'] }}</dd><span>punya versi yang sedang berlaku</span></a>
                        <a href="{{ $tabUrl('all', ['status' => 'in_approval']) }}"><dt>Dalam persetujuan</dt><dd>{{ $overall['pending'] }}</dd><span>{{ $overall['approved'] }} lainnya siap diterbitkan</span></a>
                        <a href="{{ $tabUrl('all', ['status' => 'review_due']) }}" class="{{ $overall['review_due'] ? 'is-warn' : '' }}"><dt>Jatuh tempo review</dt><dd>{{ $overall['review_due'] }}</dd><span>perlu ditinjau ulang pemiliknya</span></a>
                        <a href="{{ $tabUrl('all') }}" class="{{ $overall['overdue'] ? 'is-warn' : '' }}"><dt>Konfirmasi terlambat</dt><dd>{{ number_format($overall['overdue'], 0, ',', '.') }}</dd><span>karyawan lewat batas konfirmasi baca</span></a>
                    </dl>
                @else
                    <dl class="bl-stats">
                        <a href="{{ $tabUrl('mine', ['status' => 'open']) }}" class="{{ $counts['mine_open'] ? 'is-warn' : '' }}"><dt>Belum saya konfirmasi</dt><dd>{{ $counts['mine_open'] }}</dd><span>dari {{ $counts['mine_total'] }} SOP untuk Anda</span></a>
                        <a href="{{ $tabUrl('mine', ['status' => 'open']) }}" class="{{ $counts['mine_overdue'] ? 'is-warn' : '' }}"><dt>Lewat batas</dt><dd>{{ $counts['mine_overdue'] }}</dd><span>segera baca dan konfirmasi</span></a>
                        @if (in_array('approval', $tabs, true))
                            <a href="{{ $tabUrl('approval') }}" class="{{ $counts['approval'] ? 'is-warn' : '' }}"><dt>Perlu persetujuan saya</dt><dd>{{ $counts['approval'] }}</dd><span>giliran Anda menyetujui</span></a>
                        @endif
                        @if ($canCreate)
                            <a href="{{ $tabUrl('work') }}"><dt>Sedang dikerjakan</dt><dd>{{ $counts['work'] }}</dd><span>{{ $counts['work_revision'] }} perlu revisi</span></a>
                        @endif
                    </dl>
                @endif
            </section>

            <section class="pr-panel" aria-labelledby="sop-title">
                @if (count($tabs) > 1)
                    <nav class="ba-tabs" aria-label="Kelompok SOP">
                        @foreach ($tabs as $t)
                            <a href="{{ $tabUrl($t) }}" class="ba-tab" @if ($tab === $t) aria-current="page" @endif>
                                {{ $tabLabels[$t] }}
                                @if ($tabCount[$t])<span class="ba-count is-hot" title="{{ $tabHint[$t] }}">{{ $tabCount[$t] }}<span class="sr-only"> {{ $tabHint[$t] }}</span></span>@endif
                            </a>
                        @endforeach
                    </nav>
                @endif
                @if ($tab === 'activity')
                    @include('pages.Sop._activity', ['activities' => $list])
                @else
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="sop-title">{{ $tabLabels[$tab] }}</h2>
                        <span class="pr-panel-sub">{{ $list->total() }} {{ $tab === 'changes' ? 'usulan' : ($tab === 'all' ? 'SOP' : 'item') }}{{ $filtered ? ' sesuai filter' : '' }}. {{ $tabSub[$tab] }}</span>
                    </div>
                </div>

                <form method="GET" class="bl-filters" role="search" aria-label="Saring SOP">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <div class="bl-field bl-grow">
                        <label for="sop-q">Cari</label>
                        <input type="search" id="sop-q" name="q" value="{{ request('q') }}" placeholder="{{ $tab === 'changes' ? 'Judul atau isi usulan' : 'Nomor atau judul SOP' }}">
                    </div>
                    <div class="bl-field">
                        <label for="sop-status">Status</label>
                        <select id="sop-status" name="status">
                            @if ($tab === 'mine')
                                <option value="">Semua</option>
                                <option value="open" @selected($status === 'open')>Belum dikonfirmasi</option>
                                <option value="done" @selected($status === 'done')>Sudah dikonfirmasi</option>
                            @elseif ($tab === 'work')
                                <option value="">Semua yang belum terbit</option>
                                @foreach (\App\Models\SopVersion::OPEN as $s)<option value="{{ $s }}" @selected($status === $s)>{{ \App\Models\SopVersion::STATUS_LABELS[$s] }}</option>@endforeach
                            @elseif ($tab === 'all')
                                <option value="">Semua status</option>
                                <option value="active" @selected($status === 'active')>Berlaku</option>
                                <option value="in_approval" @selected($status === 'in_approval')>Revisi dalam persetujuan</option>
                                <option value="review_due" @selected($status === 'review_due')>Jatuh tempo review</option>
                                <option value="draft" @selected($status === 'draft')>Belum terbit</option>
                                <option value="obsolete" @selected($status === 'obsolete')>Dicabut</option>
                            @elseif ($tab === 'changes')
                                @foreach (\App\Models\SopChangeRequest::STATUS_LABELS as $s => $label)<option value="{{ $s }}" @selected(($status ?: 'open') === $s)>{{ $label }}</option>@endforeach
                            @else
                                <option value="">Semua</option>
                            @endif
                        </select>
                    </div>
                    @if ($tab === 'all')
                        <div class="bl-field">
                            <label for="sop-cat">Kategori</label>
                            <select id="sop-cat" name="category"><option value="">Semua kategori</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected(request('category') === $c->id)>{{ $c->name }} ({{ $c->prefix }})</option>@endforeach</select>
                        </div>
                        <div class="bl-field">
                            <label for="sop-dept">Departemen pemilik</label>
                            <select id="sop-dept" name="department"><option value="">Semua departemen</option>@foreach ($departments as $id => $name)<option value="{{ $id }}" @selected(request('department') === $id)>{{ $name }}</option>@endforeach</select>
                        </div>
                    @endif
                    <div class="bl-actions">
                        <button type="submit" class="pr-btn">Terapkan</button>
                        @if ($filtered)<a href="{{ $tabUrl($tab) }}" class="pr-btn">Reset</a>@endif
                    </div>
                </form>

                @if ($list->isEmpty())
                    <div class="bl-empty">
                        <p>
                            @if ($filtered) Tidak ada yang cocok dengan filter ini.
                            @elseif ($tab === 'mine') {{ $me ? 'Belum ada SOP yang didistribusikan kepada Anda.' : 'Akun Anda belum terhubung ke data karyawan, jadi tidak ada SOP yang didistribusikan.' }}
                            @elseif ($tab === 'approval') Tidak ada SOP yang menunggu persetujuan Anda.
                            @elseif ($tab === 'work') Tidak ada SOP yang sedang dikerjakan.
                            @elseif ($tab === 'all') Belum ada SOP.
                            @else Tidak ada usulan.
                            @endif
                        </p>
                        @if ($filtered)
                            <a href="{{ $tabUrl($tab) }}" class="pr-btn pr-btn-sm">Hapus filter</a>
                        @elseif (in_array($tab, ['work', 'all'], true) && $canCreate)
                            <a href="{{ route('sop.create') }}" class="pr-btn pr-btn-sm pr-btn-primary">Buat SOP</a>
                        @endif
                    </div>
                @elseif ($tab === 'mine')
                    <ul class="bl-list">
                        @foreach ($list as $d)
                            @php
                                $v = $d->version; $s = $v->sop;
                                $state = $d->state;
                            @endphp
                            <li class="{{ $state === 'overdue' ? 'is-stuck' : ($state !== 'acknowledged' ? 'is-turn' : '') }}">
                                <a href="{{ route('sop.read', $v->id) }}" class="bl-row">
                                    <span class="bl-main">
                                        <span class="bl-title">{{ $s->title }} @if (!$d->read_at)<span class="ba-new">Baru</span>@endif</span>
                                        <span class="bl-meta"><span class="sp-code">{{ $s->code }}</span> {{ $v->revision_label }}{{ $s->category ? ', ' . $s->category->name : '' }}{{ $s->ownerDepartment ? '. Pemilik ' . $s->ownerDepartment->department_name : '' }}.</span>
                                        <span class="bl-extra"><span>Berlaku {{ $fmt($v->effective_date) }}</span><span>Diterima {{ $fmt($d->distributed_at) }}</span></span>
                                    </span>
                                    <span class="bl-side">
                                        <span class="sp-st is-{{ $state }}">{{ \App\Models\SopDistribution::STATE_LABELS[$state] }}</span>
                                        @if ($d->acknowledged_at)
                                            <span class="sp-due is-done">Dikonfirmasi {{ $fmt($d->acknowledged_at) }}</span>
                                        @elseif ($d->due_at)
                                            <span class="sp-due {{ $state === 'overdue' ? 'is-overdue' : '' }}">{{ $state === 'overdue' ? 'Batas sudah lewat, ' : 'Konfirmasi paling lambat ' }}{{ $fmt($d->due_at) }}</span>
                                        @elseif ($v->requires_ack)
                                            <span class="sp-due">Perlu dikonfirmasi</span>
                                        @endif
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @elseif ($tab === 'approval' || $tab === 'work')
                    <ul class="bl-list">
                        @foreach ($list as $v)
                            @php
                                $s = $v->sop;
                                $steps = $v->approvals->where('round', $v->round);
                                $cur = $steps->firstWhere('status', 'pending');
                                $done = $steps->where('status', 'approved')->count();
                                $mineTurn = $cur && $me && $cur->employee_id === $me->id;
                            @endphp
                            <li class="{{ $mineTurn ? 'is-turn' : ($v->status === 'revision' ? 'is-stuck' : '') }}">
                                <a href="{{ route('sop.show', [$s->id, 'versi' => $v->id]) }}" class="bl-row">
                                    <span class="bl-main">
                                        <span class="bl-title">{{ $s->title }}</span>
                                        <span class="bl-meta"><span class="sp-code">{{ $s->code }}</span> {{ $v->revision_label }}{{ $s->category ? ', ' . $s->category->name : '' }}. Dibuat {{ $v->creator?->employee?->employee_name ?? $v->creator?->username ?? '-' }}, diperbarui {{ $ago($v->updated_at) }}.</span>
                                        @if ($v->change_summary)<span class="bl-extra"><span>{{ \Illuminate\Support\Str::limit($v->change_summary, 120) }}</span></span>@endif
                                    </span>
                                    <span class="bl-side">
                                        <span class="sp-st is-{{ $v->status }}">{{ $v->status_label }}</span>
                                        @if ($steps->count())
                                            <span class="bl-progress" aria-label="{{ $done }} dari {{ $steps->count() }} approver menyetujui">
                                                <span class="bl-bar"><i style="transform:scaleX({{ number_format($done / $steps->count(), 3, '.', '') }})"></i></span>
                                                {{ $done }} dari {{ $steps->count() }} menyetujui
                                            </span>
                                        @endif
                                        @if ($cur)
                                            <span class="bl-wait">{{ $mineTurn ? 'Giliran Anda' : 'Menunggu ' . ($cur->employee?->employee_name ?? '-') }}, {{ $ago($cur->updated_at) }}</span>
                                        @elseif ($v->status === 'approved')
                                            <span class="bl-wait">Siap diterbitkan HR</span>
                                        @elseif ($v->status === 'revision')
                                            <span class="bl-wait is-stuck">Dikembalikan untuk revisi</span>
                                        @endif
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @elseif ($tab === 'all')
                    <ul class="bl-list">
                        @foreach ($list as $s)
                            @php
                                $cv = $s->currentVersion; $ov = $s->openVersion;
                                $a = $cv ? ($ack[$cv->id] ?? null) : null;
                                $share = $a && $a->total ? $a->done / $a->total : 0;
                            @endphp
                            <li class="{{ $s->isReviewDue() ? 'is-stuck' : '' }}">
                                <a href="{{ route('sop.show', $s->id) }}" class="bl-row">
                                    <span class="bl-main">
                                        <span class="bl-title">{{ $s->title }}</span>
                                        <span class="bl-meta"><span class="sp-code">{{ $s->code }}</span>{{ $cv ? ' ' . $cv->revision_label : '' }}{{ $s->category ? ', ' . $s->category->name : '' }}{{ $s->ownerDepartment ? '. Pemilik ' . $s->ownerDepartment->department_name : '' }}.</span>
                                        <span class="bl-extra">
                                            @if ($cv)<span>Berlaku {{ $fmt($cv->effective_date) }}</span>@endif
                                            @if ($s->next_review_at)<span class="{{ $s->isReviewDue() ? 'sp-due is-overdue' : '' }}">Review {{ $fmt($s->next_review_at) }}</span>@endif
                                            @if ($ov)<span>{{ $ov->revision_label }}: {{ mb_strtolower($ov->status_label) }}</span>@endif
                                        </span>
                                    </span>
                                    <span class="bl-side">
                                        <span class="sp-st is-{{ $s->isReviewDue() ? 'review' : $s->status }}">{{ $s->isReviewDue() ? 'Jatuh tempo review' : $s->status_label }}</span>
                                        @if ($a && $a->total)
                                            <span class="sp-ack {{ $share < .5 ? 'is-low' : '' }}" aria-label="{{ (int) $a->done }} dari {{ $a->total }} penerima sudah konfirmasi">
                                                <span class="bl-bar"><i style="transform:scaleX({{ number_format($share, 3, '.', '') }})"></i></span>
                                                {{ number_format((int) $a->done, 0, ',', '.') }} dari {{ number_format($a->total, 0, ',', '.') }} sudah konfirmasi{{ $a->overdue ? ', ' . $a->overdue . ' terlambat' : '' }}
                                            </span>
                                        @elseif ($cv)
                                            <span class="bl-wait">Belum ada penerima</span>
                                        @endif
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @elseif ($tab === 'changes')
                    <ul class="bl-list">
                        @foreach ($list as $cr)
                            <li>
                                <div class="bl-row" style="cursor:default">
                                    <span class="bl-main">
                                        <span class="bl-title">{{ $cr->title }}</span>
                                        <span class="bl-meta">{{ \App\Models\SopChangeRequest::TYPE_LABELS[$cr->type] }}@if ($cr->sop) untuk <a href="{{ route('sop.show', $cr->sop->id) }}">{{ $cr->sop->code }} {{ $cr->sop->title }}</a>@endif. Diusulkan {{ $cr->proposer?->employee_name ?? '-' }}, {{ $ago($cr->created_at) }}.</span>
                                        <span class="bl-meta" style="white-space:pre-line">{{ $cr->reason }}</span>
                                        @if ($cr->review_note)<span class="bl-extra"><span>Catatan HR: {{ $cr->review_note }}</span></span>@endif
                                    </span>
                                    <span class="bl-side">
                                        <span class="sp-st is-{{ $cr->status }}">{{ $cr->status_label }}</span>
                                        @if ($cr->status === 'open')
                                            <form method="POST" action="{{ route('sop.changes.review', $cr->id) }}" class="sp-review" style="display:grid;gap:var(--pr-space-xs);width:100%">
                                                @csrf
                                                <label for="rn-{{ $cr->id }}" class="sr-only">Catatan untuk pengusul</label>
                                                <input type="text" id="rn-{{ $cr->id }}" name="review_note" maxlength="1000" class="emp-input" placeholder="Catatan (wajib bila ditolak)" style="max-width:none">
                                                <span class="bl-actions">
                                                    <button type="submit" name="decision" value="accepted" class="pr-btn pr-btn-sm pr-btn-primary">Terima</button>
                                                    <button type="submit" name="decision" value="rejected" class="pr-btn pr-btn-sm ba-danger">Tolak</button>
                                                </span>
                                            </form>
                                        @elseif ($cr->reviewed_at)
                                            <span class="bl-wait">oleh {{ $cr->reviewer?->employee?->employee_name ?? $cr->reviewer?->username ?? '-' }}, {{ $fmt($cr->reviewed_at) }}</span>
                                        @endif
                                    </span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($list->hasPages())<div class="ba-pager">{{ $list->links() }}</div>@endif
                @endif
            </section>

            @if ($tab === 'mine' && $me)
                <section class="pr-panel" aria-labelledby="h-propose">
                    <details>
                        <summary class="pr-panel-head" style="cursor:pointer;list-style:none">
                            <div>
                                <h2 class="pr-panel-title" id="h-propose">Usulkan SOP baru</h2>
                                <span class="pr-panel-sub">Ada pekerjaan yang belum punya prosedur? Usulan dikirim ke HR untuk ditinjau.</span>
                            </div>
                        </summary>
                        <form method="POST" action="{{ route('sop.changes.store') }}" class="emp-fields">
                            @csrf
                            <input type="hidden" name="type" value="new">
                            <div class="emp-field">
                                <label for="cr-title">Judul usulan</label>
                                <input type="text" id="cr-title" name="title" maxlength="255" required class="emp-input" style="max-width:none" placeholder="Mis. Prosedur serah terima kas antar shift">
                            </div>
                            <div class="emp-field">
                                <label for="cr-reason">Kenapa perlu dan apa isinya</label>
                                <textarea id="cr-reason" name="reason" rows="4" minlength="10" maxlength="3000" required class="ba-textarea" placeholder="Ceritakan masalah yang sering terjadi dan langkah yang menurut Anda perlu dibakukan."></textarea>
                            </div>
                            <div><button type="submit" class="pr-btn pr-btn-primary">Kirim usulan</button></div>
                        </form>
                    </details>
                </section>
            @endif
        </section>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        document.querySelectorAll('.bl-filters select').forEach(el => el.addEventListener('change', () => el.form.submit()));
        document.querySelectorAll('.sp-review').forEach(f => f.addEventListener('submit', e => {
            const btn = e.submitter;
            if (btn?.value === 'rejected' && !f.querySelector('[name=review_note]').value.trim()) {
                e.preventDefault();
                f.querySelector('[name=review_note]').focus();
                Swal.fire({ icon: 'error', title: 'Tulis alasan penolakan', text: 'Pengusul akan membaca catatan ini.' });
            }
        }));
    </script>
@endpush
