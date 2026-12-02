@extends('layouts.app')
@section('title', 'Karyawan')
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    <style>
        /* Hallmark · shape: app screen · genre: modern-minimal · theme: brand · redesign: full
         * paper: oklch(98.4% 0.004 265) · accent: oklch(61% 0.17 276) · display: Nunito · body: Nunito
         * nav: kept (Stisla shell) · signature: who is on the payroll right now, filterable, with the org chart beneath · states: manage, SPV, view-only, empty filter, no chart yet
         * axes: light/rounded-sans/chromatic-indigo · posture: app · contrast: pass · v2.0.0 */
        /* Hallmark · pre-emit critique: P4 H4 E4 S4 R4 V4 · weakest: H, a wide table; answered by folding NIP and position under the name */
        /* Hallmark · waive 48: org chart SVG keeps its per-grading palette (data colours set in JS) */
        :root {
            --pr-paper: oklch(98.4% 0.004 265);
            --pr-panel: oklch(100% 0 0);
            --pr-paper-2: oklch(96.6% 0.006 265);
            --pr-ink: oklch(27% 0.03 265);
            --pr-ink-2: oklch(42% 0.03 265);
            --pr-muted: oklch(55% 0.025 265);
            --pr-rule: oklch(91.5% 0.008 265);
            --pr-field-edge: oklch(62% 0.02 265); /* tepi input & garis bagan, minimal 3:1 terhadap panel */
            --pr-accent: oklch(61% 0.17 276);
            --pr-accent-strong: oklch(52% 0.18 276);
            --pr-accent-deep: oklch(45% 0.17 276);
            --pr-accent-soft: oklch(95% 0.03 276);
            --pr-accent-ink: oklch(100% 0 0);
            --pr-focus: oklch(61% 0.17 276);
            --pr-success: oklch(50% 0.12 150);
            --pr-success-soft: oklch(96% 0.035 150);
            --pr-warn: oklch(52% 0.12 70);
            --pr-warn-soft: oklch(96.5% 0.045 85);
            --pr-error: oklch(52% 0.19 27);
            --pr-error-soft: oklch(96.5% 0.025 27);
            --pr-shadow-pressed: oklch(27% 0.03 265 / .12);
            --pr-font: "Nunito", "Segoe UI", system-ui, sans-serif;

            --pr-text-xs: 0.75rem;
            --pr-text-sm: 0.8125rem;
            --pr-text-md: 0.9375rem;
            --pr-text-lg: 1.125rem;
            --pr-text-xl: 1.35rem;
            --pr-text-2xl: 1.6rem;
            --pr-space-2xs: 4px;
            --pr-space-xs: 8px;
            --pr-space-sm: 12px;
            --pr-space-md: 16px;
            --pr-space-lg: 24px;
            --pr-radius: 8px;
            --pr-radius-sm: 6px;
            --pr-pill: 999px;
            --pr-dur-micro: 120ms;
            --pr-ease: cubic-bezier(0.16, 1, 0.3, 1);
        }

        html,
        body {
            overflow-x: clip;
        }

        .pr {
            font-family: var(--pr-font);
            color: var(--pr-ink);
        }

        .pr [hidden] {
            display: none !important;
        }

        .pr :focus-visible {
            outline: 2px solid var(--pr-focus);
            outline-offset: 2px;
        }

        .pr .num {
            text-align: right;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        /* ── Head ── */
        .pr-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: var(--pr-space-md);
            margin-bottom: var(--pr-space-lg);
            padding: var(--pr-space-md) var(--pr-space-lg);
            background: var(--pr-panel);
            border: 1px solid var(--pr-rule);
            border-radius: var(--pr-radius);
            position: relative;
            z-index: 2;
        }

        .pr-crumbs {
            display: flex;
            flex-wrap: wrap;
            gap: var(--pr-space-xs);
            font-size: var(--pr-text-sm);
            color: var(--pr-muted);
            margin: 0 0 var(--pr-space-2xs);
            padding: 0;
            list-style: none;
        }

        .pr-crumbs li+li::before {
            content: "/";
            margin-right: var(--pr-space-xs);
            color: var(--pr-rule);
        }

        .pr-title {
            font-size: var(--pr-text-2xl);
            font-weight: 700;
            line-height: 1.15;
            color: var(--pr-ink);
            margin: 0;
            overflow-wrap: break-word;
            min-width: 0;
            text-wrap: balance;
        }

        .pr-lede {
            margin: var(--pr-space-xs) 0 0;
            line-height: 1.5;
            font-size: var(--pr-text-sm);
            color: var(--pr-ink-2);
            max-width: 72ch;
        }

        /* ── Buttons ── */
        .pr-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: var(--pr-space-xs);
            min-height: 36px;
            padding: 0 var(--pr-space-md);
            border-radius: var(--pr-radius-sm);
            border: 1px solid var(--pr-rule);
            background: var(--pr-panel);
            color: var(--pr-ink);
            font-family: var(--pr-font);
            font-size: var(--pr-text-sm);
            font-weight: 600;
            line-height: 1;
            text-decoration: none;
            white-space: nowrap;
            cursor: pointer;
            transition: background-color var(--pr-dur-micro) var(--pr-ease), border-color var(--pr-dur-micro) var(--pr-ease), color var(--pr-dur-micro) var(--pr-ease);
        }

        .pr-btn:hover {
            background: var(--pr-paper-2);
            color: var(--pr-ink);
            text-decoration: none;
        }

        .pr-btn:active {
            background: var(--pr-rule);
        }

        .pr-btn:disabled {
            opacity: .55;
            cursor: not-allowed;
        }

        .pr-btn i {
            font-size: .85em;
        }

        .pr-btn-primary {
            background: var(--pr-accent-strong);
            border-color: var(--pr-accent-strong);
            color: var(--pr-accent-ink);
        }

        .pr-btn-primary:hover,
        .pr-btn-primary:active {
            background: var(--pr-accent-deep);
            border-color: var(--pr-accent-deep);
            color: var(--pr-accent-ink);
        }

        .pr-btn-primary:disabled:hover {
            background: var(--pr-accent-strong);
        }

        .pr-btn-ghost {
            border-color: transparent;
            background: transparent;
            color: var(--pr-ink-2);
        }

        .pr-btn-warn {
            color: var(--pr-warn);
        }

        .pr-btn-warn:hover {
            background: var(--pr-warn-soft);
            border-color: var(--pr-warn);
            color: var(--pr-warn);
        }

        .pr-btn-danger {
            color: var(--pr-error);
        }

        .pr-btn-danger:hover {
            background: var(--pr-error-soft);
            border-color: var(--pr-error);
            color: var(--pr-error);
        }

        /* ── Badges ── */
        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: var(--pr-pill);
            font-size: var(--pr-text-xs);
            font-weight: 700;
            white-space: nowrap;
            background: var(--pr-paper-2);
            color: var(--pr-ink-2);
        }

        .status-badge.is-open {
            background: var(--pr-success-soft);
            color: var(--pr-success);
        }

        .status-badge.is-closed {
            background: var(--pr-warn-soft);
            color: var(--pr-warn);
        }

        .status-badge.is-locked {
            background: var(--pr-paper-2);
            color: var(--pr-ink-2);
        }

        /* ── Panels ── */
        .pr-panel {
            background: var(--pr-panel);
            border: 1px solid var(--pr-rule);
            border-radius: var(--pr-radius);
            margin-bottom: var(--pr-space-lg);
        }

        .pr-panel-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: var(--pr-space-sm);
            padding: var(--pr-space-md) var(--pr-space-lg);
            border-bottom: 1px solid var(--pr-rule);
        }

        .pr-panel-title {
            font-size: var(--pr-text-md);
            font-weight: 700;
            color: var(--pr-ink);
            margin: 0;
        }

        .pr-panel-sub {
            display: block;
            font-size: var(--pr-text-sm);
            color: var(--pr-muted);
        }

        .pr-section-title {
            font-size: var(--pr-text-md);
            font-weight: 700;
            color: var(--pr-ink);
            margin: 0 0 var(--pr-space-sm);
        }

        /* ── Toolbar ── */
        .pr-toolbar {
            display: flex;
            align-items: flex-end;
            flex-wrap: wrap;
            gap: var(--pr-space-sm);
            padding: var(--pr-space-sm) var(--pr-space-lg);
            border-bottom: 1px solid var(--pr-rule);
        }

        .pr-toolbar .pr-field {
            margin: 0;
            min-width: 140px;
        }

        .pr-toolbar-actions {
            display: flex;
            gap: var(--pr-space-xs);
        }

        .pr-tabs {
            display: inline-flex;
            padding: var(--pr-space-2xs);
            gap: var(--pr-space-2xs);
            border-radius: var(--pr-radius-sm);
            background: var(--pr-paper-2);
        }

        .pr-tabs button {
            min-height: 30px;
            padding: 0 var(--pr-space-sm);
            border: 0;
            border-radius: 4px;
            background: transparent;
            font-family: var(--pr-font);
            font-size: var(--pr-text-sm);
            font-weight: 600;
            color: var(--pr-ink-2);
            cursor: pointer;
            transition: background-color var(--pr-dur-micro) var(--pr-ease), color var(--pr-dur-micro) var(--pr-ease);
        }

        .pr-tabs button:hover {
            color: var(--pr-ink);
        }

        .pr-tabs button[aria-pressed="true"] {
            background: var(--pr-panel);
            color: var(--pr-ink);
            box-shadow: 0 1px 2px var(--pr-shadow-pressed);
        }

        .pr-tabs .pr-tab-count {
            margin-left: var(--pr-space-2xs);
            color: var(--pr-muted);
            font-variant-numeric: tabular-nums;
        }

        /* ── Table ── */
        .pr-table-wrap {
            padding: var(--pr-space-xs) var(--pr-space-lg) var(--pr-space-md);
            overflow-x: auto;
        }

        #period-table {
            width: 100% !important;
            font-size: var(--pr-text-sm);
            border-collapse: collapse;
        }

        #period-table thead th {
            background: var(--pr-panel);
            color: var(--pr-ink-2);
            font-size: var(--pr-text-xs);
            font-weight: 700;
            padding: var(--pr-space-sm) var(--pr-space-xs);
            border: 0;
            border-bottom: 1px solid var(--pr-rule);
            white-space: nowrap;
        }

        #period-table thead th.sorting,
        #period-table thead th.sorting_asc,
        #period-table thead th.sorting_desc {
            padding-right: var(--pr-space-lg);
        }

        #period-table tbody td {
            padding: var(--pr-space-sm) var(--pr-space-xs);
            vertical-align: middle;
            border: 0;
            border-bottom: 1px solid var(--pr-rule);
            color: var(--pr-ink);
        }

        #period-table tbody tr:hover td {
            background: var(--pr-paper);
        }

        .pr-cell-name {
            display: block;
            font-weight: 700;
        }

        .pr-cell-sub {
            display: block;
            font-size: var(--pr-text-xs);
            color: var(--pr-muted);
            white-space: nowrap;
        }

        .pr-mini {
            min-width: 140px;
        }

        .pr-mini .pr-bar {
            height: 6px;
            margin: 0 0 var(--pr-space-2xs);
        }

        .pr-muted {
            color: var(--pr-muted);
        }

        /* Row actions (HTML from PayrollPeriodController::getPayrollPeriod) */
        .action-wrap {
            display: flex;
            gap: var(--pr-space-2xs);
            justify-content: center;
        }

        .act-btn {
            width: 32px;
            height: 32px;
            border-radius: var(--pr-radius-sm);
            border: 1px solid var(--pr-rule);
            background: var(--pr-panel);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: var(--pr-ink-2);
            font-size: var(--pr-text-xs);
            text-decoration: none;
            transition: background-color var(--pr-dur-micro) var(--pr-ease), color var(--pr-dur-micro) var(--pr-ease), border-color var(--pr-dur-micro) var(--pr-ease);
        }

        .act-btn:hover {
            background: var(--pr-paper-2);
            color: var(--pr-ink);
            text-decoration: none;
        }

        .act-btn.act-warning:hover {
            background: var(--pr-warn-soft);
            border-color: var(--pr-warn);
            color: var(--pr-warn);
        }

        .act-btn.act-danger:hover {
            background: var(--pr-error-soft);
            border-color: var(--pr-error);
            color: var(--pr-error);
        }

        /* DataTables chrome */
        .pr-dt-bottom {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: var(--pr-space-sm);
            padding-top: var(--pr-space-md);
        }

        .pr .dataTables_wrapper .dataTables_info,
        .pr .dataTables_wrapper .dataTables_paginate {
            float: none;
            padding: 0;
            font-size: var(--pr-text-sm);
            color: var(--pr-ink-2);
        }

        .pr .dataTables_wrapper .dataTables_paginate .paginate_button {
            min-width: 32px;
            min-height: 32px;
            margin: 0 0 0 var(--pr-space-2xs) !important;
            padding: 0 var(--pr-space-sm) !important;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 1px solid var(--pr-rule) !important;
            border-radius: var(--pr-radius-sm);
            background: var(--pr-panel) !important;
            color: var(--pr-ink) !important;
            font-weight: 600;
        }

        .pr .dataTables_wrapper .dataTables_paginate .paginate_button.current,
        .pr .dataTables_wrapper .dataTables_paginate .paginate_button.current:hover {
            background: var(--pr-accent-soft) !important;
            border-color: var(--pr-accent) !important;
            color: var(--pr-accent-strong) !important;
        }

        .pr .dataTables_wrapper .dataTables_paginate .paginate_button.disabled,
        .pr .dataTables_wrapper .dataTables_paginate .paginate_button.disabled:hover {
            opacity: .55;
            cursor: not-allowed;
        }

        .pr .dataTables_wrapper .dataTables_processing {
            background: var(--pr-panel);
            border: 1px solid var(--pr-rule);
            border-radius: var(--pr-radius-sm);
            color: var(--pr-ink-2);
            font-size: var(--pr-text-sm);
        }

        .pr-actions {
            display: flex;
            flex-wrap: wrap;
            gap: var(--pr-space-xs);
        }

        .pr-hello {
            display: flex;
            align-items: center;
            gap: var(--pr-space-md);
        }

        .pr-avatar {
            width: 56px;
            height: 56px;
            border-radius: 50%;
            object-fit: cover;
            flex-shrink: 0;
            border: 1px solid var(--pr-rule);
        }

        .pr-hello-date {
            margin: 0 0 2px;
            font-size: var(--pr-text-sm);
            color: var(--pr-muted);
        }

        .pr-btn-sm {
            min-height: 32px;
            padding: 0 var(--pr-space-sm);
            font-size: var(--pr-text-xs);
        }
        .pr-empty-note {
            margin: 0;
            padding: var(--pr-space-md) var(--pr-space-lg);
            font-size: var(--pr-text-sm);
            color: var(--pr-muted);
        }
        .pr-note {
            margin: auto 0 0;
            padding: var(--pr-space-sm) var(--pr-space-lg);
            border-top: 1px solid var(--pr-rule);
            font-size: var(--pr-text-xs);
            line-height: 1.5;
            color: var(--pr-ink-2);
        }
        .status-badge.is-pending {
            background: var(--pr-warn-soft);
            color: var(--pr-warn);
        }

        .status-badge.is-approved {
            background: var(--pr-success-soft);
            color: var(--pr-success);
        }

        .status-badge.is-rejected {
            background: var(--pr-error-soft);
            color: var(--pr-error);
        }

        .pr-search {
            position: relative;
            display: inline-flex;
            align-items: center;
        }

        .pr-search i {
            position: absolute;
            left: var(--pr-space-sm);
            font-size: var(--pr-text-xs);
            color: var(--pr-muted);
            pointer-events: none;
        }

        .pr-search input {
            width: 240px;
            min-height: 32px;
            padding: 0 var(--pr-space-sm) 0 32px;
            border: 1px solid var(--pr-rule);
            border-radius: var(--pr-radius-sm);
            background: var(--pr-panel);
            font-family: var(--pr-font);
            font-size: var(--pr-text-sm);
            color: var(--pr-ink);
        }

        .pr-search input:focus-visible {
            outline-offset: -1px;
        }


        /* ── Karyawan ── */
        .sr-only {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
        }

        .status-badge.is-type { background: var(--pr-accent-soft); color: var(--pr-accent-deep); }
        .status-badge.is-draft { background: var(--pr-paper-2); color: var(--pr-ink-2); }
        .status-badge.is-open { background: var(--pr-accent-soft); color: var(--pr-accent-deep); }

        /* Stat strip */
        .emp-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 170px), 1fr));
            margin: 0;
        }

        .emp-stats > div {
            padding: var(--pr-space-md) var(--pr-space-lg);
            border-right: 1px solid var(--pr-rule);
        }

        .emp-stats > div:last-child {
            border-right: 0;
        }

        .emp-stats dt {
            font-size: var(--pr-text-sm);
            font-weight: 600;
            color: var(--pr-ink-2);
        }

        .emp-stats dd {
            margin: 2px 0 0;
            font-size: var(--pr-text-2xl);
            font-weight: 800;
            font-variant-numeric: tabular-nums;
            color: var(--pr-ink);
        }

        .emp-stats button {
            margin-top: 2px;
            padding: 0;
            border: 0;
            background: none;
            font-family: var(--pr-font);
            font-size: var(--pr-text-xs);
            font-weight: 700;
            color: var(--pr-accent-strong);
            cursor: pointer;
        }

        .emp-stats button:hover {
            text-decoration: underline;
        }

        .emp-stats button:focus-visible {
            outline: 2px solid var(--pr-focus);
            outline-offset: 2px;
        }

        /* Toolbar & select */
        .emp-filters {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: var(--pr-space-sm);
            padding: var(--pr-space-sm) var(--pr-space-lg);
            border-bottom: 1px solid var(--pr-rule);
        }

        .emp-filters .pr-field {
            flex: 1 1 150px;
            max-width: 220px;
            min-width: 0;
        }

        .emp-filters .pr-field label {
            display: block;
            margin-bottom: 4px;
            font-size: var(--pr-text-xs);
            font-weight: 600;
            color: var(--pr-ink-2);
        }

        .emp-select,
        .emp-input {
            width: 100%;
            min-height: 36px;
            padding: 0 var(--pr-space-sm);
            border: 1px solid var(--pr-rule);
            border-radius: var(--pr-radius-sm);
            background: var(--pr-panel);
            font-family: var(--pr-font);
            font-size: var(--pr-text-sm);
            color: var(--pr-ink);
        }

        .emp-select:focus-visible,
        .emp-input:focus-visible {
            outline: 2px solid var(--pr-focus);
            outline-offset: 0;
        }

        .emp-filter-actions {
            display: flex;
            flex-wrap: wrap;
            gap: var(--pr-space-xs);
            margin-left: auto;
        }

        .select2-container--default .select2-selection--single,
        .select2-container--default .select2-selection--multiple {
            min-height: 36px;
            border: 1px solid var(--pr-rule);
            border-radius: var(--pr-radius-sm);
            font-family: var(--pr-font);
        }

        .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 34px;
            padding-left: 12px;
            font-size: var(--pr-text-sm);
            color: var(--pr-ink);
        }

        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 34px;
        }

        .select2-container--default .select2-selection--multiple .select2-selection__choice {
            border: 0;
            border-radius: var(--pr-pill);
            background: var(--pr-accent-soft);
            font-size: var(--pr-text-xs);
            font-weight: 700;
            color: var(--pr-accent-deep);
        }

        /* Tabel */
        .emp-cell {
            display: flex;
            align-items: center;
            gap: var(--pr-space-sm);
            min-width: 200px;
        }

        .emp-avatar {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: var(--pr-accent-soft);
            font-size: var(--pr-text-xs);
            font-weight: 800;
            color: var(--pr-accent-deep);
        }

        .emp-los {
            font-size: var(--pr-text-xs);
            color: var(--pr-ink-2);
            white-space: nowrap;
        }

        /* Bagan organisasi */
        .oc-tools { display: flex; flex-wrap: wrap; align-items: flex-end; gap: var(--pr-space-sm); padding: var(--pr-space-sm) var(--pr-space-lg); border-bottom: 1px solid var(--pr-rule); }
        .oc-tools .pr-field { flex: 0 1 220px; min-width: 0; }
        .oc-tools .pr-field label { display: block; margin-bottom: var(--pr-space-2xs); font-size: var(--pr-text-xs); font-weight: 600; color: var(--pr-ink-2); }
        .oc-tools .oc-search { flex: 1 1 240px; }
        .oc-tools .oc-search input { box-sizing: border-box; width: 100%; height: 38px; padding: 0 var(--pr-space-sm); border: 1px solid var(--pr-field-edge); border-radius: var(--pr-radius-sm); background: var(--pr-panel); font: inherit; font-size: var(--pr-text-sm); color: var(--pr-ink); }
        .oc-tools .oc-search input:focus-visible { outline: 2px solid var(--pr-focus); outline-offset: 0; }
        .oc-actions { display: flex; flex-wrap: wrap; gap: var(--pr-space-xs); }
        .oc-zoom { display: flex; flex-wrap: wrap; align-items: center; gap: var(--pr-space-2xs); margin-left: auto; }
        .oc-zoom output { min-width: 44px; text-align: center; font-size: var(--pr-text-xs); font-weight: 700; font-variant-numeric: tabular-nums; color: var(--pr-ink-2); }
        .oc-note { min-height: 1.4em; margin: 0; line-height: 1.5; padding: var(--pr-space-2xs) var(--pr-space-lg) 0; font-size: var(--pr-text-xs); color: var(--pr-ink-2); }
        .oc-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr)); margin: var(--pr-space-xs) 0 0; border-top: 1px solid var(--pr-rule); border-bottom: 1px solid var(--pr-rule); }
        .oc-stats > div { padding: var(--pr-space-sm) var(--pr-space-lg); border-right: 1px solid var(--pr-rule); }
        .oc-stats > div:last-child { border-right: 0; }
        .oc-stats dt { font-size: var(--pr-text-xs); font-weight: 700; color: var(--pr-ink-2); }
        .oc-stats dd { margin: 2px 0 0; font-size: var(--pr-text-xl); font-weight: 800; font-variant-numeric: tabular-nums; color: var(--pr-ink); }
        .oc-stats dd small { display: block; font-size: var(--pr-text-xs); font-weight: 400; line-height: 1.4; color: var(--pr-ink-2); }
        .oc-stats .is-warn dd { color: var(--pr-warn); }
        .oc-legend { display: flex; flex-wrap: wrap; gap: var(--pr-space-xs) var(--pr-space-lg); padding: var(--pr-space-xs) var(--pr-space-lg); border-bottom: 1px solid var(--pr-rule); font-size: var(--pr-text-xs); color: var(--pr-ink-2); }
        .oc-legend span { display: inline-flex; align-items: center; gap: var(--pr-space-xs); }
        .oc-swatch { display: inline-block; width: 28px; height: 0; border-top: 2px solid var(--pr-field-edge); }
        .oc-swatch.is-inferred { border-top-style: dashed; }

        #chart-area { position: relative; height: min(72vh, 720px); min-height: 420px; overflow: hidden; background: var(--pr-paper); cursor: grab; border-radius: 0 0 var(--pr-radius) var(--pr-radius); touch-action: none; user-select: none; }
        #chart-area.is-panning { cursor: grabbing; }
        #chart-placeholder { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: var(--pr-space-xs); height: 100%; padding: var(--pr-space-lg); text-align: center; font-size: var(--pr-text-sm); color: var(--pr-ink-2); }
        #chart-placeholder.is-error { color: var(--pr-error); }
        .oc-canvas { position: absolute; top: 0; left: 0; transform-origin: 0 0; }
        .oc-lines { position: absolute; top: 0; left: 0; overflow: visible; pointer-events: none; }
        .oc-lines path { fill: none; stroke: var(--pr-field-edge); stroke-width: 1.5; }
        .oc-lines path.is-inferred { stroke-dasharray: 5 4; }
        .oc-card { position: absolute; display: grid; grid-template-columns: 44px minmax(0, 1fr); gap: var(--pr-space-sm); align-items: center; box-sizing: border-box; width: 232px; height: 88px; padding: var(--pr-space-sm); border: 1px solid var(--pr-rule); border-radius: var(--pr-radius); background: var(--pr-panel); text-align: left; font: inherit; color: var(--pr-ink); cursor: pointer; transition: border-color var(--pr-dur-micro) var(--pr-ease), box-shadow var(--pr-dur-micro) var(--pr-ease); }
        .oc-card:hover { border-color: var(--pr-accent); }
        .oc-card:focus-visible { outline: 2px solid var(--pr-focus); outline-offset: 2px; }
        .oc-card.is-selected { border-color: var(--pr-accent); box-shadow: 0 0 0 3px var(--pr-accent-soft); }
        .oc-card.is-match { border-color: var(--pr-warn); box-shadow: 0 0 0 3px var(--pr-warn-soft); }
        .oc-avatar { display: grid; place-items: center; width: 44px; height: 44px; border-radius: 50%; overflow: hidden; background: var(--pr-accent-soft); color: var(--pr-accent-deep); font-size: var(--pr-text-sm); font-weight: 800; }
        .oc-avatar img { width: 100%; height: 100%; object-fit: cover; }
        .oc-avatar.is-lg { width: 56px; height: 56px; flex: none; font-size: var(--pr-text-md); }
        .oc-body { display: grid; gap: 1px; min-width: 0; }
        .oc-name, .oc-role, .oc-meta { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .oc-name { font-size: var(--pr-text-sm); font-weight: 800; }
        .oc-role { font-size: var(--pr-text-xs); color: var(--pr-ink); }
        .oc-meta { font-size: var(--pr-text-xs); color: var(--pr-ink-2); }
        .oc-pending { color: var(--pr-warn); font-weight: 700; }
        .oc-toggle { position: absolute; display: inline-flex; align-items: center; gap: var(--pr-space-2xs); height: 28px; padding: 0 var(--pr-space-sm); border: 1px solid var(--pr-rule); border-radius: var(--pr-pill); background: var(--pr-panel); font: inherit; font-size: var(--pr-text-xs); font-weight: 700; color: var(--pr-ink-2); cursor: pointer; white-space: nowrap; transform: translate(-50%, -50%); transition: border-color var(--pr-dur-micro) var(--pr-ease); }
        .oc-toggle:hover { border-color: var(--pr-accent); color: var(--pr-accent-deep); }
        .oc-toggle:focus-visible { outline: 2px solid var(--pr-focus); outline-offset: 2px; }
        .oc-toggle[aria-expanded="false"] { border-color: var(--pr-accent); background: var(--pr-accent-soft); color: var(--pr-accent-deep); }
        .oc-up { position: absolute; max-width: 232px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: var(--pr-text-xs); color: var(--pr-ink-2); }

        .oc-detail { position: absolute; top: var(--pr-space-sm); right: var(--pr-space-sm); bottom: var(--pr-space-sm); z-index: 3; box-sizing: border-box; width: min(340px, calc(100% - 24px)); overflow: auto; padding: var(--pr-space-md); border: 1px solid var(--pr-rule); border-radius: var(--pr-radius); background: var(--pr-panel); box-shadow: 0 8px 24px var(--pr-shadow-pressed); cursor: auto; user-select: text; }
        .oc-detail-head { display: flex; gap: var(--pr-space-sm); align-items: flex-start; margin-bottom: var(--pr-space-md); }
        .oc-detail-head > div { flex: 1; min-width: 0; }
        .oc-detail-head h3 { margin: 0; font-size: var(--pr-text-md); font-weight: 800; color: var(--pr-ink); overflow-wrap: anywhere; }
        .oc-detail-head p { margin: 2px 0 0; font-size: var(--pr-text-xs); color: var(--pr-ink-2); }
        .oc-dl { display: grid; gap: var(--pr-space-xs); margin: 0 0 var(--pr-space-md); }
        .oc-dl dt { font-size: var(--pr-text-xs); font-weight: 700; color: var(--pr-ink-2); }
        .oc-dl dd { margin: 0; font-size: var(--pr-text-sm); color: var(--pr-ink); overflow-wrap: anywhere; }
        .oc-dl dd small { display: block; font-size: var(--pr-text-xs); color: var(--pr-ink-2); }
        .oc-dl dd small.is-warn { color: var(--pr-warn); }
        .oc-detail h4 { margin: 0 0 var(--pr-space-xs); font-size: var(--pr-text-sm); font-weight: 700; color: var(--pr-ink); }
        .oc-people { display: grid; gap: var(--pr-space-2xs); margin: 0 0 var(--pr-space-md); padding: 0; list-style: none; }
        .oc-link { display: block; width: 100%; padding: var(--pr-space-2xs) var(--pr-space-xs); border: 0; border-radius: var(--pr-radius-sm); background: none; text-align: left; font: inherit; font-size: var(--pr-text-sm); color: var(--pr-accent-strong); cursor: pointer; }
        .oc-link:hover { background: var(--pr-accent-soft); }
        .oc-link:focus-visible { outline: 2px solid var(--pr-focus); outline-offset: 0; }
        .oc-link small { display: block; color: var(--pr-ink-2); }

        @media (max-width: 64rem) {
            .oc-zoom { margin-left: 0; }
            .oc-stats > div { border-right: 0; border-bottom: 1px solid var(--pr-rule); }
        }
        @media (prefers-reduced-motion: reduce) {
            .oc-card, .oc-toggle { transition: none; }
        }

        /* Profil (show) */
        .emp-avatar-lg {
            width: 84px;
            height: 84px;
            border-radius: 50%;
            object-fit: cover;
            flex-shrink: 0;
            border: 1px solid var(--pr-rule);
            background: var(--pr-accent-soft);
        }

        .emp-initials-lg {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: var(--pr-text-2xl);
            font-weight: 800;
            color: var(--pr-accent-deep);
        }

        .emp-chips {
            display: flex;
            flex-wrap: wrap;
            gap: var(--pr-space-2xs);
            margin-top: var(--pr-space-xs);
        }

        .emp-chip {
            display: inline-block;
            padding: 2px 10px;
            border-radius: var(--pr-pill);
            background: var(--pr-paper-2);
            font-size: var(--pr-text-xs);
            font-weight: 600;
            color: var(--pr-ink-2);
        }

        .emp-facts {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr));
            margin: 0;
        }

        .emp-facts > div {
            padding: var(--pr-space-md) var(--pr-space-lg);
            border-right: 1px solid var(--pr-rule);
        }

        .emp-facts > div:last-child {
            border-right: 0;
        }

        .emp-facts dt {
            font-size: var(--pr-text-xs);
            font-weight: 600;
            color: var(--pr-ink-2);
        }

        .emp-facts dd {
            margin: 2px 0 0;
            font-size: var(--pr-text-md);
            font-weight: 800;
            color: var(--pr-ink);
        }

        .emp-facts dd small {
            display: block;
            font-size: var(--pr-text-xs);
            font-weight: 500;
            color: var(--pr-muted);
        }

        .emp-facts dd.is-warn {
            color: var(--pr-warn);
        }

        .emp-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
            gap: var(--pr-space-lg);
            align-items: start;
        }

        .emp-col {
            display: flex;
            flex-direction: column;
            gap: var(--pr-space-lg);
            min-width: 0;
        }

        .emp-col .pr-panel {
            margin-bottom: 0;
        }

        .emp-dl {
            margin: 0;
            padding: var(--pr-space-xs) var(--pr-space-lg) var(--pr-space-md);
        }

        .emp-dl > div {
            display: grid;
            grid-template-columns: minmax(0, 40%) minmax(0, 1fr);
            gap: var(--pr-space-sm);
            padding: 5px 0;
        }

        .emp-dl dt {
            font-size: var(--pr-text-sm);
            font-weight: 600;
            color: var(--pr-ink-2);
        }

        .emp-dl dd {
            margin: 0;
            font-size: var(--pr-text-sm);
            font-weight: 600;
            color: var(--pr-ink);
            overflow-wrap: anywhere;
        }

        .emp-dl dd.is-empty {
            font-weight: 500;
            color: var(--pr-muted);
        }

        .emp-list {
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .emp-list li {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: var(--pr-space-sm);
            padding: var(--pr-space-sm) var(--pr-space-lg);
            border-top: 1px solid var(--pr-rule);
        }

        .emp-list li:first-child {
            border-top: 0;
        }

        .emp-list-name {
            display: block;
            font-size: var(--pr-text-sm);
            font-weight: 700;
            color: var(--pr-ink);
        }

        .emp-list-sub {
            display: block;
            font-size: var(--pr-text-xs);
            color: var(--pr-muted);
        }

        .emp-list a {
            color: var(--pr-ink);
        }

        .emp-placement {
            padding: var(--pr-space-sm) var(--pr-space-lg) var(--pr-space-md);
        }

        .emp-placement + .emp-placement {
            border-top: 1px solid var(--pr-rule);
        }

        .emp-placement h3 {
            margin: 0 0 var(--pr-space-xs);
            font-size: var(--pr-text-xs);
            font-weight: 700;
            color: var(--pr-ink-2);
        }

        .emp-pills {
            display: flex;
            flex-wrap: wrap;
            gap: var(--pr-space-2xs);
        }

        .emp-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 10px;
            border: 1px solid var(--pr-rule);
            border-radius: var(--pr-pill);
            font-size: var(--pr-text-sm);
            font-weight: 600;
            color: var(--pr-ink);
        }

        .emp-pill.is-primary {
            border-color: var(--pr-accent);
            background: var(--pr-accent-soft);
            color: var(--pr-accent-deep);
        }

        .emp-photos {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: var(--pr-space-sm);
            padding: var(--pr-space-md) var(--pr-space-lg);
        }

        .emp-photo span {
            display: block;
            margin-bottom: 4px;
            font-size: var(--pr-text-xs);
            font-weight: 700;
            color: var(--pr-ink-2);
        }

        .emp-photo-box {
            display: flex;
            align-items: center;
            justify-content: center;
            aspect-ratio: 4 / 3;
            border: 1px dashed var(--pr-rule);
            border-radius: var(--pr-radius-sm);
            background: var(--pr-paper);
            overflow: hidden;
            font-size: var(--pr-text-xs);
            color: var(--pr-muted);
        }

        .emp-photo-box img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .emp-photo-box a {
            display: block;
            width: 100%;
            height: 100%;
        }

        .emp-money {
            font-variant-numeric: tabular-nums;
        }

        /* Form */
        .emp-form-grid {
            display: grid;
            grid-template-columns: minmax(0, 220px) minmax(0, 1fr);
            gap: var(--pr-space-lg);
            align-items: start;
        }

        .emp-toc {
            position: sticky;
            top: 90px;
            margin: 0;
            padding: var(--pr-space-sm);
            list-style: none;
        }

        .emp-toc a {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: var(--pr-space-xs);
            padding: 8px 12px;
            border-radius: var(--pr-radius-sm);
            font-size: var(--pr-text-sm);
            font-weight: 700;
            color: var(--pr-ink-2);
            text-decoration: none;
        }

        .emp-toc a:hover {
            background: var(--pr-paper-2);
            color: var(--pr-ink);
            text-decoration: none;
        }

        .emp-toc a:focus-visible {
            outline: 2px solid var(--pr-focus);
            outline-offset: 1px;
        }

        .emp-toc .emp-toc-err {
            min-width: 20px;
            padding: 0 6px;
            border-radius: var(--pr-pill);
            background: var(--pr-error-soft);
            font-size: var(--pr-text-xs);
            text-align: center;
            color: var(--pr-error);
        }

        .emp-sections {
            display: flex;
            flex-direction: column;
            gap: var(--pr-space-lg);
            min-width: 0;
        }

        .emp-sections > .pr-panel {
            margin-bottom: 0;
            scroll-margin-top: 90px;
        }

        .emp-fields {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: var(--pr-space-md) var(--pr-space-lg);
            padding: var(--pr-space-md) var(--pr-space-lg) var(--pr-space-lg);
        }

        .emp-fields.is-3 {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }

        .emp-field {
            min-width: 0;
        }

        .emp-field.is-wide {
            grid-column: 1 / -1;
        }

        .emp-field > label,
        .emp-field > .emp-label {
            display: block;
            margin-bottom: 4px;
            font-size: var(--pr-text-sm);
            font-weight: 700;
            color: var(--pr-ink);
        }

        .emp-req {
            color: var(--pr-error);
        }

        .emp-field .emp-input,
        .emp-field .emp-select,
        .emp-field textarea.emp-input {
            min-height: 40px;
            padding: 8px 12px;
            font-size: var(--pr-text-md);
        }

        .emp-field textarea.emp-input {
            min-height: 72px;
            resize: vertical;
        }

        .emp-input.is-invalid,
        .emp-select.is-invalid {
            border-color: var(--pr-error);
        }

        .emp-help {
            display: block;
            margin-top: 4px;
            font-size: var(--pr-text-xs);
            line-height: 1.45;
            color: var(--pr-muted);
        }

        .emp-error {
            display: block;
            margin-top: 4px;
            font-size: var(--pr-text-xs);
            font-weight: 700;
            color: var(--pr-error);
        }

        .emp-check {
            display: flex;
            align-items: flex-start;
            gap: var(--pr-space-xs);
            margin: 0;
            padding: var(--pr-space-sm);
            border: 1px solid var(--pr-rule);
            border-radius: var(--pr-radius-sm);
            cursor: pointer;
        }

        .emp-check:has(input:checked) {
            border-color: var(--pr-accent);
            background: var(--pr-accent-soft);
        }

        .emp-check input {
            margin-top: 3px;
            accent-color: var(--pr-accent-strong);
        }

        .emp-check strong {
            display: block;
            font-size: var(--pr-text-sm);
            color: var(--pr-ink);
        }

        .emp-check small {
            display: block;
            font-size: var(--pr-text-xs);
            line-height: 1.45;
            color: var(--pr-ink-2);
        }

        .emp-inline-check {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: 6px;
            font-size: var(--pr-text-xs);
            font-weight: 600;
            color: var(--pr-ink-2);
            cursor: pointer;
        }

        .emp-upload {
            display: flex;
            flex-direction: column;
            gap: var(--pr-space-xs);
        }

        .emp-upload .emp-photo-box img {
            cursor: zoom-in;
        }

        .emp-file {
            font-size: var(--pr-text-sm);
        }

        .emp-errors {
            margin: 0 0 var(--pr-space-lg);
            padding: var(--pr-space-sm) var(--pr-space-md);
            border-radius: var(--pr-radius);
            background: var(--pr-error-soft);
            font-size: var(--pr-text-sm);
            color: var(--pr-ink);
        }

        .emp-errors ul {
            margin: 4px 0 0;
            padding-left: 1.2em;
        }

        .emp-note {
            margin: 0;
            padding: var(--pr-space-sm) var(--pr-space-lg);
            border-top: 1px solid var(--pr-rule);
            background: var(--pr-accent-soft);
            font-size: var(--pr-text-sm);
            line-height: 1.5;
            color: var(--pr-accent-deep);
        }

        .emp-savebar {
            position: sticky;
            bottom: 0;
            z-index: 20;
            display: flex;
            align-items: center;
            gap: var(--pr-space-xs);
            padding: var(--pr-space-sm) var(--pr-space-lg);
            border: 1px solid var(--pr-rule);
            border-radius: var(--pr-radius);
            background: var(--pr-panel);
            box-shadow: 0 -4px 16px var(--pr-shadow-pressed);
        }

        .emp-savebar span {
            flex: 1;
            font-size: var(--pr-text-xs);
            color: var(--pr-ink-2);
        }

        .pr-empty-note,
        .pr-note {
            line-height: 1.55;
        }

        @media (max-width: 64rem) {
            .emp-grid,
            .emp-form-grid {
                grid-template-columns: minmax(0, 1fr);
            }

            .emp-toc {
                position: static;
                display: flex;
                flex-wrap: wrap;
                gap: var(--pr-space-2xs);
            }

            .emp-fields.is-3 {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 40rem) {
            .emp-stats > div,
            .emp-facts > div {
                border-right: 0;
                border-bottom: 1px solid var(--pr-rule);
                padding-left: var(--pr-space-md);
                padding-right: var(--pr-space-md);
            }

            .emp-filters,
            .oc-tools,
            .oc-note,
            .oc-legend,
            .emp-dl,
            .emp-list li,
            .emp-placement,
            .emp-photos,
            .emp-fields,
            .emp-savebar {
                padding-left: var(--pr-space-md);
                padding-right: var(--pr-space-md);
            }

            .emp-filters .pr-field {
                max-width: none;
                flex-basis: 100%;
            }

            .emp-fields,
            .emp-fields.is-3,
            .emp-photos {
                grid-template-columns: minmax(0, 1fr);
            }

            .emp-dl > div {
                grid-template-columns: minmax(0, 1fr);
                gap: 0;
            }

            .emp-zoom {
                margin-left: 0;
            }

            .emp-input,
            .emp-select {
                font-size: 16px;
            }
        }
    </style>
@endpush

@section('main')
    @php
        $canManage = auth()->user()->can('ManageEmployee');
        $canSpv = auth()->user()->can('ManageEmployeeSPVManager');
    @endphp
    <div class="main-content pr">
        <section class="section">

            <header class="pr-head">
                <div>
                    <h1 class="pr-title">Karyawan</h1>
                    <p class="pr-lede">
                        {{ $canManage ? 'Semua karyawan di semua perusahaan.' : ($canSpv ? 'Karyawan di lokasi dan departemen Anda, ditambah bawahan langsung.' : 'Rekan kerja di lokasi dan departemen utama Anda.') }}
                    </p>
                </div>
                @if ($canManage)
                    <div class="pr-actions">
                        <a href="{{ route('pages.Import') }}" class="pr-btn"><i class="fas fa-file-import" aria-hidden="true"></i> Import</a>
                        <a href="{{ route('pages.Employeeall') }}" class="pr-btn"><i class="fas fa-table" aria-hidden="true"></i> Data lengkap</a>
                        <a href="{{ route('Employee.create') }}" class="pr-btn pr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> Tambah karyawan</a>
                    </div>
                @endif
            </header>

            @if ($canManage || $canSpv)
                <section class="pr-panel" aria-label="Ringkasan karyawan">
                    <dl class="emp-stats">
                        <div>
                            <dt>Ditampilkan</dt>
                            <dd id="stat-total">–</dd>
                        </div>
                        @if ($canManage)
                            <div>
                                <dt>Aktif</dt>
                                <dd>{{ number_format($countactives ?? 0, 0, ',', '.') }}</dd>
                                <button type="button" class="js-quick-status" data-status="Active">Tampilkan</button>
                            </div>
                        @endif
                        <div>
                            <dt>Pending</dt>
                            <dd>{{ number_format($countpendings ?? 0, 0, ',', '.') }}</dd>
                            @if ($canManage)<button type="button" class="js-quick-status" data-status="Pending">Tampilkan</button>@endif
                        </div>
                        @if ($canManage)
                            <div>
                                <dt>Resign</dt>
                                <dd>{{ number_format($countresigns ?? 0, 0, ',', '.') }}</dd>
                                <button type="button" class="js-quick-status" data-status="Resign">Tampilkan</button>
                            </div>
                        @endif
                    </dl>
                </section>
            @endif

            {{-- Daftar karyawan --}}
            <section class="pr-panel" aria-labelledby="emp-list-title">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="emp-list-title">Daftar karyawan</h2>
                        <span class="pr-panel-sub" id="emp-count">Memuat</span>
                    </div>
                    <div class="pr-search">
                        <i class="fas fa-search" aria-hidden="true"></i>
                        <label for="emp-search" class="sr-only">Cari nama, NIP, atau jabatan</label>
                        <input type="search" id="emp-search" placeholder="Cari nama, NIP, atau jabatan">
                    </div>
                </div>

                @if ($canManage)
                    <div class="emp-filters">
                        <div class="pr-field">
                            <label for="filter-status">Status</label>
                            <select id="filter-status" class="emp-select">
                                <option value="">Semua status</option>
                                @foreach ($statuses as $s)
                                    <option value="{{ $s }}">{{ $s }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="pr-field">
                            <label for="filter-company">Perusahaan</label>
                            <select id="filter-company" class="emp-select js-s2">
                                <option value="">Semua perusahaan</option>
                                @foreach ($companies as $company)
                                    <option value="{{ $company }}">{{ $company }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="pr-field">
                            <label for="filter-department">Departemen</label>
                            <select id="filter-department" class="emp-select js-s2">
                                <option value="">Semua departemen</option>
                                @foreach ($departments as $dept)
                                    <option value="{{ $dept->department_name }}">{{ $dept->department_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="pr-field">
                            <label for="filter-store">Lokasi</label>
                            <select id="filter-store" class="emp-select js-s2">
                                <option value="">Semua lokasi</option>
                                @foreach ($stores as $store)
                                    <option value="{{ $store->name }}">{{ $store->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="pr-field">
                            <label for="filter-emp-status">Tipe</label>
                            <select id="filter-emp-status" class="emp-select">
                                <option value="">Semua tipe</option>
                                @foreach ($employeestatuses as $es)
                                    <option value="{{ $es }}">{{ $es }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="pr-field">
                            <label for="filter-grading">Grading</label>
                            <select id="filter-grading" class="emp-select js-s2">
                                <option value="">Semua grading</option>
                                @foreach ($gradings as $grading)
                                    <option value="{{ $grading }}">{{ $grading }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="pr-field">
                            <label for="filter-group">Group</label>
                            <select id="filter-group" class="emp-select js-s2">
                                <option value="">Semua group</option>
                                @foreach ($groups as $group)
                                    <option value="{{ $group }}">{{ $group }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="pr-field">
                            <label for="filter-los">Masa kerja</label>
                            <select id="filter-los" class="emp-select">
                                <option value="">Semua</option>
                                <option value="under3months">Kurang dari 3 bulan</option>
                                <option value="1year">1 tahun atau lebih</option>
                                <option value="3years">3 tahun atau lebih</option>
                                <option value="5years">5 tahun atau lebih</option>
                            </select>
                        </div>
                        <div class="emp-filter-actions">
                            <button type="button" id="btn-reset-filter" class="pr-btn pr-btn-sm" hidden>Hapus filter</button>
                            <a id="btn-export-excel" href="{{ route('Employee.export') }}" class="pr-btn pr-btn-sm"><i class="fas fa-file-excel" aria-hidden="true"></i> Excel</a>
                            <a id="btn-export-csv" href="{{ route('Employee.export') }}?type=csv" class="pr-btn pr-btn-sm"><i class="fas fa-file-csv" aria-hidden="true"></i> CSV</a>
                        </div>
                    </div>
                @elseif ($canSpv)
                    <div class="emp-filters">
                        <div class="pr-field">
                            <label for="filter-store">Lokasi</label>
                            <select id="filter-store" class="emp-select">
                                <option value="">Semua lokasi saya</option>
                                @foreach ($stores as $store)
                                    <option value="{{ $store->name }}">{{ $store->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="emp-filter-actions">
                            <button type="button" id="btn-reset-filter" class="pr-btn pr-btn-sm" hidden>Hapus filter</button>
                        </div>
                    </div>
                @endif

                <div class="pr-table-wrap">
                    <table id="employees-table" class="table">
                        <thead>
                            <tr>
                                <th>Karyawan</th>
                                <th>NIP</th>
                                <th>Jabatan</th>
                                <th>Perusahaan</th>
                                <th>Departemen</th>
                                <th>Lokasi</th>
                                @if ($canManage)
                                    <th>Grading</th>
                                    <th>Group</th>
                                    <th>Tipe</th>
                                    <th>Masa kerja</th>
                                @endif
                                <th>Status</th>
                                <th class="text-right">Aksi</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </section>

            @if ($canManage)
                {{-- Bagan organisasi --}}
                <section class="pr-panel" aria-labelledby="emp-chart-title">
                    <div class="pr-panel-head">
                        <div>
                            <h2 class="pr-panel-title" id="emp-chart-title">Bagan organisasi</h2>
                            <span class="pr-panel-sub">Siapa melapor ke siapa, per lokasi dan departemen. Klik kartu untuk detail, klik jumlah bawahan untuk membuka atau menutup cabang. Geser untuk berpindah, scroll untuk zoom.</span>
                        </div>
                    </div>
                    <div class="oc-tools">
                        <div class="pr-field">
                            <label for="sel-store">Lokasi</label>
                            <select id="sel-store" class="emp-select js-s2">
                                <option value="all">Semua lokasi</option>
                                @foreach ($stores as $store)
                                    <option value="{{ $store->id }}">{{ $store->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="pr-field">
                            <label for="sel-dept">Departemen</label>
                            <select id="sel-dept" class="emp-select js-s2">
                                <option value="all">Semua departemen</option>
                                @foreach ($departments as $dept)
                                    <option value="{{ $dept->id }}">{{ $dept->department_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="oc-actions">
                            <button type="button" id="btn-load" class="pr-btn pr-btn-primary"><i class="fas fa-sitemap" aria-hidden="true"></i> Tampilkan bagan</button>
                            <button type="button" id="btn-bagan-reset" class="pr-btn">Reset</button>
                        </div>
                        <div class="pr-field oc-search">
                            <label for="oc-search">Cari di bagan</label>
                            <input type="search" id="oc-search" placeholder="Nama, NIP, atau jabatan" autocomplete="off" disabled aria-describedby="oc-note">
                        </div>
                        <div class="oc-zoom" role="group" aria-label="Tampilan bagan">
                            <button type="button" id="btn-expand" class="pr-btn pr-btn-sm" disabled>Buka semua</button>
                            <button type="button" id="btn-zoom-out" class="act-btn" title="Perkecil" disabled><i class="fas fa-minus" aria-hidden="true"></i><span class="sr-only">Perkecil</span></button>
                            <output id="zoom-label" aria-live="polite">100%</output>
                            <button type="button" id="btn-zoom-in" class="act-btn" title="Perbesar" disabled><i class="fas fa-plus" aria-hidden="true"></i><span class="sr-only">Perbesar</span></button>
                            <button type="button" id="btn-fit" class="pr-btn pr-btn-sm" disabled>Muat layar</button>
                        </div>
                    </div>
                    <p class="oc-note" id="oc-note" role="status"></p>
                    <dl class="oc-stats" id="oc-stats" hidden></dl>
                    <div class="oc-legend" id="oc-legend" hidden>
                        <span><span class="oc-swatch" aria-hidden="true"></span> Atasan diatur di data karyawan</span>
                        <span><span class="oc-swatch is-inferred" aria-hidden="true"></span> Atasan belum diatur, ditebak dari grading, lokasi, dan departemen</span>
                    </div>
                    <div id="chart-area">
                        <div id="chart-placeholder">Pilih lokasi dan departemen, lalu klik Tampilkan bagan.</div>
                        <div class="oc-canvas" id="oc-canvas" hidden>
                            <svg class="oc-lines" id="oc-lines" aria-hidden="true"></svg>
                        </div>
                        <aside class="oc-detail" id="oc-detail" aria-label="Detail karyawan" hidden></aside>
                    </div>
                </section>

                {{-- Riwayat perubahan --}}
                <section class="pr-panel" aria-labelledby="emp-log-title">
                    <div class="pr-panel-head">
                        <div>
                            <h2 class="pr-panel-title" id="emp-log-title">Riwayat perubahan</h2>
                            <span class="pr-panel-sub">Siapa mengubah data karyawan apa, terbaru di atas</span>
                        </div>
                    </div>
                    <div class="pr-table-wrap">
                        <table id="activityTable" class="table">
                            <thead>
                                <tr>
                                    <th style="width:48px">#</th>
                                    <th>Keterangan</th>
                                    <th>Oleh</th>
                                    <th>Waktu</th>
                                </tr>
                            </thead>
                        </table>
                    </div>
                </section>
            @endif
        </section>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    @include('partials.datatables-error', ['permission' => 'ManageEmployee, ManageEmployeeSPVManager, atau ViewEmployee'])
    <script>
        $(function() {
            const canManage = @json(auth()->user()->can('ManageEmployee'));
            const esc = v => $('<div>').text(v ?? '').html();
            const dash = v => (v === null || v === undefined || v === '' || v === 'Empty') ? '<span class="pr-muted">-</span>' : esc(v);
            const empInitials = n => String(n || '?').split(' ').filter(Boolean).slice(0, 2).map(w => w[0]).join('').toUpperCase();
            const STATUS = { 'Active': 'is-approved', 'Pending': 'is-pending', 'On Leave': 'is-type', 'Mutation': 'is-type', 'Resign': 'is-rejected' };
            const TYPE = { 'PKWT': 'PKWT', 'PKWTT': 'PKWTT', 'On Job Training': 'OJT', 'DW': 'Daily worker' };
            const LOS = v => {
                if (!v || v === 'Empty') return '<span class="pr-muted">-</span>';
                const m = String(v).match(/(\d+) year (\d+) month/);
                if (!m) return esc(v);
                const y = +m[1], mo = +m[2];
                return `<span class="emp-los">${y ? y + ' th ' : ''}${mo} bln</span>`;
            };

            $('.js-s2').each(function() { $(this).select2({ width: '100%' }); });

            const filters = ['#filter-company', '#filter-department', '#filter-emp-status', '#filter-status', '#filter-store', '#filter-los', '#filter-group', '#filter-grading'];
            const val = id => $(id).length ? ($(id).val() || '') : '';

            const columns = [
                {
                    data: 'employee_name', name: 'employee_name',
                    render: (d, t, row) => t !== 'display' ? d : `<div class="emp-cell"><span class="emp-avatar" aria-hidden="true">${esc(empInitials(d))}</span>
                        <span><span class="pr-cell-name">${dash(d)}</span><span class="pr-cell-sub">${esc([row.employee_pengenal, row.position_name].filter(Boolean).join(', ') || '-')}</span></span></div>`
                },
                // Disembunyikan, tetap dikirim supaya pencarian mencakup NIP dan jabatan
                { data: 'employee_pengenal', name: 'employee_pengenal', visible: false },
                { data: 'position_name', name: 'position_name', visible: false },
                { data: 'name_company', name: 'name_company', render: d => dash(d) },
                { data: 'department_name', name: 'department_name', render: d => dash(d) },
                { data: 'store_name', name: 'store_name', render: d => dash(d) },
                ...(canManage ? [
                    { data: 'grading_name', name: 'grading_name', render: d => dash(d) },
                    { data: 'remark', name: 'remark', render: d => dash(d) },
                    { data: 'status_employee', name: 'status_employee', render: d => d ? `<span class="status-badge is-draft">${esc(TYPE[d] ?? d)}</span>` : dash(d) },
                    { data: 'length_of_service', name: 'length_of_service', searchable: false, render: d => LOS(d) },
                ] : []),
                { data: 'status', name: 'status', render: d => d ? `<span class="status-badge ${STATUS[d] ?? 'is-draft'}">${esc(d)}</span>` : dash(d) },
                { data: 'action', name: 'action', orderable: false, searchable: false, className: 'text-right', render: d => `<div class="action-wrap">${d}</div>` },
            ];

            const empTable = $('#employees-table').DataTable({
                processing: true,
                serverSide: true,
                autoWidth: false,
                dom: 'rt<"pr-dt-bottom"<"pr-dt-left"li>p>',
                ajax: {
                    url: '{{ route('employees.employees') }}',
                    data: function(d) {
                        d.filter_company = val('#filter-company');
                        d.filter_department = val('#filter-department');
                        d.filter_emp_status = val('#filter-emp-status');
                        d.filter_status = val('#filter-status');
                        d.filter_store = val('#filter-store');
                        d.filter_los = val('#filter-los');
                        d.filter_group = val('#filter-group');
                        d.filter_grading = val('#filter-grading');
                    }
                },
                order: [[0, 'asc']],
                lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
                pageLength: 25,
                language: {
                    processing: 'Memuat',
                    lengthMenu: 'Tampilkan _MENU_',
                    info: '_START_ sampai _END_ dari _TOTAL_',
                    infoEmpty: 'Tidak ada data',
                    infoFiltered: '',
                    zeroRecords: 'Tidak ada karyawan yang cocok dengan filter ini.',
                    emptyTable: 'Belum ada karyawan.',
                    paginate: { previous: 'Sebelumnya', next: 'Berikutnya' },
                },
                columns,
            });

            empTable.on('xhr', function() {
                const json = empTable.ajax.json();
                if (!json) return;
                const n = Number(json.recordsFiltered ?? 0).toLocaleString('id-ID');
                $('#emp-count').text(`${n} karyawan${json.recordsFiltered !== json.recordsTotal ? ' cocok dari ' + Number(json.recordsTotal).toLocaleString('id-ID') : ''}`);
                $('#stat-total').text(n);
            });

            // ── Pencarian & filter ──
            let timer = null;
            $('#emp-search').on('input', function() {
                clearTimeout(timer);
                const v = this.value;
                timer = setTimeout(() => { empTable.search(v).draw(); syncReset(); }, 350);
            });

            function syncReset() {
                const active = filters.some(f => val(f)) || $('#emp-search').val();
                $('#btn-reset-filter').prop('hidden', !active);
            }

            function updateExportLinks() {
                if (!$('#btn-export-excel').length) return;
                const params = new URLSearchParams({
                    filter_company: val('#filter-company'), filter_department: val('#filter-department'),
                    filter_group: val('#filter-group'), filter_grading: val('#filter-grading'),
                    filter_store: val('#filter-store'), filter_emp_status: val('#filter-emp-status'),
                    filter_status: val('#filter-status'), filter_los: val('#filter-los'),
                });
                const base = "{{ route('Employee.export') }}";
                $('#btn-export-excel').attr('href', `${base}?${params}`);
                $('#btn-export-csv').attr('href', `${base}?${params}&type=csv`);
            }

            $(filters.join(',')).on('change', function() { empTable.ajax.reload(); updateExportLinks(); syncReset(); });
            $('#btn-reset-filter').on('click', function() {
                filters.forEach(f => $(f).val('').trigger('change.select2'));
                $('#emp-search').val('');
                empTable.search('').ajax.reload();
                updateExportLinks();
                syncReset();
            });
            $('.js-quick-status').on('click', function() {
                $('#filter-status').val(this.dataset.status).trigger('change');
                document.getElementById('emp-list-title').scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
            updateExportLinks();

            // ── Riwayat perubahan ──
            if ($('#activityTable').length) {
                $('#activityTable').DataTable({
                    processing: true,
                    serverSide: true,
                    autoWidth: false,
                    dom: 'rt<"pr-dt-bottom"<"pr-dt-left"li>p>',
                    ajax: "{{ route('data.data') }}",
                    columns: [
                        { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false },
                        { data: 'description', name: 'description', render: d => dash(d) },
                        { data: 'causer', name: 'causer', orderable: false, searchable: false, render: d => dash(d) },
                        { data: 'created_at', name: 'created_at', render: d => d ? `<span class="pr-cell-sub">${esc(d)}</span>` : dash(d) },
                    ],
                    order: [[3, 'desc']],
                    lengthMenu: [[10, 25, 50], [10, 25, 50]],
                    language: {
                        processing: 'Memuat',
                        lengthMenu: 'Tampilkan _MENU_',
                        info: '_START_ sampai _END_ dari _TOTAL_',
                        infoEmpty: 'Tidak ada data',
                        emptyTable: 'Belum ada perubahan.',
                        paginate: { previous: 'Sebelumnya', next: 'Berikutnya' },
                    },
                });
            }

            @if (session('success'))
                Swal.fire({ icon: 'success', title: 'Berhasil', text: @json(session('success')), confirmButtonColor: '#4f46e5' });
            @endif
            @if (session('error'))
                Swal.fire({ icon: 'error', title: 'Gagal', text: @json(session('error')), confirmButtonColor: '#dc2626' });
            @endif
        });
    </script>
    @if (auth()->user()->can('ManageEmployee'))
        {{-- Bagan organisasi --}}
    <script>
        (function() {
            const BAGAN_URL = @json(route('employee.bagan'));
            const W = 232, H = 88, H_GAP = 24, V_GAP = 64, STACK_GAP = 14, INDENT = 32, PAD = 48;
            const area = document.getElementById('chart-area');
            const canvas = document.getElementById('oc-canvas');
            const lines = document.getElementById('oc-lines');
            const placeholder = document.getElementById('chart-placeholder');
            const detail = document.getElementById('oc-detail');
            const stats = document.getElementById('oc-stats');
            const legend = document.getElementById('oc-legend');
            const note = document.getElementById('oc-note');
            const search = document.getElementById('oc-search');
            const btnLoad = document.getElementById('btn-load');
            const btnExpand = document.getElementById('btn-expand');
            const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            const initials = name => String(name || '?').split(/\s+/).filter(Boolean).slice(0, 2).map(w => w[0]).join('').toUpperCase();
            const fmtDate = d => d ? new Date(d + 'T00:00:00').toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }) : '-';
            const num = n => Number(n).toLocaleString('id-ID');

            let nodes = [], byId = {}, kids = {}, roots = [], totals = {}, depthOf = {};
            let collapsed = new Set(), pos = {}, widths = {}, stacked = {}, size = { w: 0, h: 0 };
            let selected = null, matches = [], matchIdx = 0, totalActive = 0, filtered = false, loaded = false;
            let scale = 1, panX = 0, panY = 0;

            // ── Data → pohon ──
            function build(data) {
                nodes = data;
                byId = Object.fromEntries(nodes.map(n => [n.id, n]));
                nodes.forEach(n => { n._parent = n.atasan_id && byId[n.atasan_id] ? n.atasan_id : null; });
                // Data atasan yang melingkar (A atasan B, B atasan A) diputus supaya semua karyawan tetap tampil
                nodes.forEach(n => {
                    const seen = new Set([n.id]);
                    for (let p = n._parent; p; p = byId[p]._parent) {
                        if (seen.has(p)) { n._parent = null; break; }
                        seen.add(p);
                    }
                });
                kids = {};
                nodes.forEach(n => { if (n._parent) (kids[n._parent] ||= []).push(n.id); });
                const order = (a, b) => (byId[a].grading_level - byId[b].grading_level) || byId[a].name.localeCompare(byId[b].name, 'id');
                Object.values(kids).forEach(list => list.sort(order));
                totals = {};
                const count = id => totals[id] ??= (kids[id] || []).reduce((s, c) => s + 1 + count(c), 0);
                nodes.forEach(n => count(n.id));
                roots = nodes.filter(n => !n._parent).map(n => n.id).sort((a, b) => (totals[b] - totals[a]) || order(a, b));
                depthOf = {};
                const walk = (id, d) => { depthOf[id] = d; (kids[id] || []).forEach(c => walk(c, d + 1)); };
                roots.forEach(r => walk(r, 0));
                // Bagan besar: tampilkan 3 tingkat dulu, cabang lain dibuka sesuai kebutuhan
                collapsed = new Set(nodes.length > 40 ? nodes.filter(n => kids[n.id] && depthOf[n.id] >= 2).map(n => n.id) : []);
            }

            // ── Tata letak ──
            const visibleKids = id => collapsed.has(id) ? [] : (kids[id] || []);
            function measure(id) {
                const k = visibleKids(id);
                k.forEach(measure);
                // Semua bawahan tanpa bawahan lagi: ditumpuk ke bawah supaya bagan tidak melebar
                stacked[id] = k.length > 1 && k.every(c => !visibleKids(c).length);
                if (!k.length) return widths[id] = W;
                if (stacked[id]) return widths[id] = W + INDENT;
                return widths[id] = Math.max(W, k.reduce((s, c) => s + widths[c], 0) + H_GAP * (k.length - 1));
            }
            function place(id, left, top) {
                const k = visibleKids(id);
                if (!k.length) { pos[id] = { x: left + (widths[id] - W) / 2, y: top }; return top + H; }
                if (stacked[id]) {
                    pos[id] = { x: left, y: top };
                    let y = top + H + V_GAP / 2, bottom = y;
                    k.forEach(c => { pos[c] = { x: left + INDENT, y }; bottom = y + H; y += H + STACK_GAP; });
                    return bottom;
                }
                let x = left, bottom = top + H;
                k.forEach(c => { bottom = Math.max(bottom, place(c, x, top + H + V_GAP)); x += widths[c] + H_GAP; });
                pos[id] = { x: (pos[k[0]].x + pos[k[k.length - 1]].x) / 2, y: top };
                return bottom;
            }
            function layout() {
                pos = {}; widths = {}; stacked = {};
                let x = PAD, bottom = 0;
                roots.forEach(r => { measure(r); bottom = Math.max(bottom, place(r, x, PAD)); x += widths[r] + H_GAP * 2; });
                size = { w: Math.max(x - H_GAP * 2 + PAD, 400), h: bottom + PAD };
            }

            // ── Gambar ──
            function edgePath(p, c, isStack) {
                const a = pos[p], b = pos[c];
                if (isStack) {
                    const sx = a.x + INDENT / 2, cy = b.y + H / 2;
                    return `M${sx},${a.y + H} L${sx},${cy} L${b.x},${cy}`;
                }
                const mid = a.y + H + V_GAP / 2;
                return `M${a.x + W / 2},${a.y + H} L${a.x + W / 2},${mid} L${b.x + W / 2},${mid} L${b.x + W / 2},${b.y}`;
            }
            function render() {
                layout();
                canvas.querySelectorAll('.oc-card, .oc-toggle, .oc-up').forEach(el => el.remove());
                lines.setAttribute('width', size.w);
                lines.setAttribute('height', size.h);
                canvas.style.width = size.w + 'px';
                canvas.style.height = size.h + 'px';

                let paths = '';
                const matchSet = new Set(matches);
                const html = [];
                Object.keys(pos).forEach(id => {
                    const n = byId[id], p = pos[id];
                    visibleKids(id).forEach(c => {
                        paths += `<path d="${edgePath(id, c, stacked[id])}"${byId[c].atasan_source === 'inferred' ? ' class="is-inferred"' : ''}></path>`;
                    });
                    const meta = [n.grading, n.department || n.store].filter(Boolean).join(', ');
                    html.push(`<button type="button" class="oc-card${id === selected ? ' is-selected' : ''}${matchSet.has(id) ? ' is-match' : ''}" data-id="${esc(id)}" style="left:${p.x}px;top:${p.y}px"
                        aria-label="${esc(n.name)}, ${esc(n.position)}${kids[id] ? `, ${kids[id].length} bawahan langsung` : ''}">
                        <span class="oc-avatar">${n.photo ? `<img src="${esc(n.photo)}" alt="" loading="lazy">` : esc(initials(n.name))}</span>
                        <span class="oc-body">
                            <span class="oc-name">${esc(n.name)}</span>
                            <span class="oc-role">${esc(n.position)}</span>
                            <span class="oc-meta">${n.status === 'Pending' ? '<span class="oc-pending">Pending</span>, ' : ''}${esc(meta)}</span>
                        </span>
                    </button>`);
                    if (kids[id]) {
                        const open = !collapsed.has(id), direct = kids[id].length, all = totals[id];
                        html.push(`<button type="button" class="oc-toggle" data-toggle="${esc(id)}" aria-expanded="${open}" style="left:${p.x + W / 2}px;top:${p.y + H}px"
                            aria-label="${open ? 'Tutup' : 'Buka'} ${direct} bawahan ${esc(n.name)}">
                            <i class="fas fa-${open ? 'chevron-up' : 'chevron-down'}" aria-hidden="true"></i> ${direct} bawahan${all > direct ? `, ${num(all)} total` : ''}</button>`);
                    }
                    if (!n._parent && n.atasan_id) {
                        html.push(`<span class="oc-up" style="left:${p.x}px;top:${p.y - 22}px" title="${esc(n.atasan_name)}">Atasan: ${esc(n.atasan_name)} (di luar filter)</span>`);
                    }
                });
                lines.innerHTML = paths;
                canvas.insertAdjacentHTML('beforeend', html.join(''));
                const allOpen = !collapsed.size;
                btnExpand.textContent = allOpen ? 'Ringkas' : 'Buka semua';
            }

            function renderStats() {
                const leaders = nodes.filter(n => kids[n.id]).length;
                const inferred = nodes.filter(n => n.atasan_source === 'inferred').length;
                const outside = nodes.filter(n => !n._parent && n.atasan_id).length;
                const levels = Math.max(0, ...Object.values(depthOf)) + 1;
                const cell = (label, value, sub, warn) => `<div class="${warn ? 'is-warn' : ''}"><dt>${label}</dt><dd>${value}<small>${sub}</small></dd></div>`;
                stats.innerHTML = cell('Karyawan', num(nodes.length), filtered ? `dari ${num(totalActive)} karyawan aktif` : 'aktif dan pending')
                    + cell('Pimpinan', num(leaders), 'punya bawahan langsung')
                    + cell('Tingkat struktur', num(levels), 'dari puncak sampai paling bawah')
                    + cell('Atasan belum diatur', num(inferred), inferred ? 'garis putus-putus; lengkapi di data karyawan' : 'semua atasan sudah diatur', inferred > 0)
                    + (filtered ? cell('Atasan di luar filter', num(outside), 'ditulis di atas kartunya') : '');
                stats.hidden = false;
                legend.hidden = false;
            }

            // ── Zoom & geser ──
            function apply() {
                canvas.style.transform = `translate(${panX}px, ${panY}px) scale(${scale})`;
                document.getElementById('zoom-label').textContent = Math.round(scale * 100) + '%';
            }
            function zoomAt(next, cx, cy) {
                userMoved = true;
                next = Math.min(Math.max(next, 0.2), 2);
                panX = cx - (cx - panX) * (next / scale);
                panY = cy - (cy - panY) * (next / scale);
                scale = next;
                apply();
            }
            let userMoved = false;
            // Tampilan awal: seluruh bagan kalau masih terbaca, kalau tidak mulai dari puncak struktur
            function initialView() {
                userMoved = false;
                fit();
                if (scale < 0.75) {
                    scale = 0.85;
                    const aw = area.clientWidth - (detail.hidden ? 0 : detail.offsetWidth + 16);
                    const top = pos[roots[0]];
                    panX = aw / 2 - (top.x + W / 2) * scale;
                    panY = 16;
                    apply();
                }
            }
            let resizeTimer = null;
            window.addEventListener('resize', () => { clearTimeout(resizeTimer); resizeTimer = setTimeout(() => { if (loaded && !userMoved) initialView(); }, 200); });

            function fit() {
                const aw = area.clientWidth - (detail.hidden ? 0 : detail.offsetWidth + 16), ah = area.clientHeight;
                scale = Math.min(Math.max(Math.min(aw / size.w, ah / size.h), 0.2), 1);
                panX = Math.max((aw - size.w * scale) / 2, 0);
                panY = 0;
                apply();
            }
            function centerOn(id) {
                const p = pos[id];
                if (!p) return;
                userMoved = true;
                const aw = area.clientWidth - (detail.hidden ? 0 : detail.offsetWidth + 16);
                if (scale < 0.7) scale = 0.85;
                panX = aw / 2 - (p.x + W / 2) * scale;
                panY = area.clientHeight / 3 - (p.y + H / 2) * scale;
                apply();
            }
            document.getElementById('btn-zoom-in').addEventListener('click', () => zoomAt(scale + 0.1, area.clientWidth / 2, area.clientHeight / 2));
            document.getElementById('btn-zoom-out').addEventListener('click', () => zoomAt(scale - 0.1, area.clientWidth / 2, area.clientHeight / 2));
            document.getElementById('btn-fit').addEventListener('click', fit);
            area.addEventListener('wheel', e => {
                if (!loaded || e.target.closest('.oc-detail')) return;
                e.preventDefault();
                const r = area.getBoundingClientRect();
                zoomAt(scale * (e.deltaY > 0 ? 0.9 : 1.1), e.clientX - r.left, e.clientY - r.top);
            }, { passive: false });

            let drag = null;
            area.addEventListener('pointerdown', e => {
                if (!loaded || e.button !== 0 || e.target.closest('.oc-detail')) return;
                drag = { x: e.clientX, y: e.clientY, px: panX, py: panY, moved: false, id: e.pointerId };
            });
            area.addEventListener('pointermove', e => {
                if (!drag) return;
                const dx = e.clientX - drag.x, dy = e.clientY - drag.y;
                if (!drag.moved && Math.hypot(dx, dy) < 5) return;
                if (!drag.moved) { drag.moved = true; area.setPointerCapture(drag.id); area.classList.add('is-panning'); }
                panX = drag.px + dx; panY = drag.py + dy;
                userMoved = true;
                apply();
            });
            const endDrag = () => {
                if (drag?.moved) area.addEventListener('click', ev => ev.stopPropagation(), { capture: true, once: true });
                drag = null;
                area.classList.remove('is-panning');
            };
            area.addEventListener('pointerup', endDrag);
            area.addEventListener('pointercancel', endDrag);

            // ── Buka / tutup cabang, pilih karyawan ──
            function toggle(id) {
                userMoved = true;
                const before = pos[id];
                collapsed.has(id) ? collapsed.delete(id) : collapsed.add(id);
                render();
                // Kartu yang diklik tetap di tempatnya di layar
                panX += (before.x - pos[id].x) * scale;
                panY += (before.y - pos[id].y) * scale;
                apply();
            }
            function reveal(id) {
                for (let p = byId[id]?._parent; p; p = byId[p]._parent) collapsed.delete(p);
            }
            function focusNode(id, openDetail = true) {
                reveal(id);
                if (openDetail) selected = id;
                render();
                if (openDetail) showDetail(id);
                centerOn(id);
                canvas.querySelector(`.oc-card[data-id="${CSS.escape(id)}"]`)?.focus({ preventScroll: true });
            }
            canvas.addEventListener('click', e => {
                const t = e.target.closest('[data-toggle]');
                if (t) return toggle(t.dataset.toggle);
                const card = e.target.closest('.oc-card');
                if (card) {
                    selected = card.dataset.id;
                    canvas.querySelectorAll('.oc-card.is-selected').forEach(c => c.classList.remove('is-selected'));
                    card.classList.add('is-selected');
                    showDetail(selected);
                }
            });

            function showDetail(id) {
                const n = byId[id];
                const direct = kids[id] || [];
                const boss = n.atasan_id ? (byId[n.atasan_id]
                    ? `<button type="button" class="oc-link" data-focus="${esc(n.atasan_id)}">${esc(n.atasan_name)}<small>${esc(byId[n.atasan_id].position)}</small></button>`
                    : `${esc(n.atasan_name)}<small>Di luar lokasi / departemen yang dipilih</small>`) : 'Tidak ada (puncak struktur)';
                const source = n.atasan_source === 'inferred'
                    ? '<small class="is-warn">Belum diatur di data karyawan; ditebak dari grading, lokasi, dan departemen.</small>'
                    : (n.atasan_source === 'manual' ? '<small>Diatur di data karyawan.</small>' : '');
                detail.innerHTML = `
                    <div class="oc-detail-head">
                        <span class="oc-avatar is-lg">${n.photo ? `<img src="${esc(n.photo)}" alt="">` : esc(initials(n.name))}</span>
                        <div><h3>${esc(n.name)}</h3><p>NIP ${esc(n.nip || '-')}${n.status === 'Pending' ? ', status Pending' : ''}</p></div>
                        <button type="button" class="act-btn" data-close title="Tutup"><i class="fas fa-xmark" aria-hidden="true"></i><span class="sr-only">Tutup detail</span></button>
                    </div>
                    <dl class="oc-dl">
                        <div><dt>Jabatan</dt><dd>${esc(n.all_positions || n.position)}</dd></div>
                        <div><dt>Grading</dt><dd>${esc(n.grading)}</dd></div>
                        <div><dt>Departemen</dt><dd>${esc(n.all_departments || '-')}</dd></div>
                        <div><dt>Lokasi</dt><dd>${esc(n.all_stores || '-')}</dd></div>
                        <div><dt>Perusahaan</dt><dd>${esc(n.company_name || '-')}</dd></div>
                        <div><dt>Bergabung</dt><dd>${fmtDate(n.join_date)}</dd></div>
                        <div><dt>Atasan</dt><dd>${boss}${source}</dd></div>
                    </dl>
                    <h4>Bawahan langsung (${direct.length})${totals[id] > direct.length ? `, ${num(totals[id])} orang di bawahnya` : ''}</h4>
                    ${direct.length ? `<ul class="oc-people">${direct.map(c => `<li><button type="button" class="oc-link" data-focus="${esc(c)}">${esc(byId[c].name)}<small>${esc(byId[c].position)}${kids[c] ? `, ${kids[c].length} bawahan` : ''}</small></button></li>`).join('')}</ul>` : '<p class="oc-meta" style="margin:0 0 var(--pr-space-md)">Tidak punya bawahan di bagan ini.</p>'}
                    ${n.url ? `<a href="${esc(n.url)}" class="pr-btn pr-btn-sm pr-btn-primary"><i class="fas fa-user" aria-hidden="true"></i> Buka data karyawan</a>` : ''}`;
                detail.hidden = false;
            }
            function closeDetail() {
                detail.hidden = true;
                const card = selected && canvas.querySelector(`.oc-card[data-id="${CSS.escape(selected)}"]`);
                selected = null;
                canvas.querySelectorAll('.oc-card.is-selected').forEach(c => c.classList.remove('is-selected'));
                card?.focus({ preventScroll: true });
            }
            detail.addEventListener('click', e => {
                if (e.target.closest('[data-close]')) return closeDetail();
                const f = e.target.closest('[data-focus]');
                if (f) focusNode(f.dataset.focus);
            });
            document.addEventListener('keydown', e => { if (e.key === 'Escape' && !detail.hidden) closeDetail(); });

            btnExpand.addEventListener('click', () => {
                collapsed = collapsed.size ? new Set() : new Set(nodes.filter(n => kids[n.id] && depthOf[n.id] >= 2).map(n => n.id));
                render();
                initialView();
            });

            // ── Cari ──
            let searchTimer = null;
            function runSearch(step = false) {
                const q = search.value.trim().toLowerCase();
                if (!q) { matches = []; note.textContent = ''; render(); return; }
                if (!step) {
                    matches = nodes.filter(n => [n.name, n.nip, n.position, n.all_positions].some(v => String(v || '').toLowerCase().includes(q)))
                        .sort((a, b) => a.grading_level - b.grading_level).map(n => n.id);
                    matchIdx = 0;
                } else if (matches.length) {
                    matchIdx = (matchIdx + 1) % matches.length;
                }
                if (!matches.length) { note.textContent = `Tidak ada yang cocok dengan "${search.value.trim()}" di bagan ini.`; render(); return; }
                matches.forEach(reveal);
                render();
                centerOn(matches[matchIdx]);
                note.textContent = matches.length > 1
                    ? `${matches.length} cocok, menampilkan ke-${matchIdx + 1}. Tekan Enter untuk berikutnya.`
                    : '1 cocok.';
            }
            search.addEventListener('input', () => { clearTimeout(searchTimer); searchTimer = setTimeout(() => runSearch(false), 250); });
            search.addEventListener('keydown', e => {
                if (e.key === 'Enter') { e.preventDefault(); clearTimeout(searchTimer); matches.length && search.value.trim() ? runSearch(true) : runSearch(false); }
                if (e.key === 'Escape') { search.value = ''; runSearch(false); }
            });

            // ── Muat ──
            function setIdle(message, isError = false) {
                loaded = false;
                canvas.hidden = true;
                detail.hidden = true;
                stats.hidden = true;
                legend.hidden = true;
                placeholder.hidden = false;
                placeholder.classList.toggle('is-error', isError);
                placeholder.textContent = message;
                [search, btnExpand, ...document.querySelectorAll('#btn-zoom-in, #btn-zoom-out, #btn-fit')].forEach(el => el.disabled = true);
            }
            function load() {
                const storeId = $('#sel-store').val() || 'all', deptId = $('#sel-dept').val() || 'all';
                filtered = storeId !== 'all' || deptId !== 'all';
                btnLoad.disabled = true;
                btnLoad.innerHTML = '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i> Memuat';
                note.textContent = '';
                fetch(`${BAGAN_URL}?store_id=${encodeURIComponent(storeId)}&department_id=${encodeURIComponent(deptId)}`, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                    .then(async res => { const data = await res.json().catch(() => ({})); if (!res.ok || data.error) throw new Error(data.error || 'Bagan tidak bisa dimuat.'); return data; })
                    .then(data => {
                        if (!data.nodes?.length) return setIdle('Tidak ada karyawan aktif di lokasi dan departemen ini.');
                        totalActive = data.total_active || data.nodes.length;
                        build(data.nodes);
                        matches = []; selected = null; search.value = '';
                        placeholder.hidden = true;
                        canvas.hidden = false;
                        detail.hidden = true;
                        loaded = true;
                        [search, btnExpand, ...document.querySelectorAll('#btn-zoom-in, #btn-zoom-out, #btn-fit')].forEach(el => el.disabled = false);
                        render();
                        renderStats();
                        initialView();
                        if (collapsed.size) note.textContent = 'Bagan besar: 3 tingkat teratas ditampilkan dulu. Klik jumlah bawahan untuk membuka cabang, atau Buka semua.';
                    })
                    .catch(err => setIdle(err.message, true))
                    .finally(() => {
                        btnLoad.disabled = false;
                        btnLoad.innerHTML = '<i class="fas fa-sitemap" aria-hidden="true"></i> Tampilkan bagan';
                    });
            }
            btnLoad.addEventListener('click', load);
            // Setelah bagan pernah dimuat, ganti filter langsung memuat ulang
            $('#sel-store, #sel-dept').on('change', () => { if (loaded) load(); });
            document.getElementById('btn-bagan-reset').addEventListener('click', () => {
                const wasLoaded = loaded;
                loaded = false;
                $('#sel-store').val('all').trigger('change');
                $('#sel-dept').val('all').trigger('change');
                scale = 1; panX = 0; panY = 0; apply();
                wasLoaded ? load() : setIdle('Pilih lokasi dan departemen, lalu klik Tampilkan bagan.');
            });
        })();
    </script>

    @endif
@endpush
