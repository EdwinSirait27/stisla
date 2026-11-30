{{--
    SweetAlert untuk semua form POST di modul offering letter:
    - Konfirmasi sebelum kirim: <form data-swal-title="..." data-swal-text="..." [data-swal-icon="warning"]
      [data-swal-confirm="Ya, ..."] [data-swal-danger] [data-swal-require="note" data-swal-min="5" data-swal-require-label="alasan"]>
      Setelah dikonfirmasi tombol kirim dinonaktifkan dan menampilkan "Memproses" (mencegah kirim dua kali).
    - Hasil dari server (session success / error) dan error validasi ditampilkan sebagai SweetAlert.
    Form yang punya validasi sendiri (mis. form buat/ubah) memanggil window.olConfirm(form, opsi).
--}}
@php
    $olFlash = ['success' => session('success'), 'error' => session('error'), 'errors' => $errors->any() ? $errors->all() : []];
@endphp
@once
    @push('scripts')
        <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        <script>
            (function() {
                const ACCENT = getComputedStyle(document.documentElement).getPropertyValue('--pr-accent-strong').trim() || '#4f46e5';
                const DANGER = getComputedStyle(document.documentElement).getPropertyValue('--pr-error').trim() || '#b42318';

                function busy(form) {
                    form.dataset.swalOk = '1';
                    form.querySelectorAll('button[type=submit]').forEach(b => { b.disabled = true; b.dataset.label = b.innerHTML; b.textContent = 'Memproses'; });
                    // Tombol di luar form yang memakai atribut form="..."
                    if (form.id) document.querySelectorAll(`button[type=submit][form="${form.id}"]`).forEach(b => { b.disabled = true; });
                }

                /** Tampilkan konfirmasi; kirim form kalau disetujui. */
                window.olConfirm = function(form, o) {
                    return Swal.fire({
                        icon: o.icon || 'question',
                        title: o.title,
                        html: o.html,
                        text: o.html ? undefined : o.text,
                        showCancelButton: true,
                        confirmButtonText: o.confirm || 'Ya, lanjutkan',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: o.danger ? DANGER : ACCENT,
                        reverseButtons: true,
                        focusCancel: !!o.danger,
                    }).then(r => {
                        if (!r.isConfirmed) return;
                        busy(form);
                        if (typeof o.before === 'function') o.before();
                        HTMLFormElement.prototype.submit.call(form);
                    });
                };

                document.querySelectorAll('form[data-swal-title]').forEach(form => form.addEventListener('submit', function(e) {
                    if (form.dataset.swalOk) return;
                    e.preventDefault();
                    const d = form.dataset;
                    if (d.swalRequire) {
                        const field = form.elements[d.swalRequire];
                        const min = +(d.swalMin || 1);
                        if (!field || field.value.trim().length < min) {
                            field?.focus();
                            return Swal.fire({ icon: 'error', title: `Tulis ${d.swalRequireLabel || 'isian'} dulu`, text: min > 1 ? `Minimal ${min} karakter.` : undefined, confirmButtonColor: ACCENT });
                        }
                    }
                    olConfirm(form, { title: d.swalTitle, text: d.swalText, icon: d.swalIcon, confirm: d.swalConfirm, danger: 'swalDanger' in d });
                }));

                // Hasil dari server
                const flash = @json($olFlash);
                const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
                if (flash.errors.length) {
                    Swal.fire({ icon: 'error', title: 'Belum bisa diproses', html: '<ul style="text-align:left;margin:0;padding-left:1.2em">' + flash.errors.map(m => `<li>${esc(m)}</li>`).join('') + '</ul>', confirmButtonColor: ACCENT });
                } else if (flash.error) {
                    Swal.fire({ icon: 'error', title: 'Gagal', text: flash.error, confirmButtonColor: ACCENT });
                } else if (flash.success) {
                    Swal.fire({ icon: 'success', title: 'Berhasil', text: flash.success, confirmButtonColor: ACCENT, timer: 3500, timerProgressBar: true });
                }
            })();
        </script>
    @endpush
@endonce
