<style>
    /* Hallmark · shape: app screen · genre: modern-minimal · theme: brand · build: full
     * paper: oklch(98.4% 0.004 265) · accent: oklch(61% 0.17 276) · display: Nunito · body: Nunito
     * nav: kept (Stisla shell) · signature: every SOP beside how many of the people it binds have confirmed reading it, each employee seeing what they still owe and by when, read in a guarded reader that writes their own name across the page · states: empty per tab, filtered empty, overdue, review due, scope reaching nobody, pdf loading, pdf error, shielded while the window is inactive, scripting off, print blocked
     * axes: light/rounded-sans/chromatic-indigo · posture: app · contrast: pass · v2.0.0 */
    /* Hallmark · pre-emit critique: P4 H4 E4 S4 R4 V4 · weakest: E, a document library that says what exists but not whether anyone read it; answered by the acknowledgement bar on every row and the owed-by date in the employee list */
    /* Hallmark · waive 39b · button.tox-tbtn 28px and the select2 clear control are vendor widgets inside the SOP form editor and pickers · TinyMCE and Select2 keep the sizing every other HRX document form already uses, so the SOP form matches them */
    /* SOP: isi dokumen sengaja disembunyikan sampai skrip proteksi jalan (lihat _protect); tanpa JavaScript yang tampil hanya pemberitahuan. */

    :root {
        /* Belum ada di token bersama (Documenttype/_styles); nilai sama dengan modul lain yang memakainya */
        --pr-success: oklch(50% 0.12 150);
        --pr-success-soft: oklch(96% 0.035 150);
        --sp-measure: 46rem; /* lebar baca dokumen SOP */
    }

    /* Status versi & SOP */
    .sp-st { display: inline-block; padding: 2px var(--pr-space-xs); border-radius: var(--pr-radius-sm); font-size: var(--pr-text-xs); font-weight: 700; white-space: nowrap; background: var(--pr-paper-2); color: var(--pr-ink-2); }
    .sp-st.is-pending { background: var(--pr-accent-soft); color: var(--pr-accent-deep); }
    .sp-st.is-revision, .sp-st.is-overdue, .sp-st.is-review { background: var(--pr-warn-soft); color: var(--pr-warn); }
    .sp-st.is-approved { background: var(--pr-accent-soft); color: var(--pr-accent-deep); }
    .sp-st.is-published, .sp-st.is-active, .sp-st.is-acknowledged, .sp-st.is-accepted { background: var(--pr-success-soft); color: var(--pr-success); }
    .sp-st.is-obsolete, .sp-st.is-rejected { background: var(--pr-error-soft); color: var(--pr-error); }

    .sp-code { font-family: var(--pr-font); font-size: inherit; font-variant-numeric: tabular-nums; font-weight: 700; color: var(--pr-ink-2); background: none; padding: 0; }
    .sp-due { font-size: var(--pr-text-xs); line-height: 1.45; color: var(--pr-ink-2); }
    .sp-due.is-overdue { color: var(--pr-error); font-weight: 700; }
    .sp-due.is-done { color: var(--pr-success); font-weight: 700; }

    /* Konfirmasi baca: bar + angka */
    .sp-ack { display: grid; gap: var(--pr-space-2xs); width: 100%; font-size: var(--pr-text-xs); font-weight: 600; color: var(--pr-ink-2); font-variant-numeric: tabular-nums; }
    .sp-ack .bl-bar > i { background: var(--pr-success); }
    .sp-ack.is-low .bl-bar > i { background: var(--pr-warn); }

    /* Form */
    .sp-seg { display: flex; flex-wrap: wrap; gap: var(--pr-space-xs); }
    .sp-seg label { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--pr-space-xs); align-items: start; flex: 1 1 220px; padding: var(--pr-space-sm); border: 1px solid var(--pr-rule); border-radius: var(--pr-radius-sm); cursor: pointer; transition: border-color var(--pr-dur-micro) var(--pr-ease), background-color var(--pr-dur-micro) var(--pr-ease); }
    .sp-seg label:hover { background: var(--pr-paper); }
    .sp-seg label:has(input:checked) { border-color: var(--pr-accent); background: var(--pr-accent-soft); }
    .sp-seg label:has(input:focus-visible) { outline: 2px solid var(--pr-focus); outline-offset: 2px; }
    .sp-seg input { margin-top: var(--pr-space-2xs); accent-color: var(--pr-accent-strong); }
    .sp-seg strong { display: block; font-size: var(--pr-text-sm); }
    .sp-seg small { display: block; font-size: var(--pr-text-xs); line-height: 1.45; color: var(--pr-ink-2); }
    .sp-current-file { display: flex; flex-wrap: wrap; gap: var(--pr-space-xs); align-items: center; margin: 0 0 var(--pr-space-xs); padding: var(--pr-space-xs) var(--pr-space-sm); border-radius: var(--pr-radius-sm); background: var(--pr-paper); font-size: var(--pr-text-sm); }

    .sp-scope { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr)); gap: var(--pr-space-sm) var(--pr-space-md); }
    .sp-scope .emp-field { min-width: 0; }
    .sp-scope-title { margin: var(--pr-space-md) 0 var(--pr-space-xs); font-size: var(--pr-text-sm); font-weight: 700; color: var(--pr-ink); }
    .sp-scope-title:first-child { margin-top: 0; }
    .sp-off { opacity: .5; }
    .sp-reach { display: grid; gap: var(--pr-space-2xs); margin-top: var(--pr-space-md); padding: var(--pr-space-sm) var(--pr-space-md); border-radius: var(--pr-radius-sm); background: var(--pr-paper); font-size: var(--pr-text-sm); }
    .sp-reach strong { font-size: var(--pr-text-lg); font-variant-numeric: tabular-nums; }
    .sp-reach.is-empty { background: var(--pr-warn-soft); }
    .sp-reach small { color: var(--pr-ink-2); line-height: 1.45; }
    .sp-select { max-width: 100%; }
    .pr .sp-select + .select2-container--default .select2-selection .select2-selection__placeholder { color: var(--pr-muted); }
    .sp-select + .select2-container { display: block; width: 100% !important; }
    .sp-select + .select2-container .select2-selection--multiple, .sp-select + .select2-container .select2-selection--single { min-height: 40px; border: 1px solid var(--pr-field-edge); border-radius: var(--pr-radius-sm); font-family: var(--pr-font); font-size: var(--pr-text-md); }
    .sp-select + .select2-container .select2-selection--single { display: flex; align-items: center; }
    .sp-select + .select2-container .select2-selection--single .select2-selection__arrow { height: 38px; }
    .sp-select + .select2-container--focus .select2-selection { outline: 2px solid var(--pr-focus); }
    .sp-select + .select2-container .select2-selection__choice { margin-top: var(--pr-space-2xs); border: 1px solid var(--pr-rule) !important; border-radius: var(--pr-radius-sm) !important; background: var(--pr-accent-soft) !important; color: var(--pr-ink) !important; font-size: var(--pr-text-sm); }
    .sp-refs { display: grid; gap: var(--pr-space-xs); }
    .sp-ref-row { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto; gap: var(--pr-space-xs); }
    .sp-att { display: grid; gap: var(--pr-space-2xs); margin: 0 0 var(--pr-space-xs); padding: 0; list-style: none; }
    .sp-att li { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--pr-space-xs); padding: var(--pr-space-xs) var(--pr-space-sm); border: 1px solid var(--pr-rule); border-radius: var(--pr-radius-sm); font-size: var(--pr-text-sm); }
    .sp-att label { display: inline-flex; gap: var(--pr-space-2xs); align-items: center; color: var(--pr-error); }

    /* Detail */
    .sp-versions { margin: 0; padding: var(--pr-space-xs) 0; list-style: none; }
    .sp-versions a { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--pr-space-xs); align-items: center; padding: var(--pr-space-xs) var(--pr-space-lg); color: var(--pr-ink); text-decoration: none; font-size: var(--pr-text-sm); transition: background-color var(--pr-dur-micro) var(--pr-ease); }
    .sp-versions a:hover { background: var(--pr-paper); color: var(--pr-ink); text-decoration: none; }
    .sp-versions a:focus-visible { outline: 2px solid var(--pr-focus); outline-offset: -2px; }
    .sp-versions a[aria-current="page"] { box-shadow: inset 3px 0 0 var(--pr-accent); background: var(--pr-accent-soft); }
    .sp-versions small { display: block; color: var(--pr-ink-2); }
    .sp-scope-list { margin: 0; padding: var(--pr-space-xs) var(--pr-space-lg) var(--pr-space-md); display: grid; gap: var(--pr-space-xs); }
    .sp-scope-list dt { font-size: var(--pr-text-xs); font-weight: 700; color: var(--pr-ink-2); }
    .sp-scope-list dd { margin: 0; font-size: var(--pr-text-sm); overflow-wrap: anywhere; }
    .sp-scope-list .is-exclude dd { color: var(--pr-warn); }
    .sp-summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 120px), 1fr)); margin: 0; border-top: 1px solid var(--pr-rule); }
    .sp-summary > div { padding: var(--pr-space-sm) var(--pr-space-lg); }
    .sp-summary dt { font-size: var(--pr-text-xs); font-weight: 700; color: var(--pr-ink-2); }
    .sp-summary dd { margin: 2px 0 0; font-size: var(--pr-text-xl); font-weight: 800; font-variant-numeric: tabular-nums; }
    .sp-summary .is-warn dd { color: var(--pr-error); }

    /* Tabel distribusi */
    .sp-table-wrap { overflow-x: auto; }
    .sp-table { width: 100%; border-collapse: collapse; font-size: var(--pr-text-sm); }
    .sp-table th { padding: var(--pr-space-sm) var(--pr-space-xs); border-bottom: 1px solid var(--pr-rule); text-align: left; font-size: var(--pr-text-xs); font-weight: 700; color: var(--pr-ink-2); white-space: nowrap; }
    .sp-table th:first-child, .sp-table td:first-child { padding-left: var(--pr-space-lg); }
    .sp-table th:last-child, .sp-table td:last-child { padding-right: var(--pr-space-lg); }
    .sp-table td { padding: var(--pr-space-sm) var(--pr-space-xs); border-bottom: 1px solid var(--pr-rule); vertical-align: top; }
    .sp-table tbody tr:hover td { background: var(--pr-paper); }
    .sp-table td small { display: block; color: var(--pr-ink-2); }
    .sp-link-btn { display: inline-flex; align-items: center; min-height: 32px; padding: 0; border: 0; white-space: nowrap; background: none; font: inherit; font-size: var(--pr-text-xs); font-weight: 700; color: var(--pr-error); cursor: pointer; }
    .sp-link-btn:hover { text-decoration: underline; }
    .sp-link-btn:focus-visible { outline: 2px solid var(--pr-focus); outline-offset: 2px; }

    /* Pembaca */
    .sp-reader { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 320px); gap: var(--pr-space-lg); align-items: start; }
    .sp-paper { padding: var(--pr-space-lg) clamp(var(--pr-space-md), 4vw, 56px) var(--pr-space-lg); }
    .sp-doc { max-width: var(--sp-measure); margin: 0 auto; font-size: var(--pr-text-md); line-height: 1.7; }
    .sp-doc-head { max-width: var(--sp-measure); margin: 0 auto var(--pr-space-lg); padding-bottom: var(--pr-space-md); border-bottom: 1px solid var(--pr-rule); }
    .sp-doc-head h2 { margin: var(--pr-space-2xs) 0 0; text-wrap: balance; font-size: var(--pr-text-xl); font-weight: 800; color: var(--pr-ink); overflow-wrap: break-word; min-width: 0; }
    .sp-guarded .sp-doc, .sp-guarded .sp-pdf, .sp-guarded .sp-att-view { -webkit-user-select: none; user-select: none; -webkit-touch-callout: none; }
    .sp-pdf { display: grid; gap: var(--pr-space-md); justify-items: center; }
    .sp-pdf canvas { display: block; max-width: 100%; height: auto; border: 1px solid var(--pr-rule); border-radius: var(--pr-radius-sm); background: var(--pr-panel); }
    .sp-pdf-skel { width: 100%; max-width: 720px; aspect-ratio: 1 / 1.414; border-radius: var(--pr-radius-sm); background: var(--pr-paper-2); }
    .sp-pdf-msg { margin: 0; font-size: var(--pr-text-sm); color: var(--pr-ink-2); }
    .sp-pdf-msg.is-error { color: var(--pr-error); }
    .sp-att-view { display: grid; gap: var(--pr-space-sm); padding: var(--pr-space-sm) var(--pr-space-lg) var(--pr-space-md); }
    .sp-att-view img { max-width: 100%; border: 1px solid var(--pr-rule); border-radius: var(--pr-radius-sm); }
    .sp-att-view details summary { cursor: pointer; font-size: var(--pr-text-sm); font-weight: 700; }
    .sp-att-view details[open] summary { margin-bottom: var(--pr-space-xs); }
    .sp-change { margin: 0; padding: var(--pr-space-sm) var(--pr-space-lg) var(--pr-space-md); font-size: var(--pr-text-sm); line-height: 1.55; white-space: pre-line; }
    .sp-ackbar { position: sticky; bottom: var(--pr-space-md); z-index: 5; display: flex; flex-wrap: wrap; gap: var(--pr-space-sm) var(--pr-space-md); align-items: center; justify-content: space-between; margin-top: var(--pr-space-lg); padding: var(--pr-space-sm) var(--pr-space-lg); border: 1px solid var(--pr-accent); border-radius: var(--pr-radius); background: var(--pr-panel); }
    .sp-ackbar.is-done { position: static; border-color: var(--pr-rule); box-shadow: none; }
    .sp-ackbar p { margin: 0; font-size: var(--pr-text-sm); color: var(--pr-ink); }
    .sp-ackbar label { display: flex; gap: var(--pr-space-xs); align-items: flex-start; font-size: var(--pr-text-sm); cursor: pointer; }
    .sp-ackbar input { margin-top: var(--pr-space-2xs); accent-color: var(--pr-accent-strong); }
    .sp-signs { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: var(--pr-space-md); max-width: var(--sp-measure); margin: var(--pr-space-lg) auto 0; padding-top: var(--pr-space-md); border-top: 1px solid var(--pr-rule); font-size: var(--pr-text-xs); color: var(--pr-ink-2); }
    .sp-signs strong { display: block; font-size: var(--pr-text-sm); color: var(--pr-ink); }
    .sp-signs img { display: block; max-width: 140px; height: 56px; object-fit: contain; }

    .sp-mobile-only { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--pr-space-md); align-items: start; max-width: var(--sp-measure); margin: 0 auto; padding: var(--pr-space-md) var(--pr-space-lg); border-radius: var(--pr-radius); background: var(--pr-accent-soft); }
    .sp-mobile-only > i { font-size: var(--pr-text-2xl); color: var(--pr-accent-deep); }
    .sp-mobile-only h3 { margin: 0 0 var(--pr-space-2xs); font-size: var(--pr-text-md); font-weight: 700; color: var(--pr-ink); }
    .sp-mobile-only p { margin: 0; font-size: var(--pr-text-sm); line-height: 1.55; color: var(--pr-ink); }

    @media (max-width: 64rem) {
        .sp-reader { grid-template-columns: minmax(0, 1fr); }
        .sp-ref-row { grid-template-columns: minmax(0, 1fr); }
        .sp-ackbar { bottom: var(--pr-space-xs); }
    }
    @media (prefers-reduced-motion: reduce) {
        .sp-seg label, .sp-versions a { transition: none; }
    }
</style>
