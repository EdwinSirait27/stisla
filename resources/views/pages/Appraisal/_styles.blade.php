<style>
    /* Appraisal: memakai token & komponen pr-/ba-/bl- dari Documenttype/_styles dan BeritaAcara/_list_styles */
    .ap-table-wrap { overflow-x: auto; }
    .ap-table { width: 100%; min-width: 860px; border-collapse: collapse; font-size: var(--pr-text-sm); }
    .ap-table th, .ap-table td { padding: var(--pr-space-xs) var(--pr-space-sm); border-bottom: 1px solid var(--pr-rule); vertical-align: top; text-align: left; }
    .ap-table thead th { position: sticky; top: 0; background: var(--pr-paper); font-size: var(--pr-text-xs); font-weight: 700; color: var(--pr-ink-2); }
    .ap-table thead th small { display: block; font-weight: 800; color: var(--pr-ink); }
    .ap-cat td { background: var(--pr-paper-2); font-weight: 800; font-size: var(--pr-text-xs); letter-spacing: .04em; text-align: center; }
    .ap-cat.is-spv td { background: var(--pr-warn-soft); color: var(--pr-warn); }
    .ap-factor strong { display: block; font-size: var(--pr-text-sm); }
    .ap-factor span { display: block; font-size: var(--pr-text-xs); color: var(--pr-ink-2); line-height: 1.45; }
    .ap-num { width: 32px; font-weight: 800; text-align: center !important; }
    .ap-level { width: 14%; }
    .ap-level label { display: grid; gap: 4px; height: 100%; padding: var(--pr-space-xs); border: 1px solid transparent; border-radius: var(--pr-radius-sm); cursor: pointer; font-size: var(--pr-text-xs); line-height: 1.4; color: var(--pr-ink-2); transition: background-color var(--pr-dur-micro) var(--pr-ease), border-color var(--pr-dur-micro) var(--pr-ease); }
    .ap-level label:hover { background: var(--pr-paper); }
    .ap-level label:has(input:checked) { border-color: var(--pr-accent); background: var(--pr-accent-soft); color: var(--pr-ink); }
    .ap-level label:has(input:focus-visible) { outline: 2px solid var(--pr-focus); outline-offset: 1px; }
    .ap-level input { accent-color: var(--pr-accent-strong); }
    .ap-level.is-picked { background: var(--pr-accent-soft); color: var(--pr-ink); font-weight: 700; }
    .ap-level-text { font-size: var(--pr-text-xs); line-height: 1.4; color: var(--pr-ink-2); }
    .ap-score { width: 72px; font-size: var(--pr-text-lg); font-weight: 800; text-align: center !important; font-variant-numeric: tabular-nums; }
    .ap-table tr.is-skip { opacity: .45; }
    .ap-total { display: flex; flex-wrap: wrap; gap: var(--pr-space-md); align-items: center; padding: var(--pr-space-md) var(--pr-space-lg); border-top: 1px solid var(--pr-rule); }
    .ap-total strong { font-size: var(--pr-text-xl); font-variant-numeric: tabular-nums; }
    .ap-grades { display: flex; flex-wrap: wrap; gap: var(--pr-space-xs); margin: 0; padding: 0; list-style: none; }
    .ap-grades li { padding: 2px 10px; border: 1px solid var(--pr-rule); border-radius: var(--pr-pill); font-size: var(--pr-text-xs); color: var(--pr-ink-2); }
    .ap-grades li.is-on { border-color: var(--pr-accent); background: var(--pr-accent-soft); color: var(--pr-ink); font-weight: 800; }
    .ap-sections { display: grid; gap: var(--pr-space-md); padding: var(--pr-space-md) var(--pr-space-lg) var(--pr-space-lg); }
    .ap-two { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap: var(--pr-space-md); }
    .ap-block h3 { margin: 0 0 4px; font-size: var(--pr-text-sm); font-weight: 800; color: var(--pr-ink); }
    .ap-block p { margin: 0; font-size: var(--pr-text-sm); line-height: 1.55; color: var(--pr-ink); white-space: pre-line; }
    .ap-block p.is-empty { color: var(--pr-muted); font-style: italic; }
    .ap-textarea { min-height: 110px; }
    .ap-switch { display: flex; gap: var(--pr-space-xs); align-items: center; padding: var(--pr-space-sm) var(--pr-space-lg); border-bottom: 1px solid var(--pr-rule); font-size: var(--pr-text-sm); }
    .ap-switch input { accent-color: var(--pr-accent-strong); }
    .ap-stage { font-size: var(--pr-text-xs); font-weight: 800; letter-spacing: .04em; text-transform: uppercase; color: var(--pr-ink-2); }
    @media (max-width: 64rem) { .ap-textarea, .ap-table select { font-size: 16px; } }
    @media (prefers-reduced-motion: reduce) { .ap-level label { transition: none; } }
</style>
