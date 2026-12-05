{{--
    Riwayat aktivitas seluruh kontrak (ManageContracts), terbaru dulu. Nominal gaji tidak pernah ditulis di log.
    Variabel: $activities (paginator Activity, dengan subject.employee & causer.employee), $companies.
--}}
@php
    $events = \App\Http\Controllers\ContractController::ACTIVITY_EVENTS;
    $logDt = fn($d) => $d ? $d->copy()->timezone(config('app.timezone'))->locale('id')->translatedFormat('d M Y, H:i') : '-';
    $logFiltered = request('q') || request('event') || request('company') || request('from') || request('until');
@endphp
<section class="pr-panel" aria-labelledby="ct-log-title">
    <div class="pr-panel-head">
        <div>
            <h2 class="pr-panel-title" id="ct-log-title">Riwayat aktivitas</h2>
            <span class="pr-panel-sub">{{ number_format($activities->total(), 0, ',', '.') }} aktivitas{{ $logFiltered ? ' sesuai filter' : '' }} dari seluruh kontrak: dibuat, diubah (termasuk diajukan, disetujui, dikembalikan, diakhiri), dan dihapus. Nominal gaji tidak ditampilkan. Terbaru di atas.</span>
        </div>
    </div>

    <form method="GET" action="{{ route('contract') }}" class="sk-filters ct-activity-filters" aria-label="Saring riwayat aktivitas" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,170px),1fr))">
        <input type="hidden" name="tab" value="activity">
        <div>
            <label for="log-q">Cari</label>
            <input type="search" id="log-q" name="q" value="{{ request('q') }}" placeholder="Nama karyawan, NIP, atau keterangan">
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
            @if ($logFiltered)<a href="{{ route('contract', ['tab' => 'activity']) }}" class="pr-btn">Reset</a>@endif
        </div>
    </form>

    @if ($activities->isEmpty())
        <p class="sk-empty" style="padding:var(--pr-space-md) var(--pr-space-lg)">{{ $logFiltered ? 'Tidak ada aktivitas yang cocok dengan filter ini.' : 'Belum ada aktivitas kontrak tercatat.' }}</p>
    @else
        <ol class="sk-log">
            @foreach ($activities as $a)
                <li>
                    <strong style="color:var(--pr-ink)">{{ ['created' => 'Dibuat', 'updated' => 'Diubah', 'deleted' => 'Dihapus'][$a->event] ?? $a->event }}</strong>:
                    {{ $a->description }}
                    @if ($a->subject)
                        <a href="{{ route('showcontract', $a->subject_id) }}">Buka kontrak {{ $a->subject->employee?->employee_name }}</a>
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
