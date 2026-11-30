@include('pages.SkLetters._styles')
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">
<style>
    /* Hallmark · shape: app screen · genre: modern-minimal · theme: brand · build: new module on the SK system
     * paper: oklch(98.4% 0.004 265) · accent: oklch(61% 0.17 276) · display: Nunito · body: Nunito
     * nav: kept (Stisla shell) · signature: every attendance point drawn on one map as its circle, beside who may clock in there, with employees of the point type who have no point surfaced as a warning · states: empty, filtered empty, inactive point, employee without point, point used / unused, validation errors, map unavailable
     * axes: light/rounded-sans/chromatic-indigo · posture: app · contrast: pass · v2.0.0 */
    /* Hallmark · pre-emit critique: P4 H4 E4 S4 R4 V4 · weakest: E, coordinates read as bare numbers; answered by a map with every circle and a per-point employee list */
    .ap-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 170px), 1fr)); margin: 0; }
    .ap-stats > div { padding: var(--pr-space-md) var(--pr-space-lg); border-right: 1px solid var(--pr-rule); }
    .ap-stats > div:last-child { border-right: 0; }
    .ap-stats > div.is-warn { background: var(--pr-warn-soft); }
    .ap-stats dt { font-size: var(--pr-text-sm); font-weight: 600; color: var(--pr-ink-2); }
    .ap-stats dd { margin: 2px 0 0; font-size: var(--pr-text-xl); font-weight: 800; font-variant-numeric: tabular-nums; }
    .ap-stats span { display: block; font-size: var(--pr-text-xs); line-height: 1.45; color: var(--pr-ink-2); }

    .ap-map { height: 380px; margin: var(--pr-space-md) var(--pr-space-lg) var(--pr-space-lg); border: 1px solid var(--pr-rule); border-radius: var(--pr-radius); background: var(--pr-paper-2); z-index: 0; }
    .ap-map:focus-visible { outline: 2px solid var(--pr-focus); outline-offset: 2px; }
    .ap-map-state { margin: 0 var(--pr-space-lg) var(--pr-space-md); font-size: var(--pr-text-xs); color: var(--pr-ink-2); }

    .ap-list { margin: 0; padding: 0; list-style: none; }
    .ap-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--pr-space-md); padding: var(--pr-space-md) var(--pr-space-lg); border-bottom: 1px solid var(--pr-rule); }
    .ap-row.is-off { background: var(--pr-paper); }
    .ap-row.is-off .ap-name { color: var(--pr-ink-2); }
    .ap-main { min-width: 0; display: grid; gap: var(--pr-space-2xs); align-content: start; }
    .ap-name { font-size: var(--pr-text-md); font-weight: 700; overflow-wrap: anywhere; }
    .ap-meta { font-size: var(--pr-text-sm); line-height: 1.45; color: var(--pr-ink-2); }
    .ap-people { font-size: var(--pr-text-xs); line-height: 1.5; color: var(--pr-ink-2); }
    .ap-actions { display: flex; flex-wrap: wrap; gap: var(--pr-space-xs); align-items: start; justify-content: flex-end; }
    .ap-actions form { margin: 0; }
    .ap-link { color: var(--pr-accent-strong); text-decoration: underline; text-underline-offset: 2px; }
    .ap-link:focus-visible { outline: 2px solid var(--pr-focus); outline-offset: 2px; }

    .ap-missing { margin: 0; padding: var(--pr-space-sm) var(--pr-space-lg) var(--pr-space-md); font-size: var(--pr-text-sm); line-height: 1.6; color: var(--pr-ink); }

    .ap-coords { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--pr-space-md); padding: 0 var(--pr-space-lg) var(--pr-space-lg); }
    .ap-check { display: flex; align-items: center; gap: var(--pr-space-xs); font-size: var(--pr-text-sm); font-weight: 600; color: var(--pr-ink); }
    .ap-check input { width: 18px; height: 18px; accent-color: var(--pr-accent-strong); }

    @media (max-width: 64rem) {
        .ap-row { grid-template-columns: minmax(0, 1fr); }
        .ap-actions { justify-content: flex-start; }
        .ap-stats > div { border-right: 0; border-bottom: 1px solid var(--pr-rule); }
        .ap-coords { grid-template-columns: minmax(0, 1fr); }
    }
    @media (max-width: 40rem) { .ap-map { height: 300px; } }
</style>
