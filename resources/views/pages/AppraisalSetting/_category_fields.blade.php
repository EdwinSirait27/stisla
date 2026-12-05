@php $k = $c?->id ?? 'new'; @endphp
<div class="as-grid">
    <div><label for="cn-{{ $k }}">Nama kategori</label><input type="text" id="cn-{{ $k }}" name="name" maxlength="150" required class="emp-input" value="{{ $c?->name }}" placeholder="Mis. KEHANDALAN"></div>
    <div><label for="co-{{ $k }}">Urutan</label><input type="number" id="co-{{ $k }}" name="sort_order" min="0" max="9999" class="emp-input" value="{{ $c?->sort_order ?? 0 }}"></div>
</div>
<label class="as-check"><input type="hidden" name="supervisor_only" value="0"><input type="checkbox" name="supervisor_only" value="1" @checked($c?->supervisor_only)> Hanya supervisor (dinilai untuk karyawan yang punya bawahan)</label>
<label class="as-check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($c ? $c->is_active : true)> Aktif</label>
