{{--
    Tab Riwayat aktivitas (ManageBeritaAcara): seluruh aktivitas alur berita acara, terbaru dulu.
    Variabel: $activities (paginator Activity, dengan subject & causer.employee).
--}}
@php
    $events = \App\Http\Controllers\BeritaAcaraController::ACTIVITY_EVENTS;
    $logDt = fn($d) => $d ? $d->copy()->timezone(config('app.timezone'))->locale('id')->translatedFormat('d M Y, H:i') : '-';
    $logFiltered = request('q') || request('event') || request('from') || request('until');
@endphp
<div class="pr-panel-head">
    <div>
        <h2 class="pr-panel-title" id="ba-title">Riwayat aktivitas</h2>
        <span class="pr-panel-sub">{{ $activities->total() }} aktivitas{{ $logFiltered ? ' sesuai filter' : '' }} dari seluruh berita acara: pengajuan, persetujuan, pengembalian, pembatalan, dan kirim ulang email. Terbaru di atas.</span>
    </div>
</div>

<form method="GET" class="bl-filters" role="search" aria-label="Saring riwayat aktivitas">
    <input type="hidden" name="tab" value="activity">
    <div class="bl-field bl-grow">
        <label for="log-q">Cari</label>
        <input type="search" id="log-q" name="q" value="{{ request('q') }}" placeholder="Nomor berita acara atau nama">
    </div>
    <div class="bl-field">
        <label for="log-event">Aktivitas</label>
        <select id="log-event" name="event">
            <option value="">Semua aktivitas</option>
            @foreach ($events as $k => $label)<option value="{{ $k }}" @selected(request('event') === $k)>{{ $label }}</option>@endforeach
        </select>
    </div>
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
        @if ($logFiltered)<a href="{{ route('beritaacara.index', ['tab' => 'activity']) }}" class="pr-btn">Reset</a>@endif
    </div>
</form>

@if ($activities->isEmpty())
    <div class="bl-empty"><p>{{ $logFiltered ? 'Tidak ada aktivitas yang cocok dengan filter ini.' : 'Belum ada aktivitas berita acara tercatat.' }}</p></div>
@else
    <ol class="ba-log">
        @foreach ($activities as $a)
            <li class="is-{{ $a->event }}">
                <span class="ba-log-text">
                    <strong>{{ $events[$a->event] ?? $a->event }}</strong>:
                    {{ $a->description }}
                    @if ($a->subject)
                        <a href="{{ route('beritaacara.show', $a->subject_id) }}">Buka {{ $a->subject->document_number }}</a>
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
