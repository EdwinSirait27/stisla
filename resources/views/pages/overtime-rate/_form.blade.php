{{--
    Form rate lembur. $r = rate yang diubah (null = tambah), $target = company|employee,
    $companyId = company tetap (tambah rate company dari kartunya), $employees = daftar karyawan (tambah pengecualian).
--}}
@php
    $k = $r?->id ?? ('new-' . ($companyId ?? $target));
    $num = fn($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $method = $r?->method ?? 'flat';
    $hMethod = $r?->holiday_method ?? 'same';
@endphp
<form method="POST" action="{{ $r ? route('toilsetting.rates.update', $r->id) : route('toilsetting.rates.store') }}" class="as-form" data-rate-form>
    @csrf
    @if ($r) @method('PUT') @else <input type="hidden" name="target" value="{{ $target }}"> @endif
    @if (!$r && $target === 'company')<input type="hidden" name="company_id" value="{{ $companyId }}">@endif
    <div class="as-grid">
        @if (!$r && $target === 'employee')
            <div style="grid-column:1/-1">
                <label for="re-{{ $k }}">Karyawan</label>
                <select id="re-{{ $k }}" name="employee_id" class="emp-input otr-person" required>
                    <option value="">Pilih karyawan</option>
                    @foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->employee_name }}{{ $e->employee_pengenal ? ' (' . $e->employee_pengenal . ')' : '' }}</option>@endforeach
                </select>
            </div>
        @endif
        <div><label for="rf-{{ $k }}">Berlaku mulai tanggal</label><input type="date" id="rf-{{ $k }}" name="effective_from" required class="emp-input" value="{{ $r?->effective_from?->toDateString() ?? today()->toDateString() }}"></div>
        <div><label for="rr-{{ $k }}">Rate per jam (Rp)</label><input type="number" id="rr-{{ $k }}" name="rate_per_hour" required min="0" max="10000000" step="1" class="emp-input" value="{{ $r ? $num($r->rate_per_hour) : '' }}" data-rate></div>
        <div>
            <label for="rm-{{ $k }}">Metode hitung</label>
            <select id="rm-{{ $k }}" name="method" class="emp-input" data-method>
                @foreach (\App\Models\OvertimeRate::METHODS as $mk => $ml)<option value="{{ $mk }}" @selected($method === $mk)>{{ $ml }}</option>@endforeach
            </select>
        </div>
    </div>
    <div class="as-grid" data-tiered @if ($method !== 'tiered') hidden @endif>
        <div><label for="rh-{{ $k }}">Jam pertama</label><input type="number" id="rh-{{ $k }}" name="first_hours" min="0.5" max="24" step="0.5" class="emp-input" value="{{ $num($r?->first_hours ?? 1) }}" data-first-hours></div>
        <div><label for="r1-{{ $k }}">Pengali jam pertama</label><input type="number" id="r1-{{ $k }}" name="first_multiplier" min="1" max="10" step="0.05" class="emp-input" value="{{ $num($r?->first_multiplier ?? 1.5) }}" data-first-mult></div>
        <div><label for="r2-{{ $k }}">Pengali jam berikutnya</label><input type="number" id="r2-{{ $k }}" name="next_multiplier" min="1" max="10" step="0.05" class="emp-input" value="{{ $num($r?->next_multiplier ?? 2) }}" data-next-mult></div>
    </div>
    <fieldset class="otr-holiday">
        <legend>Lembur di hari libur</legend>
        <div class="as-grid">
            <div>
                <label for="hm-{{ $k }}">Perhitungan hari libur</label>
                <select id="hm-{{ $k }}" name="holiday_method" class="emp-input" data-holiday-method>
                    @foreach (\App\Models\OvertimeRate::HOLIDAY_METHODS as $hk => $hl)<option value="{{ $hk }}" @selected($hMethod === $hk)>{{ $hl }}</option>@endforeach
                </select>
            </div>
            <div data-holiday @if ($hMethod !== 'tiered') hidden @endif>
                <span class="otr-label">Berlaku di roster</span>
                <label class="as-check"><input type="hidden" name="holiday_on_off" value="0"><input type="checkbox" name="holiday_on_off" value="1" @checked($r?->holiday_on_off ?? true)> Off (hari libur mingguan)</label>
                <label class="as-check"><input type="hidden" name="holiday_on_public" value="0"><input type="checkbox" name="holiday_on_public" value="1" @checked($r?->holiday_on_public ?? true)> Public Holiday</label>
            </div>
        </div>
        <div class="as-grid" data-holiday @if ($hMethod !== 'tiered') hidden @endif>
            <div><label for="hh1-{{ $k }}">Jam tingkat 1</label><input type="number" id="hh1-{{ $k }}" name="holiday_first_hours" min="0.5" max="24" step="0.5" class="emp-input" value="{{ $num($r?->holiday_first_hours ?? 8) }}" data-h1></div>
            <div><label for="hm1-{{ $k }}">Pengali tingkat 1</label><input type="number" id="hm1-{{ $k }}" name="holiday_first_multiplier" min="1" max="10" step="0.05" class="emp-input" value="{{ $num($r?->holiday_first_multiplier ?? 2) }}" data-hm1></div>
            <div><label for="hh2-{{ $k }}">Jam tingkat 2</label><input type="number" id="hh2-{{ $k }}" name="holiday_second_hours" min="0" max="24" step="0.5" class="emp-input" value="{{ $num($r?->holiday_second_hours ?? 1) }}" data-h2></div>
            <div><label for="hm2-{{ $k }}">Pengali tingkat 2</label><input type="number" id="hm2-{{ $k }}" name="holiday_second_multiplier" min="1" max="10" step="0.05" class="emp-input" value="{{ $num($r?->holiday_second_multiplier ?? 3) }}" data-hm2></div>
            <div><label for="hm3-{{ $k }}">Pengali jam sisanya</label><input type="number" id="hm3-{{ $k }}" name="holiday_next_multiplier" min="1" max="10" step="0.05" class="emp-input" value="{{ $num($r?->holiday_next_multiplier ?? 4) }}" data-hm3></div>
        </div>
        <p class="otr-hint" data-holiday @if ($hMethod !== 'tiered') hidden @endif>Acuan PP 35/2021: 5 hari kerja seminggu = 8 jam pertama 2x, jam ke-9 3x, jam ke-10 dan seterusnya 4x. 6 hari kerja = 7 jam pertama 2x, jam ke-8 3x, sisanya 4x. Hari libur dibaca dari roster karyawan di tanggal lembur.</p>
    </fieldset>
    <div><label for="rn-{{ $k }}">Catatan</label><input type="text" id="rn-{{ $k }}" name="note" maxlength="500" class="emp-input" value="{{ $r?->note }}" placeholder="Opsional, mis. dasar SK atau kebijakan"></div>
    <p class="otr-preview" data-preview aria-live="polite"></p>
    <div class="as-actions">
        <button type="submit" class="pr-btn pr-btn-primary pr-btn-sm">{{ $r ? 'Simpan rate' : 'Tambah rate' }}</button>
        @if ($r)<button type="submit" form="del-rate-{{ $r->id }}" class="pr-btn pr-btn-sm ba-danger">Hapus rate</button>@endif
    </div>
</form>
@if ($r)
    <form method="POST" action="{{ route('toilsetting.rates.destroy', $r->id) }}" id="del-rate-{{ $r->id }}"
        data-confirm="Hapus rate {{ $r->target_label }} yang berlaku mulai {{ $r->effective_from->locale('id')->translatedFormat('j F Y') }}? Lembur sejak tanggal itu akan memakai rate sebelumnya (kalau ada) saat payroll di-generate.">@csrf @method('DELETE')</form>
@endif
