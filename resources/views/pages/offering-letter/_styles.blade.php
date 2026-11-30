@include('pages.SkLetters._styles')
<style>
    /* Hallmark · shape: app screen · genre: modern-minimal · theme: brand · build: new module on the SK system
     * paper: oklch(98.4% 0.004 265) · accent: oklch(61% 0.17 276) · display: Nunito · body: Nunito
     * nav: kept (Stisla shell) · signature: each offering letter shows who it is for, the offer (placement, join date, pay as gross per month or per day) and where it is in its approval chain, and after it is issued whether the pay reached Employee Salary · states: empty, filtered empty, draft, returned, waiting, my turn, issued (salary recorded / skipped), cancelled, validation errors, employee already has an open letter
     * axes: light/rounded-sans/chromatic-indigo · posture: app · contrast: pass · v2.0.0 */
    /* Hallmark · pre-emit critique: P4 H4 E4 S4 R4 V4 · weakest: S, a salary-bearing screen open to anyone with ManageDocument; answered by a module of its own with its own permissions and pay shown only on the detail page */
    .ol-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 170px), 1fr)); margin: 0; }
    .ol-stats > a { display: block; padding: var(--pr-space-md) var(--pr-space-lg); border-right: 1px solid var(--pr-rule); color: var(--pr-ink); text-decoration: none; transition: background-color var(--pr-dur-micro) var(--pr-ease); }
    .ol-stats > a:last-child { border-right: 0; }
    .ol-stats > a:hover { background: var(--pr-paper); color: var(--pr-ink); text-decoration: none; }
    .ol-stats > a:focus-visible { outline: 2px solid var(--pr-focus); outline-offset: -2px; }
    .ol-stats > a.is-warn { background: var(--pr-warn-soft); }
    .ol-stats dt { font-size: var(--pr-text-sm); font-weight: 600; color: var(--pr-ink-2); }
    .ol-stats dd { margin: 2px 0 0; font-size: var(--pr-text-xl); font-weight: 800; font-variant-numeric: tabular-nums; }
    .ol-stats span { display: block; font-size: var(--pr-text-xs); line-height: 1.45; color: var(--pr-ink-2); }

    .ol-list { margin: 0; padding: 0; list-style: none; }
    .ol-row { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 260px); gap: var(--pr-space-md); padding: var(--pr-space-md) var(--pr-space-lg); border-bottom: 1px solid var(--pr-rule); color: var(--pr-ink); text-decoration: none; transition: background-color var(--pr-dur-micro) var(--pr-ease); }
    .ol-row:hover { background: var(--pr-paper); color: var(--pr-ink); text-decoration: none; }
    .ol-row:focus-visible { outline: 2px solid var(--pr-focus); outline-offset: -2px; }
    .ol-list li.is-turn .ol-row { box-shadow: inset 3px 0 0 var(--pr-warn); }
    .ol-main { min-width: 0; display: grid; gap: var(--pr-space-2xs); align-content: start; }
    .ol-name { font-size: var(--pr-text-md); font-weight: 700; overflow-wrap: anywhere; }
    .ol-meta { font-size: var(--pr-text-sm); line-height: 1.45; color: var(--pr-ink-2); }
    .ol-side { display: grid; gap: var(--pr-space-2xs); align-content: start; justify-items: start; font-size: var(--pr-text-xs); color: var(--pr-ink-2); }
    .ol-side .is-turn { font-weight: 700; color: var(--pr-warn); }
    .ol-pages { padding: var(--pr-space-md) var(--pr-space-lg); }

    .ol-facts { display: grid; grid-template-columns: max-content minmax(0, 1fr); gap: var(--pr-space-xs) var(--pr-space-lg); margin: 0; padding: var(--pr-space-md) var(--pr-space-lg); font-size: var(--pr-text-sm); }
    .ol-facts dt { font-weight: 600; color: var(--pr-ink-2); }
    .ol-facts dd { margin: 0; color: var(--pr-ink); overflow-wrap: anywhere; }
    .ol-pay { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--pr-space-xs) 0; margin: 0; padding: var(--pr-space-md) var(--pr-space-lg); font-size: var(--pr-text-sm); font-variant-numeric: tabular-nums; }
    .ol-pay dt { padding-right: var(--pr-space-lg); }
    .ol-pay dt { color: var(--pr-ink-2); }
    .ol-pay dd { margin: 0; text-align: right; font-weight: 600; }
    .ol-pay .is-total { padding-top: var(--pr-space-xs); border-top: 1px solid var(--pr-rule); font-size: var(--pr-text-md); font-weight: 800; color: var(--pr-ink); }
    .ol-was { display: block; font-size: var(--pr-text-xs); font-weight: 400; color: var(--pr-muted); }

    .ol-pick { display: grid; gap: var(--pr-space-xs); margin: 0; padding: var(--pr-space-sm) var(--pr-space-md); border-radius: var(--pr-radius-sm); background: var(--pr-paper); font-size: var(--pr-text-sm); color: var(--pr-ink-2); }
    .ol-pick strong { color: var(--pr-ink); }
    .ol-pick.is-warn { background: var(--pr-warn-soft); color: var(--pr-ink); }
    .ol-money { position: relative; }
    .ol-money > span { position: absolute; left: var(--pr-space-sm); top: 50%; transform: translateY(-50%); font-size: var(--pr-text-sm); color: var(--pr-muted); pointer-events: none; }
    .ol-money .emp-input { padding-left: 36px; font-variant-numeric: tabular-nums; }
    .ol-span-2 { grid-column: span 2; }
    .ol-send-note { margin: var(--pr-space-md) var(--pr-space-lg) 0; }
    .ol-send-act { align-self: end; }

    /* Surat bertanda tangan: file yang sudah diunggah + area pilih file */
    .ol-signed { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; gap: var(--pr-space-md); align-items: center; margin: var(--pr-space-md) var(--pr-space-lg) 0; padding: var(--pr-space-md); border: 1px solid var(--pr-rule); border-radius: var(--pr-radius-sm); background: var(--pr-paper); }
    .ol-signed-icon { font-size: var(--pr-text-xl); color: var(--pr-accent-strong); }
    .ol-signed-body { min-width: 0; display: grid; gap: var(--pr-space-2xs); font-size: var(--pr-text-sm); }
    .ol-signed-body strong { color: var(--pr-ink); overflow-wrap: anywhere; }
    .ol-signed-body span { color: var(--pr-ink-2); }
    .ol-signed-act { display: flex; flex-wrap: wrap; gap: var(--pr-space-xs); }
    .ol-upload { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--pr-space-md); align-items: center; padding: var(--pr-space-md) var(--pr-space-lg) var(--pr-space-lg); }
    .ol-drop { position: relative; display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 0 var(--pr-space-sm); align-items: center; margin: 0; padding: var(--pr-space-sm) var(--pr-space-md); border: 1px dashed var(--pr-field-edge); border-radius: var(--pr-radius-sm); background: var(--pr-panel); cursor: pointer; transition: border-color var(--pr-dur-micro) var(--pr-ease), background-color var(--pr-dur-micro) var(--pr-ease); }
    .ol-drop:hover { border-color: var(--pr-accent); background: var(--pr-accent-soft); }
    .ol-drop:focus-within { outline: 2px solid var(--pr-focus); outline-offset: 2px; }
    .ol-drop input { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; }
    .ol-drop > i { grid-row: span 2; font-size: var(--pr-text-lg); color: var(--pr-accent-strong); }
    .ol-drop-text { font-size: var(--pr-text-sm); font-weight: 700; color: var(--pr-ink); overflow-wrap: anywhere; }
    .ol-drop-hint { font-size: var(--pr-text-xs); color: var(--pr-ink-2); }
    .ol-upload.has-file .ol-drop { border-style: solid; border-color: var(--pr-accent); background: var(--pr-accent-soft); }
    .ol-upload .pr-btn:disabled { opacity: .55; cursor: not-allowed; }

    /* Karyawan pemilik: saran yang cocok + pilihan karyawan; upah disembunyikan untuk pemilik */
    .ol-match { display: flex; flex-wrap: wrap; align-items: center; gap: var(--pr-space-xs); padding: var(--pr-space-md) var(--pr-space-lg) 0; }
    .ol-match .emp-help { margin: 0; }
    .ol-match .ol-chip { border-style: solid; color: var(--pr-ink); font-weight: 700; }
    .ol-match .ol-chip small { font-weight: 400; color: var(--pr-ink-2); }
    .ol-link { grid-template-columns: minmax(0, 1fr) auto; }
    .ol-pay-hidden { display: flex; flex-wrap: wrap; align-items: center; gap: var(--pr-space-sm); margin: 0; padding: var(--pr-space-md) var(--pr-space-lg) var(--pr-space-lg); }
    .ol-pay-hidden .emp-help { margin: 0; }

    /* Transfer ke karyawan: data yang dipindahkan (kiri) dan gaji yang masuk Employee Salary (kanan) */
    .ol-transfer { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); gap: var(--pr-space-lg); align-items: start; }
    .ol-transfer-pay { display: grid; gap: var(--pr-space-xs); padding: var(--pr-space-md) var(--pr-space-lg) 0 0; }
    .ol-transfer-pay .emp-help { margin: 0; }
    .ol-transfer-act { display: flex; flex-wrap: wrap; align-items: center; gap: var(--pr-space-sm); margin: 0; padding: var(--pr-space-md) var(--pr-space-lg) var(--pr-space-lg); }
    .ol-transfer-act .emp-help { margin: 0; }
    .ol-transfer-act .pr-btn:disabled { opacity: .55; cursor: not-allowed; }
    .ol-send-note ul { margin: var(--pr-space-2xs) 0 0; padding-left: 1.2em; }
    [data-for][hidden], [data-when-type][hidden] { display: none !important; }

    /* Komponen upah: kiri isian (upah utama + komponen tambahan berurutan), kanan pratinjau seperti tercetak di surat */
    .ol-pay-empty { margin: 0; padding: var(--pr-space-md) var(--pr-space-lg) var(--pr-space-lg); }
    .ol-paygrid { display: grid; grid-template-columns: minmax(0, 1.55fr) minmax(0, 1fr); gap: var(--pr-space-lg); padding: var(--pr-space-md) var(--pr-space-lg) var(--pr-space-lg); align-items: start; }
    .ol-payedit { min-width: 0; display: grid; gap: var(--pr-space-lg); }
    .ol-payedit > .emp-fields { padding: 0; }
    .sk-fields-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .ol-wage { display: grid; gap: var(--pr-space-xs); padding-top: var(--pr-space-md); border-top: 1px solid var(--pr-rule); }
    .ol-wage-title { display: grid; gap: var(--pr-space-2xs); }
    .ol-wage-title .emp-label { margin: 0; }
    .ol-wage-head, .ol-wage-list li { display: grid; grid-template-columns: 28px minmax(0, 1.5fr) minmax(0, 1fr) minmax(0, 132px) auto; gap: var(--pr-space-xs); align-items: center; }
    .ol-wage-head { padding: 0 var(--pr-space-xs); font-size: var(--pr-text-xs); font-weight: 600; color: var(--pr-ink-2); }
    .ol-wage-head span:last-child { width: 102px; }
    .ol-wage-list { margin: 0; padding: 0; list-style: none; display: grid; gap: var(--pr-space-xs); }
    .ol-wage-list li { padding: var(--pr-space-xs); border: 1px solid var(--pr-rule); border-radius: var(--pr-radius-sm); background: var(--pr-panel); }
    .ol-wage-list li:focus-within { border-color: var(--pr-accent); }
    .ol-wage-list .emp-input { min-width: 0; }
    .ol-wage-no { display: grid; place-items: center; width: 28px; height: 28px; border-radius: var(--pr-pill); background: var(--pr-paper-2); color: var(--pr-ink-2); font-size: var(--pr-text-xs); font-weight: 800; font-variant-numeric: tabular-nums; }
    .ol-wage-none { margin: 0; padding: var(--pr-space-sm) var(--pr-space-md); border: 1px dashed var(--pr-rule); border-radius: var(--pr-radius-sm); }
    .ol-wage-add { display: flex; flex-wrap: wrap; gap: var(--pr-space-xs); align-items: center; }
    .ol-wage-quick { display: contents; }
    .ol-chip { display: inline-flex; align-items: center; gap: 6px; min-height: 32px; padding: 0 var(--pr-space-sm); border: 1px dashed var(--pr-field-edge); border-radius: var(--pr-pill); background: none; font-family: var(--pr-font); font-size: var(--pr-text-xs); color: var(--pr-ink-2); cursor: pointer; transition: background-color var(--pr-dur-micro) var(--pr-ease), color var(--pr-dur-micro) var(--pr-ease); }
    .ol-chip i { font-size: .8em; }
    .ol-chip:hover { border-style: solid; background: var(--pr-accent-soft); color: var(--pr-ink); }
    .ol-chip:active { background: var(--pr-paper-2); }
    .ol-chip:focus-visible { outline: 2px solid var(--pr-focus); outline-offset: 1px; }

    .ol-paypreview { position: sticky; top: var(--pr-space-lg); display: grid; gap: var(--pr-space-xs); padding: var(--pr-space-md); border-radius: var(--pr-radius-sm); background: var(--pr-paper); }
    .ol-paypreview h3 { margin: 0; font-size: var(--pr-text-sm); font-weight: 700; color: var(--pr-ink); }
    .ol-paypreview .emp-help { margin: 0; }
    .ol-paytable { width: 100%; border-collapse: collapse; font-size: var(--pr-text-sm); font-variant-numeric: tabular-nums; background: var(--pr-panel); border: 1px solid var(--pr-rule); }
    .ol-paytable th, .ol-paytable td { padding: 6px var(--pr-space-sm); border-bottom: 1px solid var(--pr-rule); text-align: left; vertical-align: top; }
    .ol-paytable thead th { font-size: var(--pr-text-xs); font-weight: 600; color: var(--pr-ink-2); background: var(--pr-paper-2); }
    .ol-paytable tbody th { font-weight: 600; color: var(--pr-ink); overflow-wrap: anywhere; }
    .ol-paytable td:last-child { color: var(--pr-ink-2); white-space: nowrap; }
    .ol-paytable .is-num { text-align: right; white-space: nowrap; }
    .ol-paytable tr.is-aside th, .ol-paytable tr.is-aside td.is-num { color: var(--pr-ink-2); font-weight: 400; }
    .ol-paytable-show { width: calc(100% - 2 * var(--pr-space-lg)); margin: var(--pr-space-md) var(--pr-space-lg) var(--pr-space-lg); }
    .ol-pay-foot { margin: calc(-1 * var(--pr-space-sm)) var(--pr-space-lg) var(--pr-space-lg); }
    .ol-paytable tfoot th, .ol-paytable tfoot td { border-bottom: 0; border-top: 2px solid var(--pr-ink); font-weight: 800; color: var(--pr-ink); }

    /* Pilihan ganda (jabatan, departemen, lokasi) & approver berurutan (sama dengan berita acara) */
    .ol-types { display: grid; gap: var(--pr-space-xs); }
    .emp-field > .emp-label { display: block; margin-bottom: var(--pr-space-2xs); font-size: var(--pr-text-sm); font-weight: 700; color: var(--pr-ink); }
    .ol-types .emp-check { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--pr-space-xs); align-items: start; padding: var(--pr-space-xs) var(--pr-space-sm); border: 1px solid var(--pr-rule); border-radius: var(--pr-radius-sm); cursor: pointer; }
    .ol-types .emp-check:has(input:checked) { border-color: var(--pr-accent); background: var(--pr-accent-soft); }
    .ol-types .emp-check:has(input:focus-visible) { outline: 2px solid var(--pr-focus); outline-offset: 2px; }
    .ol-types .emp-check input { margin-top: var(--pr-space-2xs); accent-color: var(--pr-accent-strong); }
    .ol-types .emp-check strong, .ol-types .emp-check small { display: block; }
    .ol-types .emp-check small { font-size: var(--pr-text-xs); color: var(--pr-ink-2); }
    .emp-field:has(> .ol-multi), .emp-field:has(> .ol-person) { min-width: 0; }
    .ol-multi + .select2-container, .ol-person + .select2-container { display: block; width: 100% !important; max-width: 100%; }
    .ol-multi + .select2-container .select2-selection--multiple { min-height: 40px; border: 1px solid var(--pr-field-edge); border-radius: var(--pr-radius-sm); font-family: var(--pr-font); font-size: var(--pr-text-md); }
    .ol-multi + .select2-container .select2-selection--multiple .select2-search__field { margin-top: 8px; font-family: var(--pr-font); }
    .ol-multi + .select2-container .select2-selection__choice { position: relative; margin-top: 6px; padding: 2px 8px 2px 24px !important; border: 1px solid var(--pr-rule) !important; border-radius: var(--pr-radius-sm) !important; background: var(--pr-accent-soft) !important; color: var(--pr-ink) !important; font-size: var(--pr-text-sm); }
    .ol-multi + .select2-container .select2-selection__choice__remove { position: absolute; left: 0; top: 0; bottom: 0; width: 20px; border: 0 !important; border-right: 1px solid var(--pr-rule) !important; background: none !important; color: var(--pr-ink-2) !important; }
    .ol-person + .select2-container .select2-selection--single { display: flex; align-items: center; height: 40px; border: 1px solid var(--pr-field-edge); border-radius: var(--pr-radius-sm); font-family: var(--pr-font); font-size: var(--pr-text-md); }
    .ol-person + .select2-container .select2-selection__arrow { height: 38px; }
    .ol-multi + .select2-container--focus .select2-selection, .ol-person + .select2-container--focus .select2-selection { outline: 2px solid var(--pr-focus); }
    .select2-results__option[aria-disabled="true"] { color: var(--pr-muted); }
    .ba-order { margin: var(--pr-space-sm) 0 0; padding: 0; list-style: none; display: grid; gap: var(--pr-space-xs); }
    .ba-order li { display: grid; grid-template-columns: 28px minmax(0, 1fr) auto; gap: var(--pr-space-sm); align-items: center; padding: var(--pr-space-xs) var(--pr-space-sm); border: 1px solid var(--pr-rule); border-radius: var(--pr-radius-sm); background: var(--pr-panel); }
    .ba-num { display: grid; place-items: center; width: 28px; height: 28px; border-radius: var(--pr-pill); background: var(--pr-accent-soft); color: var(--pr-accent-deep); font-size: var(--pr-text-xs); font-weight: 800; }
    .ba-who strong { display: block; font-size: var(--pr-text-sm); overflow-wrap: anywhere; }
    .ba-who small { display: block; font-size: var(--pr-text-xs); color: var(--pr-ink-2); }
    .ba-acts { display: flex; gap: 2px; }
    .ba-icon { display: grid; place-items: center; width: 32px; height: 32px; padding: 0; border: 1px solid transparent; border-radius: var(--pr-radius-sm); background: none; color: var(--pr-ink-2); cursor: pointer; }
    .ba-icon:hover { border-color: var(--pr-rule); background: var(--pr-paper-2); color: var(--pr-ink); }
    .ba-icon:focus-visible { outline: 2px solid var(--pr-focus); outline-offset: 1px; }
    .ba-icon:disabled { opacity: .35; cursor: not-allowed; }

    /* Langkah persetujuan (detail) */
    .ol-steps { margin: 0; padding: var(--pr-space-sm) var(--pr-space-lg) var(--pr-space-md); list-style: none; display: grid; gap: var(--pr-space-sm); }
    .ol-steps li { display: grid; grid-template-columns: 28px minmax(0, 1fr); gap: var(--pr-space-sm); align-items: start; }
    .ol-steps .ba-num.is-done { background: var(--pr-success-soft); color: var(--pr-success); }
    .ol-steps .ba-num.is-now { background: var(--pr-warn-soft); color: var(--pr-warn); }
    .ol-steps .ba-num.is-off { background: var(--pr-paper-2); color: var(--pr-muted); }
    .ol-steps strong { display: block; font-size: var(--pr-text-sm); }
    .ol-steps span.ol-state { display: block; font-size: var(--pr-text-xs); color: var(--pr-ink-2); }
    .ol-steps q { display: block; margin-top: 2px; font-size: var(--pr-text-xs); color: var(--pr-ink); quotes: none; }
    .ol-prev { padding: 0 var(--pr-space-lg) var(--pr-space-md); font-size: var(--pr-text-xs); color: var(--pr-ink-2); }
    .ol-prev summary { cursor: pointer; font-weight: 600; color: var(--pr-ink); }

    @media (max-width: 64rem) {
        .ol-row { grid-template-columns: minmax(0, 1fr); }
        .ol-stats > a { border-right: 0; border-bottom: 1px solid var(--pr-rule); }
        .ol-stats > a:last-child { border-bottom: 0; }
        .ol-facts { grid-template-columns: minmax(0, 1fr); gap: 0 0; }
        .ol-signed, .ol-upload, .ol-link, .ol-transfer { grid-template-columns: minmax(0, 1fr); }
        .ol-transfer-pay { padding: 0 var(--pr-space-lg); }
        .ol-signed-icon { display: none; }
        .ol-facts dd { margin-bottom: var(--pr-space-xs); }
        .ol-paygrid { grid-template-columns: minmax(0, 1fr); }
        .ol-span-2 { grid-column: auto; }
        .ol-paypreview { position: static; }
    }
    @media (max-width: 40rem) {
        .sk-fields-2 { grid-template-columns: minmax(0, 1fr); }
        .ol-wage-head { display: none; }
        .ol-wage-list li { grid-template-columns: 28px minmax(0, 1fr) minmax(0, 1fr); }
        .ol-wage-list li > input[data-k=name] { grid-column: 2 / -1; }
        .ol-wage-list li > .ol-money { grid-column: 2; }
        .ol-wage-list li > select { grid-column: 3; }
        .ol-wage-list li > .ba-acts { grid-column: 1 / -1; justify-content: flex-end; }
    }
    @media (prefers-reduced-motion: reduce) {
        .ol-row, .ol-stats > a, .ol-chip, .ol-drop { transition: none; }
    }
</style>
