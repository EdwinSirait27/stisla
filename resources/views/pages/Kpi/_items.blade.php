{{--
    Tabel indikator KPI. Variabel: $kpi (dengan items), $scales, $editable (bool).
    Saat editable, capaian & skor dihitung ulang langsung di browser (server tetap menghitung ulang saat disimpan).
--}}
@php
    $fmt = fn($v, $e = '-') => \App\Services\KpiService::fmt($v, $e);
    $cap = $kpi->period?->achievement_cap ?: 120;
@endphp
<div class="ap-table-wrap">
    <table class="ap-table kp-table" id="kp-items" data-cap="{{ $cap }}"
        data-scales='@json($scales->map(fn($s) => ['min' => (float) $s->min_achievement, 'score' => $s->score, 'label' => $s->label])->values())'>
        <thead>
            <tr>
                <th class="ap-num">No</th>
                <th>Indikator</th>
                <th class="kp-num">Bobot</th>
                <th class="kp-num">Target</th>
                <th class="kp-num">Realisasi</th>
                <th class="kp-num">Capaian</th>
                <th class="kp-num">Skor</th>
                <th class="kp-num">Skor x bobot</th>
                <th>Keterangan / bukti</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($kpi->items as $i => $item)
                @php $base = 'items[' . $item->id . ']'; @endphp
                <tr data-direction="{{ $item->direction }}" data-weight="{{ $item->weight }}">
                    <td class="ap-num">{{ $i + 1 }}</td>
                    <td class="ap-factor">
                        <strong>{{ $item->name }}</strong>
                        @if ($item->description)<span>{{ $item->description }}</span>@endif
                        <span class="kp-dir {{ $item->direction === 'lower' ? 'is-lower' : '' }}">{{ \App\Models\KpiTemplateItem::DIRECTIONS[$item->direction] }}, satuan {{ $item->unit }}</span>
                    </td>
                    <td class="kp-num">{{ $fmt($item->weight) }}%</td>
                    @if ($editable)
                        <td class="kp-num">
                            <label class="sr-only" for="t-{{ $item->id }}">Target {{ $item->name }}</label>
                            <input type="text" inputmode="decimal" id="t-{{ $item->id }}" name="{{ $base }}[target]" class="emp-input" data-target
                                value="{{ old('items.' . $item->id . '.target', $fmt($item->target, '')) }}" placeholder="0">
                        </td>
                        <td class="kp-num">
                            <label class="sr-only" for="a-{{ $item->id }}">Realisasi {{ $item->name }}</label>
                            <input type="text" inputmode="decimal" id="a-{{ $item->id }}" name="{{ $base }}[actual]" class="emp-input" data-actual
                                value="{{ old('items.' . $item->id . '.actual', $fmt($item->actual, '')) }}" placeholder="0">
                        </td>
                    @else
                        <td class="kp-num">{{ $fmt($item->target) }} <small>{{ $item->unit }}</small></td>
                        <td class="kp-num">{{ $fmt($item->actual) }} <small>{{ $item->unit }}</small></td>
                    @endif
                    <td class="kp-num" data-ach>{{ $item->achievement !== null ? $fmt($item->achievement) . '%' : '-' }}</td>
                    <td class="kp-num kp-score" data-score>{{ $item->score ?? '-' }}</td>
                    <td class="kp-num" data-weighted>{{ $item->score !== null ? $fmt(round($item->score * $item->weight / 100, 2)) : '-' }}</td>
                    <td>
                        @if ($editable)
                            <label class="sr-only" for="n-{{ $item->id }}">Keterangan {{ $item->name }}</label>
                            <textarea id="n-{{ $item->id }}" name="{{ $base }}[note]" maxlength="1000" class="ba-textarea" rows="1" placeholder="Opsional">{{ old('items.' . $item->id . '.note', $item->note) }}</textarea>
                        @else
                            <span class="ap-level-text">{{ $item->note ?: '-' }}</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr class="kp-foot">
                <td></td>
                <td>Total</td>
                <td class="kp-num">{{ $fmt($kpi->items->sum('weight')) }}%</td>
                <td colspan="4" class="kp-num">Nilai akhir (rata-rata skor tertimbang)</td>
                <td class="kp-num" id="kp-total">{{ $kpi->total_score !== null ? number_format($kpi->total_score, 2, ',', '.') : '-' }}</td>
                <td id="kp-grade">{{ $kpi->grade ?? '' }}</td>
            </tr>
        </tfoot>
    </table>
</div>
<div class="ap-total">
    <span>Skala skor (capaian dibatasi maksimal {{ $cap }}%):</span>
    <ul class="ap-grades" id="kp-scales">
        @foreach ($scales as $s)
            <li data-label="{{ $s->label }}" class="{{ $kpi->grade === $s->label ? 'is-on' : '' }}">&ge; {{ $fmt($s->min_achievement) }}% = {{ $s->score }} {{ $s->label }}</li>
        @endforeach
    </ul>
</div>

@if ($editable)
    @once
        @push('scripts')
            <script>
                (function () {
                    const table = document.getElementById('kp-items');
                    if (!table) return;
                    const cap = parseFloat(table.dataset.cap) || 120;
                    const scales = JSON.parse(table.dataset.scales).sort((a, b) => b.min - a.min);
                    // "1.500.000" / "95,5" / "95.5" -> angka (sama dengan KpiService::number)
                    const parse = v => {
                        v = (v || '').trim();
                        if (!v) return null;
                        if (/^-?[\d.]+(,\d+)?$/.test(v) && (v.includes(',') || (v.match(/\./g) || []).length > 1 || /\.\d{3}$/.test(v))) v = v.replace(/\./g, '').replace(',', '.');
                        const n = Number(v);
                        return Number.isFinite(n) ? n : NaN;
                    };
                    const fmt = n => n.toLocaleString('id-ID', { maximumFractionDigits: 2 });
                    const recalc = () => {
                        let sum = 0, weights = 0, complete = true;
                        table.querySelectorAll('tbody tr').forEach(tr => {
                            const t = parse(tr.querySelector('[data-target]').value), a = parse(tr.querySelector('[data-actual]').value);
                            const w = parseFloat(tr.dataset.weight);
                            let ach = null;
                            if (t !== null && a !== null && !isNaN(t) && !isNaN(a)) {
                                ach = tr.dataset.direction === 'higher' ? (t > 0 ? a / t * 100 : (a > 0 ? cap : 100)) : (a > 0 ? t / a * 100 : cap);
                                ach = Math.round(Math.min(Math.max(ach, 0), cap) * 100) / 100;
                            }
                            const score = ach === null ? null : (scales.find(s => ach >= s.min) || scales[scales.length - 1]).score;
                            tr.querySelector('[data-ach]').textContent = ach === null ? '-' : fmt(ach) + '%';
                            tr.querySelector('[data-score]').textContent = score ?? '-';
                            tr.querySelector('[data-weighted]').textContent = score === null ? '-' : fmt(Math.round(score * w) / 100);
                            if (score === null) complete = false; else { sum += score * w; weights += w; }
                        });
                        const total = complete && weights ? Math.round(sum / weights * 100) / 100 : null;
                        document.getElementById('kp-total').textContent = total === null ? '-' : total.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                        const grade = total === null ? null : scales.slice().sort((x, y) => Math.abs(x.score - total) - Math.abs(y.score - total))[0].label;
                        document.getElementById('kp-grade').textContent = grade || '';
                        document.querySelectorAll('#kp-scales li').forEach(li => li.classList.toggle('is-on', li.dataset.label === grade));
                    };
                    table.addEventListener('input', recalc);
                    recalc();
                })();
            </script>
        @endpush
    @endonce
@endif
