@php $k = $f?->id ?? 'new'; @endphp
<div class="as-grid">
    <div>
        <label for="fc-{{ $k }}">Kategori</label>
        <select id="fc-{{ $k }}" name="category_id" class="emp-input" required>
            @foreach ($categories as $cat)<option value="{{ $cat->id }}" @selected($f?->category_id === $cat->id)>{{ $cat->name }}</option>@endforeach
        </select>
    </div>
    <div><label for="fn-{{ $k }}">Nama faktor</label><input type="text" id="fn-{{ $k }}" name="name" maxlength="150" required class="emp-input" value="{{ $f?->name }}" placeholder="Mis. KEHADIRAN"></div>
    <div><label for="fw-{{ $k }}">Bobot</label><input type="number" id="fw-{{ $k }}" name="weight" min="0.01" max="100" step="0.01" class="emp-input" value="{{ $f ? rtrim(rtrim(number_format($f->weight, 2, '.', ''), '0'), '.') : 1 }}"></div>
    <div><label for="fo-{{ $k }}">Urutan</label><input type="number" id="fo-{{ $k }}" name="sort_order" min="0" max="9999" class="emp-input" value="{{ $f?->sort_order ?? 0 }}"></div>
</div>
<div><label for="fd-{{ $k }}">Uraian faktor</label><input type="text" id="fd-{{ $k }}" name="description" maxlength="1000" class="emp-input" value="{{ $f?->description }}" placeholder="Mis. Tingkat kehadiran dan keterlambatan"></div>
<div class="as-levels">
    @foreach ($levelHeads as $i => $h)
        <div><label for="fl{{ $i + 1 }}-{{ $k }}">{{ $h }}</label><textarea id="fl{{ $i + 1 }}-{{ $k }}" name="level_{{ $i + 1 }}" maxlength="500" required class="ba-textarea">{{ $f?->{'level_' . ($i + 1)} }}</textarea></div>
    @endforeach
</div>
<label class="as-check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($f ? $f->is_active : true)> Aktif</label>
