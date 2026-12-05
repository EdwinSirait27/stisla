{{--
    Tanda tangan untuk form appraisal. Tanpa tanda tangan di profil: kanvas wajib digambar dan nilainya
    dikirim sebagai field "signature" (disimpan ke profil). Variabel: $mySignature (URL atau null), $padId.
--}}
@php $padId = $padId ?? 'ap-pad'; @endphp
@if ($mySignature)
    <div>
        <span class="emp-help" style="margin:0 0 4px">Tanda tangan dari profil Anda akan dipakai:</span>
        <img src="{{ $mySignature }}" alt="Tanda tangan Anda" class="ba-sign">
    </div>
@else
    <div>
        <label for="{{ $padId }}" class="emp-help" style="margin:0 0 4px;font-weight:700;color:var(--pr-ink)">Gambar tanda tangan Anda</label>
        <canvas id="{{ $padId }}" class="ba-pad" data-signature-pad tabindex="0" aria-label="Area tanda tangan. Gambar dengan jari, stylus, atau mouse."></canvas>
        <div class="ba-pad-bar">
            <span>Tanda tangan ini juga disimpan ke profil Anda.</span>
            <button type="button" class="pr-btn pr-btn-sm" data-pad-clear="{{ $padId }}">Hapus</button>
        </div>
        <input type="hidden" name="signature" data-pad-input="{{ $padId }}">
    </div>
@endif
@error('signature')<span class="emp-error">{{ $message }}</span>@enderror

@once
    @push('scripts')
        <script>
            // Kanvas tanda tangan: form dengan [data-signature-pad] tidak dikirim sebelum digambar
            window.apPads = {};
            document.querySelectorAll('[data-signature-pad]').forEach(function (pad) {
                const ctx = pad.getContext('2d');
                const state = { drawn: false };
                const fit = () => {
                    const r = pad.getBoundingClientRect(), dpr = window.devicePixelRatio || 1;
                    pad.width = r.width * dpr; pad.height = r.height * dpr;
                    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
                    ctx.lineWidth = 2.2; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#111';
                    state.drawn = false;
                };
                fit();
                let last = null;
                const pos = e => { const r = pad.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; };
                pad.addEventListener('pointerdown', e => { pad.setPointerCapture(e.pointerId); last = pos(e); });
                pad.addEventListener('pointermove', e => {
                    if (!last) return;
                    const p = pos(e);
                    ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke();
                    last = p; state.drawn = true;
                });
                ['pointerup', 'pointercancel', 'pointerleave'].forEach(ev => pad.addEventListener(ev, () => { last = null; }));
                document.querySelector('[data-pad-clear="' + pad.id + '"]').addEventListener('click', () => { ctx.clearRect(0, 0, pad.width, pad.height); state.drawn = false; });
                window.apPads[pad.id] = {
                    // true kalau siap dikirim (sudah digambar), sekaligus mengisi input tersembunyi
                    commit() {
                        if (!state.drawn) return false;
                        document.querySelector('[data-pad-input="' + pad.id + '"]').value = pad.toDataURL('image/png');
                        return true;
                    }
                };
            });
        </script>
    @endpush
@endonce
