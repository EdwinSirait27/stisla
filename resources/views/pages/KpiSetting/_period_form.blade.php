{{-- Form periode KPI (tambah kalau $p null, ubah kalau ada). --}}
@php $k = $p?->id ?? 'new'; @endphp
<form method="POST" action="{{ $p ? route('kpisetting.periods.update', $p->id) : route('kpisetting.periods.store') }}" class="as-form">
    @csrf
    @if ($p) @method('PUT') @endif
    <div class="as-grid">
        <div><label for="pn-{{ $k }}">Nama periode</label><input type="text" id="pn-{{ $k }}" name="name" maxlength="150" required class="emp-input" value="{{ $p?->name ?? old('name') }}" placeholder="Mis. KPI Q1 2027"></div>
        <div><label for="ps-{{ $k }}">Periode kinerja mulai</label><input type="date" id="ps-{{ $k }}" name="start_date" required class="emp-input" value="{{ $p?->start_date?->toDateString() ?? old('start_date') }}"></div>
        <div><label for="pe-{{ $k }}">Sampai</label><input type="date" id="pe-{{ $k }}" name="end_date" required class="emp-input" value="{{ $p?->end_date?->toDateString() ?? old('end_date') }}"></div>
        <div><label for="pu-{{ $k }}">Batas pengisian & pengajuan</label><input type="date" id="pu-{{ $k }}" name="submit_until" required class="emp-input" value="{{ $p?->submit_until?->toDateString() ?? old('submit_until') }}"></div>
        <div><label for="pc-{{ $k }}">Capaian maksimal dihitung (%)</label><input type="number" id="pc-{{ $k }}" name="achievement_cap" required min="100" max="300" step="1" class="emp-input" value="{{ $p?->achievement_cap ?? old('achievement_cap', 120) }}"></div>
    </div>
    <div><label for="pnote-{{ $k }}">Catatan</label><textarea id="pnote-{{ $k }}" name="note" maxlength="1000" class="ba-textarea">{{ $p?->note ?? old('note') }}</textarea></div>
    <label class="as-check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($p ? $p->is_active : true)> Aktif</label>
    <div class="as-actions">
        <button type="submit" class="pr-btn pr-btn-primary pr-btn-sm">{{ $p ? 'Simpan periode' : 'Tambah periode' }}</button>
        @if ($p && !$p->kpis_count)
            <button type="submit" form="del-period-{{ $p->id }}" class="pr-btn pr-btn-sm ba-danger">Hapus periode</button>
        @endif
    </div>
</form>
@if ($p && !$p->kpis_count)
    <form method="POST" action="{{ route('kpisetting.periods.destroy', $p->id) }}" id="del-period-{{ $p->id }}" data-confirm="Hapus periode {{ $p->name }}?">@csrf @method('DELETE')</form>
@endif
