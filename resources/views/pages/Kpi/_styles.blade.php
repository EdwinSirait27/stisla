@include('pages.Appraisal._styles')
<style>
    /* KPI: tabel indikator memakai .ap-table dari appraisal */
    .kp-table { min-width: 980px; }
    .kp-table td.kp-num, .kp-table th.kp-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .kp-table input.emp-input { height: 34px; max-width: 130px; text-align: right; font-size: var(--pr-text-sm); font-variant-numeric: tabular-nums; }
    .kp-table textarea.ba-textarea { min-height: 34px; height: 34px; min-width: 160px; font-size: var(--pr-text-xs); }
    .kp-dir { display: inline-block; margin-top: 2px; padding: 0 6px; border-radius: var(--pr-pill); background: var(--pr-paper-2); font-size: 11px; font-weight: 700; color: var(--pr-ink-2); }
    .kp-dir.is-lower { background: var(--pr-warn-soft); color: var(--pr-warn); }
    .kp-score { font-weight: 800; }
    .kp-foot td { background: var(--pr-paper); font-weight: 800; }
    @media (max-width: 64rem) { .kp-table input.emp-input, .kp-table textarea.ba-textarea { font-size: 16px; } }
</style>
