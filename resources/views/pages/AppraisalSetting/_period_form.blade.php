{{-- Form periode (tambah kalau $p null, ubah kalau ada). --}}
@php $k = $p?->id ?? 'new'; @endphp
<form method="POST" action="{{ $p ? route('appraisalsetting.periods.update', $p->id) : route('appraisalsetting.periods.store') }}" class="as-form">
    @csrf
    @if ($p) @method('PUT') @endif
    <div class="as-grid">
        <div><label for="pn-{{ $k }}">Nama periode</label><input type="text" id="pn-{{ $k }}" name="name" maxlength="150" required class="emp-input" value="{{ $p?->name ?? old('name') }}" placeholder="Mis. Appraisal Maret 2026"></div>
        <div><label for="ps-{{ $k }}">Dibuka mulai tanggal</label><input type="date" id="ps-{{ $k }}" name="start_date" required class="emp-input" value="{{ $p?->start_date?->toDateString() ?? old('start_date') }}"></div>
        <div><label for="pe-{{ $k }}">Sampai tanggal</label><input type="date" id="pe-{{ $k }}" name="end_date" required class="emp-input" value="{{ $p?->end_date?->toDateString() ?? old('end_date') }}"></div>
        <div><label for="pf-{{ $k }}">Berlaku tanggal (opsional)</label><input type="date" id="pf-{{ $k }}" name="effective_date" class="emp-input" value="{{ $p?->effective_date?->toDateString() ?? old('effective_date') }}"></div>
    </div>
    <div><label for="pnote-{{ $k }}">Catatan</label><textarea id="pnote-{{ $k }}" name="note" maxlength="1000" class="ba-textarea">{{ $p?->note ?? old('note') }}</textarea></div>
    <label class="as-check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($p ? $p->is_active : true)> Aktif</label>
    <div class="as-actions">
        <button type="submit" class="pr-btn pr-btn-primary pr-btn-sm">{{ $p ? 'Simpan periode' : 'Tambah periode' }}</button>
        @if ($p && !$p->appraisals_count)
            <button type="submit" form="del-period-{{ $p->id }}" class="pr-btn pr-btn-sm ba-danger">Hapus periode</button>
        @endif
    </div>
</form>
@if ($p && !$p->appraisals_count)
    <form method="POST" action="{{ route('appraisalsetting.periods.destroy', $p->id) }}" id="del-period-{{ $p->id }}" data-confirm="Hapus periode {{ $p->name }}?">@csrf @method('DELETE')</form>
@endif
