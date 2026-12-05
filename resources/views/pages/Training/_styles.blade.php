<style>
    /* Hallmark · shape: app screen · genre: modern-minimal · theme: brand · build: full
     * paper: oklch(98.4% 0.004 265) · accent: oklch(61% 0.17 276) · display: Nunito · body: Nunito
     * nav: kept (Stisla shell) · signature: each training beside how many of the people it binds have finished it, and for the employee one page that walks from the material to the quiz to the result
     * states: empty per tab, filtered empty, overdue, out of attempts, failed attempt, passed with review, no quiz confirm, draft preview, archived, pdf loading, pdf error, scripting off
     * axes: light/rounded-sans/chromatic-indigo · posture: app · contrast: pass · v2.0.0 */
    /* Hallmark · pre-emit critique: P4 H4 E4 S4 R4 V4 · weakest: E, a quiz form that can be submitted half done; answered by the counter of unanswered questions beside the submit button */
    /* Hallmark · waive 39b · button.tox-tbtn 28px and the select2 clear control are vendor widgets inside the training form editor and pickers · same sizing as the SOP form */

    .tr-st { display: inline-block; padding: 2px var(--pr-space-xs); border-radius: var(--pr-radius-sm); font-size: var(--pr-text-xs); font-weight: 700; white-space: nowrap; background: var(--pr-paper-2); color: var(--pr-ink-2); }
    .tr-st.is-published, .tr-st.is-completed { background: var(--pr-success-soft); color: var(--pr-success); }
    .tr-st.is-in_progress, .tr-st.is-new { background: var(--pr-accent-soft); color: var(--pr-accent-deep); }
    .tr-st.is-overdue { background: var(--pr-warn-soft); color: var(--pr-warn); }
    .tr-st.is-failed, .tr-st.is-archived { background: var(--pr-error-soft); color: var(--pr-error); }

    /* Pembuat kuis */
    .tr-qs { display: grid; gap: var(--pr-space-md); margin: 0; padding: 0; list-style: none; counter-reset: q; }
    .tr-q { display: grid; gap: var(--pr-space-sm); padding: var(--pr-space-md); border: 1px solid var(--pr-rule); border-radius: var(--pr-radius-sm); background: var(--pr-panel); }
    .tr-q-head { display: flex; gap: var(--pr-space-xs); align-items: center; justify-content: space-between; }
    .tr-q-head strong { font-size: var(--pr-text-sm); }
    .tr-q-head > span { display: inline-flex; gap: var(--pr-space-2xs); }
    .tr-opts { display: grid; gap: var(--pr-space-xs); margin: 0; padding: 0; list-style: none; }
    .tr-opt { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; gap: var(--pr-space-xs); align-items: center; }
    .tr-opt input[type=radio] { width: 18px; height: 18px; accent-color: var(--pr-success); }
    .tr-opt:has(input[type=radio]:checked) .emp-input { border-color: var(--pr-success); background: var(--pr-success-soft); }
    .tr-q-foot { display: flex; flex-wrap: wrap; gap: var(--pr-space-xs); }

    /* Halaman belajar */
    .tr-steps { display: flex; flex-wrap: wrap; gap: var(--pr-space-xs); margin: 0 0 var(--pr-space-md); padding: 0; list-style: none; font-size: var(--pr-text-sm); }
    .tr-steps li { display: inline-flex; gap: var(--pr-space-2xs); align-items: center; padding: var(--pr-space-2xs) var(--pr-space-sm); border-radius: var(--pr-radius-sm); background: var(--pr-paper-2); color: var(--pr-ink-2); }
    .tr-steps li.is-done { background: var(--pr-success-soft); color: var(--pr-success); font-weight: 700; }
    .tr-steps li.is-now { background: var(--pr-accent-soft); color: var(--pr-accent-deep); font-weight: 700; }
    .tr-files { display: grid; gap: var(--pr-space-xs); margin: 0; padding: var(--pr-space-xs) var(--pr-space-lg) var(--pr-space-md); list-style: none; }
    .tr-files a { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; gap: var(--pr-space-sm); align-items: center; min-height: 44px; padding: var(--pr-space-xs) var(--pr-space-sm); border: 1px solid var(--pr-rule); border-radius: var(--pr-radius-sm); color: var(--pr-ink); text-decoration: none; font-size: var(--pr-text-sm); transition: background-color var(--pr-dur-micro) var(--pr-ease); }
    .tr-files a:hover { background: var(--pr-paper); color: var(--pr-ink); text-decoration: none; }
    .tr-files a:focus-visible { outline: 2px solid var(--pr-focus); outline-offset: 2px; }
    .tr-files i { color: var(--pr-accent-deep); }
    .tr-files small { color: var(--pr-ink-2); white-space: nowrap; }
    .tr-video { display: block; width: 100%; max-height: 480px; border-radius: var(--pr-radius-sm); background: var(--pr-ink); }

    .tr-quiz { display: grid; gap: var(--pr-space-md); margin: 0; padding: var(--pr-space-sm) var(--pr-space-lg) var(--pr-space-md); list-style: none; }
    .tr-quiz fieldset { margin: 0; padding: 0; border: 0; min-width: 0; }
    .tr-quiz legend { margin-bottom: var(--pr-space-xs); font-size: var(--pr-text-md); font-weight: 700; color: var(--pr-ink); line-height: 1.5; }
    .tr-choice { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--pr-space-xs); align-items: center; margin: 0 0 var(--pr-space-2xs); padding: var(--pr-space-xs) var(--pr-space-sm); border: 1px solid var(--pr-rule); border-radius: var(--pr-radius-sm); font-size: var(--pr-text-sm); cursor: pointer; transition: border-color var(--pr-dur-micro) var(--pr-ease), background-color var(--pr-dur-micro) var(--pr-ease); }
    .tr-choice:hover { background: var(--pr-paper); }
    .tr-choice:has(input:checked) { border-color: var(--pr-accent); background: var(--pr-accent-soft); }
    .tr-choice:has(input:focus-visible) { outline: 2px solid var(--pr-focus); outline-offset: 2px; }
    .tr-choice input { margin: 0; accent-color: var(--pr-accent-strong); }

    .tr-result { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--pr-space-md); align-items: center; padding: var(--pr-space-md) var(--pr-space-lg); }
    .tr-score { font-size: var(--pr-text-2xl); font-weight: 800; font-variant-numeric: tabular-nums; color: var(--pr-error); }
    .tr-result.is-pass .tr-score { color: var(--pr-success); }
    .tr-result p { margin: 0; font-size: var(--pr-text-sm); line-height: 1.55; }
    .tr-review { display: grid; gap: var(--pr-space-sm); margin: 0; padding: 0 var(--pr-space-lg) var(--pr-space-md); list-style: none; font-size: var(--pr-text-sm); }
    .tr-review li { padding: var(--pr-space-xs) var(--pr-space-sm); border-left: 3px solid var(--pr-error); background: var(--pr-paper); border-radius: 0 var(--pr-radius-sm) var(--pr-radius-sm) 0; }
    .tr-review li.is-ok { border-left-color: var(--pr-success); }
    .tr-review small { display: block; color: var(--pr-ink-2); line-height: 1.5; }

    @media (prefers-reduced-motion: reduce) {
        .tr-files a, .tr-choice { transition: none; }
    }
</style>
