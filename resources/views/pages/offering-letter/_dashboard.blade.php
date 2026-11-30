{{--
    Pengingat offering letter untuk dashboard: yang sedang menunggu persetujuan saya (approver yang mendapat giliran).
    Hanya tampil kalau ada. Approver sering tidak punya menu Offering Letters, jadi ini jalan masuknya.
--}}
@php
    $olMe = auth()->user()?->employee;
    $olTurn = collect();
    if ($olMe && auth()->user()->can('ApprovalOfferingLetter')) {
        try {
            $olTurn = \App\Services\OfferingLetterService::myTurnQuery($olMe)->with('company:id,name')
                ->orderBy('submitted_at')->limit(5)->get();
        } catch (\Throwable $e) {
            // tabel belum dimigrasi
        }
    }
@endphp

@if ($olTurn->isNotEmpty())
    <section class="pr-panel ol-dash" aria-labelledby="ol-dash-title">
        <div class="pr-panel-head">
            <div>
                <h2 class="pr-panel-title" id="ol-dash-title">Offering letter menunggu persetujuan Anda</h2>
                <span class="pr-panel-sub">{{ $olTurn->count() }} offering letter. Periksa penempatan dan gaji yang ditawarkan sebelum menyetujui.</span>
            </div>
            <a href="{{ route('offeringletter.index', ['view' => 'my_turn']) }}" class="pr-link">Lihat semua</a>
        </div>
        @foreach ($olTurn as $ol)
            <article class="pr-appr">
                <div class="pr-appr-main">
                    <span class="pr-appr-name">{{ $ol->candidate_name }}</span>
                    <span class="pr-appr-meta">{{ $ol->letter_number }}, {{ $ol->letter_type }}, {{ $ol->company?->name }}. Bergabung {{ $ol->join_date?->locale('id')->translatedFormat('d M Y') }}.</span>
                </div>
                <div class="pr-appr-actions">
                    <a href="{{ route('offeringletter.show', $ol->id) }}" class="pr-btn pr-btn-sm pr-btn-primary">Periksa dan setujui</a>
                </div>
            </article>
        @endforeach
    </section>
    @once
        @push('styles')
            <style>
                /* Mandiri: dashboard karyawan tidak memuat gaya pr-appr */
                .ol-dash .pr-appr { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--pr-space-md); padding: var(--pr-space-sm) var(--pr-space-lg); border-bottom: 1px solid var(--pr-rule); border-left: 3px solid var(--pr-warn); }
                .ol-dash .pr-appr:last-of-type { border-bottom: 0; }
                .ol-dash .pr-appr-main { flex: 1; min-width: 0; }
                .ol-dash .pr-appr-name { display: block; font-size: var(--pr-text-md); font-weight: 700; color: var(--pr-ink); }
                .ol-dash .pr-appr-meta { display: block; font-size: var(--pr-text-sm); color: var(--pr-ink-2); }
                .ol-dash .pr-appr-actions { display: flex; gap: var(--pr-space-xs); flex-shrink: 0; }
                @media (max-width: 40rem) { .ol-dash .pr-appr { flex-direction: column; padding-left: var(--pr-space-md); padding-right: var(--pr-space-md); } }
            </style>
        @endpush
    @endonce
@endif
