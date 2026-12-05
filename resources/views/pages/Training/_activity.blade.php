{{--
    Tab Riwayat aktivitas (ManageTraining): seluruh aktivitas training, terbaru dulu.
    Variabel: $activities (paginator Activity, dengan subject & causer.employee), $categories.
--}}
@php
    $events = \App\Http\Controllers\TrainingController::ACTIVITY_EVENTS;
    $logDt = fn($d) => $d ? $d->copy()->timezone(config('app.timezone'))->locale('id')->translatedFormat('d M Y, H:i') : '-';
    $logFiltered = request('q') || request('event') || request('category') || request('from') || request('until');
@endphp
<div class="pr-panel-head"><div>
    <h2 class="pr-panel-title" id="tr-title">Riwayat aktivitas</h2>
    <span class="pr-panel-sub">{{ $activities->total() }} aktivitas{{ $logFiltered ? ' sesuai filter' : '' }} dari seluruh training: dibuat, diubah, diterbitkan, diarsipkan, penerima ditambah atau dikeluarkan, kuis diulang, dan diselesaikan karyawan. Terbaru di atas.</span>
</div></div>

<form method="GET" class="bl-filters" role="search" aria-label="Saring riwayat aktivitas">
    <input type="hidden" name="tab" value="activity">
    <div class="bl-field bl-grow">
        <label for="log-q">Cari</label>
        <input type="search" id="log-q" name="q" value="{{ request('q') }}" placeholder="Nomor, judul training, atau nama">
    </div>
    <div class="bl-field">
        <label for="log-event">Aktivitas</label>
        <select id="log-event" name="event">
            <option value="">Semua aktivitas</option>
            @foreach ($events as $k => $label)<option value="{{ $k }}" @selected(request('event') === $k)>{{ $label }}</option>@endforeach
        </select>
    </div>
    @if ($categories->isNotEmpty())
        <div class="bl-field">
            <label for="log-cat">Kategori</label>
            <select id="log-cat" name="category"><option value="">Semua kategori</option>@foreach ($categories as $c)<option value="{{ $c }}" @selected(request('category') === $c)>{{ $c }}</option>@endforeach</select>
        </div>
    @endif
    <div class="bl-field">
        <label for="log-from">Dari tanggal</label>
        <input type="date" id="log-from" name="from" value="{{ request('from') }}">
    </div>
    <div class="bl-field">
        <label for="log-until">Sampai tanggal</label>
        <input type="date" id="log-until" name="until" value="{{ request('until') }}">
    </div>
    <div class="bl-actions">
        <button type="submit" class="pr-btn">Terapkan</button>
        @if ($logFiltered)<a href="{{ route('training.index', ['tab' => 'activity']) }}" class="pr-btn">Reset</a>@endif
    </div>
</form>

@if ($activities->isEmpty())
    <div class="bl-empty"><p>{{ $logFiltered ? 'Tidak ada aktivitas yang cocok dengan filter ini.' : 'Belum ada aktivitas training tercatat.' }}</p></div>
@else
    <ol class="ba-log">
        @foreach ($activities as $a)
            <li class="is-{{ $a->event }}">
                <span class="ba-log-text">
                    <strong>{{ $events[$a->event] ?? $a->event }}</strong>:
                    {{ $a->description }}
                    @if ($a->subject)
                        <a href="{{ $a->subject->status === 'draft' ? route('training.edit', $a->subject_id) : route('training.show', $a->subject_id) }}">Buka {{ $a->subject->code }} {{ $a->subject->title }}</a>
                    @else
                        <span style="color:var(--pr-ink-2)">({{ $a->properties['code'] ?? 'training' }}, sudah dihapus)</span>
                    @endif
                    @if ($a->causer)
                        <small style="display:block;color:var(--pr-ink-2)">Oleh {{ $a->causer->employee?->employee_name ?? $a->causer->username ?? '-' }}</small>
                    @endif
                </span>
                <time datetime="{{ $a->created_at?->toIso8601String() }}">{{ $logDt($a->created_at) }}</time>
            </li>
        @endforeach
    </ol>
    @if ($activities->hasPages())<div class="ba-pager">{{ $activities->links() }}</div>@endif
@endif
