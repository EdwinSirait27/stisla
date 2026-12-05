{{-- Daftar rate (terbaru dulu) satu sasaran, masing-masing bisa dibuka untuk diubah. $rows, $today --}}
<ul class="as-list otr-rows">
    @foreach ($rows as $r)
        @php
            $state = $r->effective_from->toDateString() > $today ? 'future' : ($r->id === $rows->first(fn($x) => $x->effective_from->toDateString() <= $today)?->id ? 'current' : 'past');
        @endphp
        <li>
            <details class="as-item">
                <summary>
                    <span>
                        <span class="as-name">{{ \App\Services\OvertimeRateService::describe($r) }}</span>
                        <span class="as-meta">Berlaku mulai {{ $r->effective_from->locale('id')->translatedFormat('j F Y') }}{{ $r->note ? '. ' . $r->note : '' }}</span>
                    </span>
                    <span class="as-tags">
                        @if ($state === 'current')<span class="as-tag is-on">Berlaku sekarang</span>
                        @elseif ($state === 'future')<span class="as-tag is-warn">Akan berlaku</span>
                        @else<span class="as-tag">Riwayat</span>@endif
                    </span>
                </summary>
                @include('pages.overtime-rate._form', ['r' => $r, 'target' => $r->employee_id ? 'employee' : 'company', 'companyId' => null])
            </details>
        </li>
    @endforeach
</ul>
