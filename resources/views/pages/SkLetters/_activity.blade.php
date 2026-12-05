{{--
    Riwayat aktivitas seluruh SK (ManageSkLetters), terbaru dulu.
    Variabel: $activities (paginator Activity, dengan subject & causer.employee), $companies.
--}}
@php
    $events = \App\Http\Controllers\SkLetterController::ACTIVITY_EVENTS;
    $logDt = fn($d) => $d ? $d->copy()->timezone(config('app.timezone'))->locale('id')->translatedFormat('d M Y, H:i') : '-';
    $logFiltered = request('q') || request('event') || request('company') || request('from') || request('until');
@endphp
<section class="pr-panel" aria-labelledby="sk-log-title">
    <div class="pr-panel-head">
        <div>
            <h2 class="pr-panel-title" id="sk-log-title">Riwayat aktivitas</h2>
            <span class="pr-panel-sub">{{ number_format($activities->total(), 0, ',', '.') }} aktivitas{{ $logFiltered ? ' sesuai filter' : '' }} dari seluruh SK: pengajuan, persetujuan, pengembalian, pembatalan, dan penerapan ke data karyawan. Terbaru di atas.</span>
        </div>
    </div>

    <form method="GET" action="{{ route('SkLetters') }}" class="sk-filters sk-activity-filters" aria-label="Saring riwayat aktivitas">
        <input type="hidden" name="view" value="activity">
        <div>
            <label for="log-q">Cari</label>
            <input type="search" id="log-q" name="q" value="{{ request('q') }}" placeholder="Nomor SK atau nama">
        </div>
        <div>
            <label for="log-event">Aktivitas</label>
            <select id="log-event" name="event">
                <option value="">Semua aktivitas</option>
                @foreach ($events as $k => $label)<option value="{{ $k }}" @selected(request('event') === $k)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="log-company">Perusahaan</label>
            <select id="log-company" name="company">
                <option value="">Semua perusahaan</option>
                @foreach ($companies as $id => $name)<option value="{{ $id }}" @selected(request('company') === $id)>{{ $name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="log-from">Dari tanggal</label>
            <input type="date" id="log-from" name="from" value="{{ request('from') }}">
        </div>
        <div>
            <label for="log-until">Sampai tanggal</label>
            <input type="date" id="log-until" name="until" value="{{ request('until') }}">
        </div>
        <div style="display:flex;gap:var(--pr-space-xs);align-items:end">
            <button type="submit" class="pr-btn">Terapkan</button>
            @if ($logFiltered)<a href="{{ route('SkLetters', ['view' => 'activity']) }}" class="pr-btn">Reset</a>@endif
        </div>
    </form>

    @if ($activities->isEmpty())
        <p class="sk-empty" style="padding:var(--pr-space-md) var(--pr-space-lg)">{{ $logFiltered ? 'Tidak ada aktivitas yang cocok dengan filter ini.' : 'Belum ada aktivitas SK tercatat. Aktivitas tercatat mulai dari pengajuan SK.' }}</p>
    @else
        <ol class="sk-log">
            @foreach ($activities as $a)
                <li>
                    <strong style="color:var(--pr-ink)">{{ $events[$a->event] ?? $a->event }}</strong>:
                    {{ $a->description }}
                    @if ($a->subject)
                        <a href="{{ route('SkLetters.show', $a->subject_id) }}">Buka {{ $a->subject->sk_number }}</a>
                    @endif
                    <time datetime="{{ $a->created_at?->toIso8601String() }}">
                        {{ $logDt($a->created_at) }}@if ($a->causer), oleh {{ $a->causer->employee?->employee_name ?? $a->causer->username ?? '-' }}@endif
                    </time>
                </li>
            @endforeach
        </ol>
        @if ($activities->hasPages())<div style="padding:0 var(--pr-space-lg) var(--pr-space-md)">{{ $activities->links() }}</div>@endif
    @endif
</section>
