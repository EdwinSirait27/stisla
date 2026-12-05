{{--
    Riwayat aktivitas seluruh offering letter (ManageOfferingLetter), terbaru dulu.
    Variabel: $activities (paginator Activity, dengan subject & causer.employee), $companies.
--}}
@php
    $events = \App\Http\Controllers\OfferingLetterController::ACTIVITY_EVENTS;
    $logDt = fn($d) => $d ? $d->copy()->timezone(config('app.timezone'))->locale('id')->translatedFormat('d M Y, H:i') : '-';
    $logFiltered = request('q') || request('event') || request('company') || request('from') || request('until');
@endphp
<form method="GET" action="{{ route('offeringletter.index') }}" class="sk-filters" aria-label="Saring riwayat aktivitas">
    <input type="hidden" name="view" value="activity">
    <div style="grid-column: span 2">
        <label for="log-q">Cari</label>
        <input type="search" id="log-q" name="q" value="{{ request('q') }}" placeholder="Nomor surat, nama kandidat, atau approver">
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
    <div class="pr-actions">
        <button type="submit" class="pr-btn">Terapkan</button>
        @if ($logFiltered)<a href="{{ route('offeringletter.index', ['view' => 'activity']) }}" class="pr-btn">Hapus filter</a>@endif
    </div>
</form>

@if ($activities->isEmpty())
    <div class="sk-empty">{{ $logFiltered ? 'Tidak ada aktivitas yang cocok dengan filter.' : 'Belum ada aktivitas offering letter tercatat.' }}</div>
@else
    <ol class="sk-log">
        @foreach ($activities as $a)
            <li>
                <strong style="color:var(--pr-ink)">{{ $events[$a->event] ?? $a->event }}</strong>:
                {{ $a->description }}
                @if ($a->subject)
                    <a href="{{ route('offeringletter.show', $a->subject_id) }}">Buka {{ $a->subject->letter_number }}</a>
                @endif
                <time datetime="{{ $a->created_at?->toIso8601String() }}">
                    {{ $logDt($a->created_at) }}@if ($a->causer), oleh {{ $a->causer->employee?->employee_name ?? $a->causer->username ?? '-' }}@endif
                </time>
            </li>
        @endforeach
    </ol>
    @if ($activities->hasPages())<div class="ol-pages">{{ $activities->links() }}</div>@endif
@endif
