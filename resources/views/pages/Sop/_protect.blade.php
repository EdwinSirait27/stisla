{{--
    Proteksi halaman SOP dari screenshot, rekam layar, cetak, dan salin. Dipakai semua view SOP.
    Variabel: $guardVersion (SopVersion|null): kalau diisi, percobaan screenshot / cetak dicatat ke riwayat SOP.

    Batasnya: browser TIDAK bisa membuat screenshot atau rekam layar sistem operasi menjadi hitam.
    Tombol screenshot ditangani sistem operasi sebelum halaman tahu, dan aplikasi rekam layar tidak
    memberi tanda apa pun ke browser. Yang dilakukan di sini hanya memperkecil peluang:
    - Layar hitam saat jendela tidak aktif (pindah tab / aplikasi, Snipping Tool mengambil fokus)
      dan saat tombol screenshot (PrtSc, Win+Shift+S, Cmd+Shift+3/4/5) sempat terbaca halaman.
    - Cetak, simpan halaman, salin teks, klik kanan, seret gambar, dan pintasan alat developer diblokir.
    - Isi hanya tampil setelah skrip ini jalan (tanpa JavaScript isi tidak tampil).
    - Halaman tidak disimpan di cache (middleware SopNoStore).
--}}
@php
    $guardEvent = isset($guardVersion) && $guardVersion ? route('sop.event', $guardVersion->id) : null;
@endphp

@push('styles')
    <style>
        :root { --sp-shield: oklch(0% 0 0); --sp-shield-ink: oklch(70% 0 0); }
        .sp-shield { position: fixed; inset: 0; z-index: 2000; display: none; place-items: center; padding: var(--pr-space-lg); background: var(--sp-shield); }
        .sp-shield p { max-width: 40ch; margin: 0; font-family: var(--pr-font); font-size: var(--pr-text-sm); line-height: 1.5; text-align: center; color: var(--sp-shield-ink); }
        html.sp-hide .sp-shield { display: grid; }
        html.sp-hide .sp-guarded { filter: blur(24px); }
        html:not(.sp-ready) .sp-protect { display: none !important; }
        .sp-noscript { margin: 0 0 var(--pr-space-lg); padding: var(--pr-space-sm) var(--pr-space-md); border-radius: var(--pr-radius); background: var(--pr-warn-soft); font-size: var(--pr-text-sm); color: var(--pr-ink); }
        @media print {
            body * { display: none !important; }
            body::before { content: "SOP tidak boleh dicetak. Hubungi HR untuk salinan terkendali."; display: block; padding: 40px; font-family: var(--pr-font); font-size: 18px; color: var(--pr-ink); }
        }
    </style>
@endpush

<div class="sp-shield" role="status" aria-live="polite">
    <p>Klik di sini untuk melanjutkan membaca SOP.</p>
</div>
<noscript><p class="sp-noscript">Isi SOP hanya bisa dibaca dengan JavaScript aktif.</p></noscript>

@push('scripts')
    <script>
        (function() {
            const html = document.documentElement;
            const EVENT_URL = @json($guardEvent);
            const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || @json(csrf_token());
            const sent = {};
            const report = type => {
                if (!EVENT_URL) return;
                const now = Date.now();
                if (sent[type] && now - sent[type] < 15000) return; // tidak membanjiri riwayat
                sent[type] = now;
                fetch(EVENT_URL, {
                    method: 'POST', keepalive: true, credentials: 'same-origin',
                    headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ type }),
                }).catch(() => {});
            };
            const isField = el => !!el && (el.closest('input, textarea, select, [contenteditable="true"], .tox, .select2-container'));
            const clearClipboard = () => { try { navigator.clipboard?.writeText(' ').catch(() => {}); } catch (e) {} };
            const notify = msg => { if (window.Swal) Swal.fire({ icon: 'info', title: msg, timer: 2200, showConfirmButton: false }); };

            let timer = null;
            const reveal = () => { if (document.visibilityState === 'visible' && document.hasFocus()) html.classList.remove('sp-hide'); };
            const conceal = ms => {
                html.classList.add('sp-hide');
                clearTimeout(timer);
                if (ms) timer = setTimeout(reveal, ms);
            };

            html.classList.add('sp-ready');
            // Dibuka di latar belakang (tab / jendela tidak aktif): langsung hitam
            if (document.visibilityState !== 'visible' || !document.hasFocus()) conceal();

            // Jendela tidak aktif (Snipping Tool, aplikasi rekam, pindah tab / aplikasi): isi disamarkan.
            // Fokus ke iframe di halaman ini (editor TinyMCE) tetap dihitung aktif lewat document.hasFocus().
            window.addEventListener('blur', () => setTimeout(() => { if (!document.hasFocus()) conceal(); }, 0));
            window.addEventListener('focus', reveal);
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'hidden') { conceal(); report('hidden'); } else reveal();
            });
            document.querySelector('.sp-shield').addEventListener('click', () => { window.focus(); reveal(); });

            document.addEventListener('keydown', e => {
                const k = (e.key || '').toLowerCase();
                const mod = e.ctrlKey || e.metaKey;
                if (k === 'printscreen') { e.preventDefault(); conceal(2500); clearClipboard(); report('screenshot_key'); return; }
                // Cmd+Shift (Mac: 3/4/5/6) dan Win+Shift (Windows: S) mendahului tombol screenshot
                if (e.metaKey && e.shiftKey) { conceal(3000); if (['3', '4', '5', '6', 's'].includes(k)) report('screenshot_key'); return; }
                if (mod && k === 'p') { e.preventDefault(); report('print'); notify('Mencetak SOP tidak diizinkan'); return; }
                if (mod && k === 's') { e.preventDefault(); report('save'); notify('Menyimpan halaman SOP tidak diizinkan'); return; }
                if (mod && k === 'u') { e.preventDefault(); return; }
                if (k === 'f12' || (mod && e.shiftKey && ['i', 'j', 'c'].includes(k)) || (e.metaKey && e.altKey && ['i', 'j', 'c'].includes(k))) {
                    e.preventDefault(); report('devtools'); return;
                }
                if (mod && ['c', 'x'].includes(k) && !isField(e.target)) { e.preventDefault(); report('copy'); }
            }, true);
            document.addEventListener('keyup', e => {
                if ((e.key || '').toLowerCase() === 'printscreen') { conceal(2500); clearClipboard(); report('screenshot_key'); }
            }, true);

            ['copy', 'cut'].forEach(ev => document.addEventListener(ev, e => {
                if (isField(e.target)) return;
                e.preventDefault(); report('copy');
            }, true));
            document.addEventListener('contextmenu', e => { if (!isField(e.target)) e.preventDefault(); }, true);
            document.addEventListener('dragstart', e => { if (e.target.closest?.('.sp-protect, img, canvas')) e.preventDefault(); }, true);
            window.addEventListener('beforeprint', () => { conceal(); report('print'); });
            window.addEventListener('afterprint', () => reveal());
        })();
    </script>
@endpush
