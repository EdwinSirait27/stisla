{{-- Form template KPI per position (tambah kalau $t null). Baris indikator bisa ditambah/hapus; total bobot harus 100. --}}
@php
    $k = $t?->id ?? 'new';
    $fmt = fn($v) => \App\Services\KpiService::fmt($v, '');
    $rows = $t ? $t->items->map(fn($i) => ['name' => $i->name, 'description' => $i->description, 'unit' => $i->unit, 'direction' => $i->direction, 'weight' => $fmt($i->weight), 'default_target' => $fmt($i->default_target)])->all()
              : (old('position_id') ? old('items', []) : []);
    if (!$rows) $rows = [['name' => '', 'description' => '', 'unit' => '%', 'direction' => 'higher', 'weight' => '', 'default_target' => '']];
@endphp
<form method="POST" action="{{ $t ? route('kpisetting.templates.update', $t->id) : route('kpisetting.templates.store') }}" class="as-form" data-template-form>
    @csrf
    @if ($t) @method('PUT') @endif
    @unless ($t)
        <div class="as-grid">
            <div>
                <label for="tp-{{ $k }}">Position</label>
                <select id="tp-{{ $k }}" name="position_id" class="emp-input" required>
                    <option value="">Pilih position</option>
                    @foreach ($positions as $pos)<option value="{{ $pos->id }}" @selected(old('position_id') === $pos->id)>{{ $pos->name }}</option>@endforeach
                </select>
            </div>
        </div>
    @endunless
    <div class="ap-table-wrap">
        <table class="ap-table" style="min-width:900px">
            <thead><tr><th>Indikator</th><th>Uraian / cara hitung</th><th style="width:90px">Satuan</th><th style="width:190px">Arah</th><th style="width:90px">Bobot %</th><th style="width:120px">Target bawaan</th><th style="width:60px"></th></tr></thead>
            <tbody data-rows>
                @foreach ($rows as $i => $r)
                    <tr>
                        <td><input type="text" name="items[{{ $i }}][name]" value="{{ $r['name'] ?? '' }}" maxlength="150" class="emp-input" required aria-label="Nama indikator" placeholder="Mis. Pencapaian sales"></td>
                        <td><input type="text" name="items[{{ $i }}][description]" value="{{ $r['description'] ?? '' }}" maxlength="1000" class="emp-input" aria-label="Uraian" placeholder="Opsional"></td>
                        <td><input type="text" name="items[{{ $i }}][unit]" value="{{ $r['unit'] ?? '' }}" maxlength="30" class="emp-input" required aria-label="Satuan" list="kpi-units"></td>
                        <td>
                            <select name="items[{{ $i }}][direction]" class="emp-input" aria-label="Arah">
                                @foreach (\App\Models\KpiTemplateItem::DIRECTIONS as $dk => $dl)<option value="{{ $dk }}" @selected(($r['direction'] ?? 'higher') === $dk)>{{ $dl }}</option>@endforeach
                            </select>
                        </td>
                        <td><input type="number" name="items[{{ $i }}][weight]" value="{{ str_replace(',', '.', $r['weight'] ?? '') }}" min="0.01" max="100" step="0.01" class="emp-input" required aria-label="Bobot" data-weight></td>
                        <td><input type="text" inputmode="decimal" name="items[{{ $i }}][default_target]" value="{{ $r['default_target'] ?? '' }}" maxlength="30" class="emp-input" aria-label="Target bawaan" placeholder="Opsional"></td>
                        <td><button type="button" class="pr-btn pr-btn-sm" data-remove-row aria-label="Hapus indikator">Hapus</button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="as-actions">
        <button type="button" class="pr-btn pr-btn-sm" data-add-row><i class="fas fa-plus" aria-hidden="true"></i> Tambah indikator</button>
        <span class="as-tag" data-weight-total>Total bobot 0%</span>
    </div>
    <div><label for="tn-{{ $k }}">Catatan</label><textarea id="tn-{{ $k }}" name="note" maxlength="1000" class="ba-textarea">{{ $t?->note ?? old('note') }}</textarea></div>
    <label class="as-check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($t ? $t->is_active : true)> Aktif (dipakai untuk KPI baru)</label>
    <div class="as-actions">
        <button type="submit" class="pr-btn pr-btn-primary pr-btn-sm">{{ $t ? 'Simpan template' : 'Tambah template' }}</button>
        @if ($t)<button type="submit" form="del-tpl-{{ $t->id }}" class="pr-btn pr-btn-sm ba-danger">Hapus template</button>@endif
    </div>
</form>
@if ($t)
    <form method="POST" action="{{ route('kpisetting.templates.destroy', $t->id) }}" id="del-tpl-{{ $t->id }}" data-confirm="Hapus template KPI {{ $t->position?->name }}? KPI yang sudah dibuat tidak berubah.">@csrf @method('DELETE')</form>
@endif
