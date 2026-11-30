{{--
    Form titik absen (buat & ubah). Variabel: $point (null saat buat), $employees, $assigned, $activities (edit)
--}}
@php
    $isEdit = (bool) $point;
    $req = '<span class="emp-req" aria-hidden="true">*</span>';
    $v = fn($f, $d = null) => old($f, $isEdit ? $point->{$f} : $d);
    $selected = collect(old('employee_ids', $assigned))->all();
    $typeLabels = \App\Models\Employee::getAttendanceTypeLabels();
@endphp

@if ($errors->any())
    <div class="emp-errors" role="alert">
        <strong>Belum bisa disimpan.</strong>
        <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<form id="ap-form" method="POST" action="{{ $isEdit ? route('attendancepoint.update', $point->id) : route('attendancepoint.store') }}" novalidate>
    @csrf
    @if ($isEdit) @method('PUT') @endif

    <section class="pr-panel" aria-labelledby="h-data">
        <div class="pr-panel-head"><div>
            <h2 class="pr-panel-title" id="h-data">Titik</h2>
            <span class="pr-panel-sub">Tanda {!! $req !!} wajib diisi.</span>
        </div></div>
        <div class="emp-fields sk-fields-3">
            <div class="emp-field">
                <label for="name">Nama titik {!! $req !!}</label>
                <input type="text" id="name" name="name" class="emp-input" maxlength="255" required value="{{ $v('name') }}" placeholder="Mis. Proyek Villa Canggu">
            </div>
            <div class="emp-field" style="grid-column: span 2">
                <label for="address">Alamat</label>
                <input type="text" id="address" name="address" class="emp-input" maxlength="255" value="{{ $v('address') }}" placeholder="Opsional, untuk memudahkan karyawan">
            </div>
        </div>
    </section>

    <section class="pr-panel" aria-labelledby="h-map">
        <div class="pr-panel-head"><div>
            <h2 class="pr-panel-title" id="h-map">Lokasi dan radius {!! $req !!}</h2>
            <span class="pr-panel-sub">Klik peta atau geser penanda. Bisa juga tempel "lat, lng" dari Google Maps ke kolom latitude.</span>
        </div></div>
        <div id="ap-map" class="ap-map" tabindex="0" aria-label="Peta untuk memilih titik absen"></div>
        <p class="ap-map-state" id="geo-state" aria-live="polite"></p>
        <div class="ap-coords">
            <div class="emp-field">
                <label for="latitude">Latitude {!! $req !!}</label>
                <input type="text" inputmode="decimal" id="latitude" name="latitude" class="emp-input" required value="{{ $v('latitude') }}" placeholder="-8.6500000">
            </div>
            <div class="emp-field">
                <label for="longitude">Longitude {!! $req !!}</label>
                <input type="text" inputmode="decimal" id="longitude" name="longitude" class="emp-input" required value="{{ $v('longitude') }}" placeholder="115.2167000">
            </div>
            <div class="emp-field">
                <label for="radius">Radius (meter) {!! $req !!}</label>
                <input type="number" id="radius" name="radius" class="emp-input" min="20" max="5000" step="10" required value="{{ $v('radius', 100) }}">
                <span class="emp-help">Minimal 20 m. Akurasi GPS HP biasanya 5–20 m.</span>
            </div>
        </div>
    </section>

    <section class="pr-panel" aria-labelledby="h-emp">
        <div class="pr-panel-head"><div>
            <h2 class="pr-panel-title" id="h-emp">Karyawan yang boleh absen di sini</h2>
            <span class="pr-panel-sub">Hanya karyawan bertipe absen <strong>{{ $typeLabels[\App\Models\Employee::ATTENDANCE_LOCATION_FLEXIBLE] ?? 'Titik absen' }}</strong>. Ubah tipe absen karyawan di data karyawan.</span>
        </div></div>
        <div class="emp-fields">
            <div class="emp-field">
                <label for="employee_ids">Karyawan</label>
                <select id="employee_ids" name="employee_ids[]" multiple data-placeholder="Cari nama atau NIP">
                    @foreach ($employees as $e)
                        @php
                            $others = $e->attendancePoints->where('id', '!=', $point?->id)->pluck('name');
                            $wrongType = $e->attendance_type !== \App\Models\Employee::ATTENDANCE_LOCATION_FLEXIBLE;
                        @endphp
                        <option value="{{ $e->id }}" @selected(in_array($e->id, $selected, true))>
                            {{ $e->employee_name }}{{ $e->employee_pengenal ? ' (' . $e->employee_pengenal . ')' : '' }}{{ $e->company ? ', ' . $e->company->name : '' }}{{ $others->isNotEmpty() ? ', juga di ' . $others->implode(', ') : '' }}{{ $wrongType ? ' — tipe absen sudah bukan titik absen' : '' }}
                        </option>
                    @endforeach
                </select>
                <span class="emp-help">{{ $employees->isEmpty() ? 'Belum ada karyawan bertipe titik absen.' : 'Satu karyawan boleh punya beberapa titik; ia bisa absen di titik mana pun miliknya.' }}</span>
            </div>
            <label class="ap-check"><input type="checkbox" name="is_active" value="1" @checked($v('is_active', true))> Aktif, bisa dipakai absen</label>
            <div class="emp-field">
                <label for="notes">Catatan internal</label>
                <textarea id="notes" name="notes" class="emp-input" rows="2" maxlength="1000">{{ $v('notes') }}</textarea>
            </div>
        </div>
    </section>

    @if ($isEdit && ($activities ?? collect())->isNotEmpty())
        <section class="pr-panel" aria-labelledby="h-log">
            <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="h-log">Riwayat</h2></div></div>
            <ol class="sk-log">
                @foreach ($activities as $a)<li>{{ $a->description }}<time datetime="{{ $a->created_at?->toIso8601String() }}">{{ $a->created_at?->timezone(config('app.timezone'))->locale('id')->translatedFormat('d M Y, H:i') }}</time></li>@endforeach
            </ol>
        </section>
    @endif

    <div class="sk-savebar">
        <span class="sk-savebar-note">Berlaku untuk absen berikutnya di aplikasi.</span>
        <div class="pr-actions">
            @if ($isEdit)
                <button type="submit" form="ap-delete" class="pr-btn pr-btn-danger">Hapus</button>
            @endif
            <a href="{{ route('attendancepoint.index') }}" class="pr-btn">Batal</a>
            <button type="submit" class="pr-btn pr-btn-primary">{{ $isEdit ? 'Simpan perubahan' : 'Simpan titik' }}</button>
        </div>
    </div>
</form>
@if ($isEdit)
    <form id="ap-delete" method="POST" action="{{ route('attendancepoint.destroy', $point->id) }}" onsubmit="return confirm('Hapus titik absen {{ addslashes($point->name) }}? Titik yang sudah dipakai absen tidak bisa dihapus.')">
        @csrf
        @method('DELETE')
    </form>
@endif

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
    <script>
        $(function() {
            $('#employee_ids').select2({ width: '100%', placeholder: 'Cari nama atau NIP', closeOnSelect: false });

            const form = document.getElementById('ap-form');
            const latEl = document.getElementById('latitude'), lngEl = document.getElementById('longitude'), radEl = document.getElementById('radius');
            const state = document.getElementById('geo-state');
            const DEFAULT = [-8.65, 115.2167];
            const num = el => { const v = parseFloat(String(el.value).replace(',', '.')); return Number.isFinite(v) ? v : null; };

            latEl.addEventListener('paste', e => {
                const t = (e.clipboardData || window.clipboardData).getData('text');
                const m = t.match(/(-?\d{1,2}\.\d+)\s*[,; ]\s*(-?\d{1,3}\.\d+)/);
                if (m) { e.preventDefault(); latEl.value = m[1]; lngEl.value = m[2]; sync(true); }
            });
            form.addEventListener('submit', () => { const b = form.querySelector('button[type=submit].pr-btn-primary'); b.disabled = true; b.textContent = 'Menyimpan'; });

            if (typeof L === 'undefined') { state.textContent = 'Peta tidak bisa dimuat. Isi latitude dan longitude secara manual.'; return; }

            const start = num(latEl) !== null && num(lngEl) !== null ? [num(latEl), num(lngEl)] : null;
            const map = L.map('ap-map', { scrollWheelZoom: false }).setView(start || DEFAULT, start ? 17 : 11);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);
            const accent = getComputedStyle(document.documentElement).getPropertyValue('--pr-accent').trim() || 'currentColor';
            let marker = null, circle = null;

            function place(latlng, pan) {
                if (!marker) {
                    marker = L.marker(latlng, { draggable: true, keyboard: true, title: 'Titik absen' }).addTo(map);
                    marker.on('drag', ev => { write(ev.target.getLatLng()); circle.setLatLng(ev.target.getLatLng()); });
                    circle = L.circle(latlng, { radius: Number(radEl.value) || 100, color: accent, weight: 2, fillOpacity: 0.15 }).addTo(map);
                }
                marker.setLatLng(latlng); circle.setLatLng(latlng);
                if (pan) map.setView(latlng, Math.max(map.getZoom(), 17));
                label();
            }
            function write(ll) { latEl.value = ll.lat.toFixed(7); lngEl.value = ll.lng.toFixed(7); label(); }
            function label() {
                const r = Number(radEl.value) || 0;
                state.textContent = marker ? `Titik terpilih, radius ${r.toLocaleString('id-ID')} meter. Karyawan di luar lingkaran ditolak saat absen.` : 'Belum ada titik. Klik peta untuk memilih.';
            }
            function sync(pan) {
                const la = num(latEl), lo = num(lngEl);
                if (la !== null && lo !== null && Math.abs(la) <= 90 && Math.abs(lo) <= 180) place([la, lo], pan);
                if (circle) circle.setRadius(Number(radEl.value) || 0);
                label();
            }
            map.on('click', ev => { write(ev.latlng); place(ev.latlng, false); });
            latEl.addEventListener('change', () => sync(true));
            lngEl.addEventListener('change', () => sync(true));
            radEl.addEventListener('input', () => sync(false));
            if (start) place(start, false); else label();
        });
    </script>
@endpush
