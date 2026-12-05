@extends('layouts.app')
@section('title', 'Pengaturan Annual Leave')
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <style>
        /* Hallmark · shape: app screen · genre: modern-minimal · theme: brand (shared pr-* tokens) · scope: app
         * signature: an impact preview beside the form (who gets how many days on 1 January, who is left out by status or tenure, when someone joining today gets their first allowance) that redraws as each setting changes · states: defaults (never saved), saved, validation errors, no change, empty history, no active employees
         * posture: app · contrast: shared tokens · v2.0.0 */
        /* Hallmark · pre-emit critique: P4 H4 E4 S4 R4 V4 · weakest: E, three numbers and four checkboxes; answered by the live impact preview and the change history */
        /* Hallmark · waive 7b, 22, 24b: shared pr-* tokens and emp-* rules copied from the project's other pages (TOIL setting, leave types); changing them here would make this page differ from the rest of HRX */
        :root {
            --pr-paper: oklch(98.4% 0.004 265);
            --pr-panel: oklch(100% 0 0);
            --pr-paper-2: oklch(96.6% 0.006 265);
            --pr-ink: oklch(27% 0.03 265);
            --pr-ink-2: oklch(42% 0.03 265);
            --pr-muted: oklch(55% 0.025 265);
            --pr-rule: oklch(91.5% 0.008 265);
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

        /* Bagan */
        .emp-chart-tools {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: var(--pr-space-sm);
            padding: var(--pr-space-sm) var(--pr-space-lg);
            border-bottom: 1px solid var(--pr-rule);
        }

        .emp-chart-tools .pr-field {
            flex: 0 1 220px;
        }

        .emp-chart-tools .pr-field label {
            display: block;
            margin-bottom: 4px;
            font-size: var(--pr-text-xs);
            font-weight: 600;
            color: var(--pr-ink-2);
        }

        .emp-zoom {
            display: flex;
            align-items: center;
            gap: var(--pr-space-2xs);
            margin-left: auto;
        }

        .emp-zoom span {
            min-width: 44px;
            text-align: center;
            font-size: var(--pr-text-xs);
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            color: var(--pr-ink-2);
        }

        #chart-area {
            position: relative;
            height: 600px;
            overflow: hidden;
            background: var(--pr-paper);
            cursor: grab;
            border-radius: 0 0 var(--pr-radius) var(--pr-radius);
        }

        #chart-placeholder {
            display: flex;
            align-items: center;
            justify-content: center;
            height: 100%;
            padding: var(--pr-space-lg);
            text-align: center;
            font-size: var(--pr-text-sm);
            color: var(--pr-muted);
        }

        #svg-chart {
            position: absolute;
            top: 0;
            left: 0;
            transform-origin: 0 0;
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
            .emp-chart-tools,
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
        /* ── Jenis cuti: form ── */
        .lt-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 320px); gap: var(--pr-space-lg); align-items: start; }
        .lt-aside { position: sticky; top: 90px; margin-bottom: 0; }
        .lt-callout { margin: 0; padding: var(--pr-space-sm) var(--pr-space-md); border-radius: var(--pr-radius); background: var(--pr-accent-soft); font-size: var(--pr-text-sm); line-height: 1.55; color: var(--pr-ink); }
        .lt-callout code, .emp-help code, .emp-savebar code { font-size: 0.92em; color: var(--pr-accent-deep); background: none; padding: 0; }
        .lt-suffix { display: flex; align-items: center; gap: var(--pr-space-xs); }
        .lt-suffix .emp-input { max-width: 9rem; }
        .lt-suffix span { font-size: var(--pr-text-sm); color: var(--pr-ink-2); white-space: nowrap; }
        .lt-seg { display: inline-flex; flex-wrap: wrap; gap: 0; border: 1px solid var(--pr-rule); border-radius: var(--pr-radius); overflow: hidden; }
        .lt-seg label { margin: 0; cursor: pointer; }
        .lt-seg label + label { border-left: 1px solid var(--pr-rule); }
        .lt-seg input { position: absolute; opacity: 0; pointer-events: none; }
        .lt-seg span { display: block; padding: 8px 14px; font-size: var(--pr-text-sm); font-weight: 600; color: var(--pr-ink-2); background: var(--pr-panel); transition: background-color 0.15s, color 0.15s; }
        .lt-seg input:checked + span { background: var(--pr-accent-soft); color: var(--pr-accent-deep); }
        .lt-seg label:hover span { color: var(--pr-ink); }
        .lt-seg input:focus-visible + span { outline: 2px solid var(--pr-focus); outline-offset: -2px; }
        .lt-dur { margin-top: var(--pr-space-sm); }
        .lt-dur[hidden], #special-box[hidden] { display: none; }
        .lt-chips { display: flex; flex-wrap: wrap; gap: var(--pr-space-xs); }
        .lt-chip { padding: 6px 12px; }
        .lt-eligible { padding: var(--pr-space-md) var(--pr-space-lg) var(--pr-space-sm); }
        .lt-eligible strong { display: block; font-size: 2.25rem; line-height: 1.1; font-weight: 800; font-variant-numeric: tabular-nums; color: var(--pr-ink); }
        .lt-eligible span { font-size: var(--pr-text-sm); color: var(--pr-ink-2); }
        .lt-meter { height: 8px; margin-top: var(--pr-space-sm); border-radius: var(--pr-pill); background: var(--pr-paper-2); overflow: hidden; }
        .lt-meter i { display: block; height: 100%; border-radius: var(--pr-pill); background: var(--pr-accent); transform-origin: left; transition: transform 0.25s ease; }
        .lt-rules { margin: 0; padding: var(--pr-space-sm) var(--pr-space-lg) var(--pr-space-md) calc(var(--pr-space-lg) + 1em); border-top: 1px solid var(--pr-rule); font-size: var(--pr-text-sm); line-height: 1.55; color: var(--pr-ink); }
        .lt-rules li + li { margin-top: 4px; }
        .lt-usage { display: grid; grid-template-columns: 1fr 1fr; margin: 0; border-top: 1px solid var(--pr-rule); }
        .lt-usage > div { padding: var(--pr-space-sm) var(--pr-space-lg); }
        .lt-usage > div + div { border-left: 1px solid var(--pr-rule); }
        .lt-usage dt { font-size: var(--pr-text-xs); font-weight: 600; color: var(--pr-ink-2); }
        .lt-usage dd { margin: 0; font-weight: 800; font-variant-numeric: tabular-nums; color: var(--pr-ink); }
        .emp-field > label.emp-check { display: flex; margin-bottom: 0; font-weight: 400; }
        .lt-rule-list li, .lt-rules li { line-height: 1.5; }
        @media (max-width: 40rem) { .emp-savebar > span { display: none; } .emp-savebar { justify-content: flex-end; } }
        @media (max-width: 64rem) { .lt-grid { grid-template-columns: minmax(0, 1fr); } .lt-aside { position: static; order: -1; } }
        @media (prefers-reduced-motion: reduce) { .lt-meter i, .lt-seg span { transition: none; } }

        .po-names { margin: 0; padding: var(--pr-space-sm) var(--pr-space-lg) var(--pr-space-md); border-top: 1px solid var(--pr-rule); font-size: var(--pr-text-xs); line-height: 1.55; color: var(--pr-ink-2); }
        .tl-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 170px), 1fr)); margin: 0; }
        .tl-stats > div { padding: var(--pr-space-md) var(--pr-space-lg); border-right: 1px solid var(--pr-rule); border-bottom: 1px solid var(--pr-rule); }
        .tl-stats > div.is-warn { background: var(--pr-warn-soft); }
        .tl-stats dt { font-size: var(--pr-text-sm); font-weight: 600; color: var(--pr-ink-2); }
        .tl-stats dd { margin: 2px 0 0; font-size: var(--pr-text-xl); font-weight: 800; font-variant-numeric: tabular-nums; color: var(--pr-ink); }
        .tl-stats dd small { font-size: var(--pr-text-sm); font-weight: 600; color: var(--pr-muted); }
        .tl-stats > div > span { display: block; font-size: var(--pr-text-xs); line-height: 1.45; color: var(--pr-ink-2); }

        .po-names { margin: 0; padding: var(--pr-space-sm) var(--pr-space-lg) var(--pr-space-md); border-top: 1px solid var(--pr-rule); font-size: var(--pr-text-xs); line-height: 1.55; color: var(--pr-ink-2); }
        .po-flags { display: flex; flex-wrap: wrap; gap: 6px; }
        .po-flags button { padding: 4px 12px; border: 1px solid var(--pr-rule); border-radius: var(--pr-pill); background: var(--pr-panel); font: inherit; font-size: var(--pr-text-sm); font-weight: 600; color: var(--pr-ink-2); cursor: pointer; transition: background-color 0.15s, color 0.15s, border-color 0.15s; }
        .po-flags button:hover { color: var(--pr-ink); }
        .po-flags button[aria-pressed="true"] { border-color: var(--pr-accent); background: var(--pr-accent-soft); color: var(--pr-accent-deep); }
        .po-flags button:focus-visible { outline: 2px solid var(--pr-focus); outline-offset: 2px; }
        .po-flags-wrap { padding: var(--pr-space-sm) var(--pr-space-lg); border-bottom: 1px solid var(--pr-rule); }
        @media (prefers-reduced-motion: reduce) { .po-remove, .po-flags button { transition: none; } }
        .po-names { margin: 0; padding: var(--pr-space-sm) var(--pr-space-lg) var(--pr-space-md); border-top: 1px solid var(--pr-rule); font-size: var(--pr-text-xs); line-height: 1.55; color: var(--pr-ink-2); }
        .co-missing { margin: 0; padding: var(--pr-space-sm) var(--pr-space-lg); border-top: 1px solid var(--pr-rule); background: var(--pr-warn-soft); font-size: var(--pr-text-sm); color: var(--pr-ink); }
        .gr-code { display: inline-block; margin-left: 4px; padding: 0 7px; border-radius: 6px; background: var(--pr-paper-2); font-size: var(--pr-text-xs); font-weight: 800; color: var(--pr-ink-2); vertical-align: 1px; }

        /* ── Lokasi ── */
        .st-map-wrap { padding: var(--pr-space-md) var(--pr-space-lg) 0; }
        .st-map { height: 360px; border: 1px solid var(--pr-rule); border-radius: var(--pr-radius); background: var(--pr-paper-2); z-index: 0; }
        .st-map:focus-visible { outline: 2px solid var(--pr-focus); outline-offset: 2px; }
        .st-addr { max-width: 46ch; }
        #stores-table .pr-cell-sub { white-space: normal; overflow-wrap: anywhere; }
        .st-maplink { color: var(--pr-accent-strong); text-decoration: underline; text-underline-offset: 2px; font-variant-numeric: tabular-nums; }
        .st-maplink:focus-visible { outline: 2px solid var(--pr-focus); outline-offset: 2px; }
        #stores-table td { vertical-align: top; }
        .emp-help code { font-size: 0.92em; color: var(--pr-accent-deep); background: none; padding: 0; }
        @media (max-width: 40rem) { .st-map { height: 280px; } }

        /* ── Pengaturan roster ── */
        .rs-flash { margin: 0 0 var(--pr-space-md); padding: var(--pr-space-sm) var(--pr-space-md); border-radius: var(--pr-radius-sm); background: var(--pr-success-soft); color: var(--pr-success); font-size: var(--pr-text-sm); font-weight: 600; }
        .rs-status { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); gap: var(--pr-space-lg); padding: var(--pr-space-lg); align-items: start; }
        .rs-window { margin: var(--pr-space-sm) 0 var(--pr-space-2xs); font-size: var(--pr-text-2xl); font-weight: 800; color: var(--pr-ink); line-height: 1.15; overflow-wrap: break-word; min-width: 0; }
        .rs-window-sub { margin: 0; color: var(--pr-ink-2); font-size: var(--pr-text-md); }
        .rs-next { margin: var(--pr-space-sm) 0 0; color: var(--pr-muted); font-size: var(--pr-text-sm); }
        .rs-facts { display: grid; gap: var(--pr-space-sm); margin: 0; }
        .rs-facts div { padding: var(--pr-space-sm) var(--pr-space-md); border: 1px solid var(--pr-rule); border-radius: var(--pr-radius-sm); }
        .rs-facts dt { font-size: var(--pr-text-xs); color: var(--pr-muted); font-weight: 600; }
        .rs-facts dd { margin: 2px 0 0; font-size: var(--pr-text-lg); font-weight: 800; color: var(--pr-ink); font-variant-numeric: tabular-nums; }
        .rs-facts dd small { display: block; font-size: var(--pr-text-xs); font-weight: 400; color: var(--pr-muted); }

        .rs-months { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--pr-space-lg); padding: var(--pr-space-md) var(--pr-space-lg) var(--pr-space-lg); }
        .rs-month h3 { margin: 0 0 var(--pr-space-xs); font-size: var(--pr-text-md); font-weight: 700; color: var(--pr-ink); }
        .rs-month p { margin: 0 0 var(--pr-space-sm); font-size: var(--pr-text-xs); color: var(--pr-muted); }
        .rs-cal { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 4px; margin: 0; padding: 0; list-style: none; }
        .rs-cal .rs-wd { font-size: var(--pr-text-xs); color: var(--pr-muted); text-align: center; padding-bottom: 2px; }
        .rs-day { display: flex; align-items: center; justify-content: center; min-height: 34px; border-radius: var(--pr-radius-sm); font-size: var(--pr-text-sm); font-variant-numeric: tabular-nums; color: var(--pr-muted); background: var(--pr-paper-2); }
        .rs-day.is-open { background: var(--pr-accent-soft); color: var(--pr-accent-deep); font-weight: 700; }
        .rs-day.is-today { box-shadow: inset 0 0 0 2px var(--pr-ink); color: var(--pr-ink); }
        .rs-legend { display: flex; flex-wrap: wrap; gap: var(--pr-space-md); padding: 0 var(--pr-space-lg) var(--pr-space-md); margin: 0; list-style: none; font-size: var(--pr-text-xs); color: var(--pr-muted); }
        .rs-legend li { display: flex; align-items: center; gap: var(--pr-space-xs); }
        .rs-swatch { width: 14px; height: 14px; border-radius: 4px; background: var(--pr-paper-2); }
        .rs-swatch.is-open { background: var(--pr-accent-soft); box-shadow: inset 0 0 0 1px var(--pr-accent); }
        .rs-swatch.is-today { background: transparent; box-shadow: inset 0 0 0 2px var(--pr-ink); }

        .rs-table { width: 100%; border-collapse: collapse; font-size: var(--pr-text-sm); }
        .rs-table th { text-align: left; font-weight: 600; color: var(--pr-muted); padding: var(--pr-space-sm); border-bottom: 1px solid var(--pr-rule); }
        .rs-table td { padding: var(--pr-space-sm); border-bottom: 1px solid var(--pr-rule); vertical-align: middle; color: var(--pr-ink); }
        .rs-table tr:last-child td { border-bottom: 0; }
        .rs-empty { padding: var(--pr-space-lg); }
        .rs-empty p { margin: 0 0 var(--pr-space-md); color: var(--pr-ink-2); max-width: 60ch; }

        .rs-days { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--pr-space-md); }
        .rs-sentence { margin: 0; padding: var(--pr-space-sm) var(--pr-space-md); border-radius: var(--pr-radius-sm); background: var(--pr-accent-soft); color: var(--pr-accent-deep); font-weight: 600; }
        .rs-warn { margin: var(--pr-space-xs) 0 0; color: var(--pr-warn); font-size: var(--pr-text-sm); }
        .rs-warn[hidden] { display: none; }

        @media (max-width: 48rem) {
            .rs-status, .rs-months, .rs-days { grid-template-columns: minmax(0, 1fr); }
        }

        /* ── Pengaturan TOIL ── */
        .ts-example { margin: 0; padding: var(--pr-space-md) var(--pr-space-lg); display: grid; gap: var(--pr-space-sm); }
        .ts-example div { padding-bottom: var(--pr-space-sm); border-bottom: 1px solid var(--pr-rule); }
        .ts-example div:last-child { padding-bottom: 0; border-bottom: 0; }
        .ts-example dt { font-size: var(--pr-text-xs); font-weight: 600; color: var(--pr-muted); }
        .ts-example dd { margin: 2px 0 0; font-size: var(--pr-text-lg); font-weight: 800; color: var(--pr-ink); font-variant-numeric: tabular-nums; overflow-wrap: break-word; min-width: 0; }
        .ts-example dd small { display: block; font-size: var(--pr-text-xs); font-weight: 400; color: var(--pr-muted); }
        .ts-fixed { margin: 0; padding: var(--pr-space-sm) var(--pr-space-lg) var(--pr-space-md) calc(var(--pr-space-lg) + 1em); border-top: 1px solid var(--pr-rule); font-size: var(--pr-text-sm); line-height: 1.55; color: var(--pr-ink-2); }
        .ts-fixed li + li { margin-top: 4px; }
        .ts-fixed-title { margin: 0; padding: var(--pr-space-sm) var(--pr-space-lg) 0; font-size: var(--pr-text-sm); font-weight: 700; color: var(--pr-ink); }
        .ts-when { white-space: nowrap; font-variant-numeric: tabular-nums; color: var(--pr-ink-2); }
        .ts-who { color: var(--pr-muted); }
        .ts-flash-none { background: var(--pr-paper-2); color: var(--pr-ink-2); }
        @media (max-width: 64rem) {
            .lt-grid { grid-template-columns: minmax(0, 1fr); }
            .lt-aside { position: static; }
        }
        /* Pengaturan Annual Leave */
        /* Kelompok centang: legend setara label field (bukan legend bawaan Bootstrap yang besar) */
        .al-group { grid-column: 1 / -1; min-width: 0; margin: 0; padding: 0; border: 0; }
        .al-group legend { float: none; width: auto; margin: 0 0 4px; padding: 0; font-size: var(--pr-text-sm); font-weight: 700; line-height: inherit; color: var(--pr-ink); }
        .al-group .emp-help { display: block; margin-top: var(--pr-space-xs); }
        .al-options { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 13rem), 1fr)); gap: var(--pr-space-xs); }
        .al-options .emp-check { align-items: center; min-height: 44px; font-size: var(--pr-text-sm); color: var(--pr-ink); }
        .al-options .emp-check input { margin-top: 0; }
        .al-opt-name { min-width: 0; overflow-wrap: break-word; }
        .al-opt-code { color: var(--pr-muted); }
        .al-opt-count { margin-left: auto; padding-left: var(--pr-space-xs); font-size: var(--pr-text-xs); color: var(--pr-muted); font-variant-numeric: tabular-nums; white-space: nowrap; }
        .al-opt-count.is-zero { opacity: .7; }
        /* Pratinjau: dua angka sejajar di dalam .ts-example */
        .ts-example .al-split { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--pr-space-sm); }
        .ts-example .al-split > div { padding-bottom: 0; border-bottom: 0; }
        /* Cara kerja: alur langkah + cek satu karyawan */
        .al-how { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); }
        .al-how > * { padding: var(--pr-space-md) var(--pr-space-lg) var(--pr-space-lg); min-width: 0; }
        .al-how > * + * { border-left: 1px solid var(--pr-rule); }
        .al-how > .al-flow { margin: 0; list-style: none; counter-reset: step; }
        .al-step { position: relative; display: grid; grid-template-columns: 28px minmax(0, 1fr) auto; column-gap: var(--pr-space-sm); padding-bottom: var(--pr-space-md); }
        .al-step::before { counter-increment: step; content: counter(step); display: grid; place-items: center; width: 28px; height: 28px; border-radius: 50%; background: var(--pr-accent-soft); color: var(--pr-accent-strong); font-size: var(--pr-text-sm); font-weight: 700; font-variant-numeric: tabular-nums; }
        .al-step:not(:last-child)::after { content: ""; position: absolute; left: 13px; top: 32px; bottom: 4px; width: 2px; background: var(--pr-rule); }
        .al-step-q { margin: 3px 0 0; font-size: var(--pr-text-sm); font-weight: 700; color: var(--pr-ink); }
        .al-step-a { margin: 2px 0 0; font-size: var(--pr-text-xs); line-height: 1.5; color: var(--pr-ink-2); }
        .al-step-a a { color: var(--pr-accent-strong); }
        .al-step-a a:focus-visible { outline: 2px solid var(--pr-accent); outline-offset: 2px; }
        .al-step-mark { align-self: start; margin-top: 3px; padding: 2px 8px; border-radius: var(--pr-radius-sm); font-size: var(--pr-text-xs); font-weight: 700; white-space: nowrap; }
        .al-step-mark:empty { display: none; }
        .al-step-mark.is-pass { background: var(--pr-success-soft); color: var(--pr-success); }
        .al-step-mark.is-fail { background: var(--pr-warn-soft); color: var(--pr-warn); }
        .al-step-mark.is-skip { color: var(--pr-muted); }
        .al-step.is-final::before { content: "="; }
        .al-step.is-final .al-step-q { font-size: var(--pr-text-md); }
        .al-try h3 { margin: 0; font-size: var(--pr-text-sm); font-weight: 700; color: var(--pr-ink); }
        .al-try p { margin: 2px 0 var(--pr-space-sm); font-size: var(--pr-text-xs); line-height: 1.5; color: var(--pr-ink-2); }
        .al-try-out { margin-top: var(--pr-space-sm); padding: var(--pr-space-sm) var(--pr-space-md); border-radius: var(--pr-radius-sm); background: var(--pr-accent-soft); font-size: var(--pr-text-sm); line-height: 1.5; color: var(--pr-ink); }
        .al-try-out strong { display: block; font-size: var(--pr-text-lg); }
        .al-try-out:empty { display: none; }
        .al-uses { margin: var(--pr-space-md) 0 0; padding: var(--pr-space-sm) 0 0 1.2em; border-top: 1px solid var(--pr-rule); font-size: var(--pr-text-xs); line-height: 1.55; color: var(--pr-ink-2); }
        .al-uses li + li { margin-top: 2px; }
        .al-tag { display: inline-block; margin-left: 4px; padding: 0 6px; border-radius: var(--pr-radius-sm); background: var(--pr-accent-soft); color: var(--pr-accent-strong); font-size: var(--pr-text-xs); font-weight: 700; vertical-align: 1px; }
        /* Pertanyaan umum */
        .al-faq details { border-top: 1px solid var(--pr-rule); }
        .al-faq summary { padding: var(--pr-space-sm) var(--pr-space-lg); font-size: var(--pr-text-sm); font-weight: 700; color: var(--pr-ink); cursor: pointer; }
        .al-faq summary:focus-visible { outline: 2px solid var(--pr-accent); outline-offset: -2px; }
        .al-faq details > div { padding: 0 var(--pr-space-lg) var(--pr-space-md); font-size: var(--pr-text-sm); line-height: 1.6; color: var(--pr-ink-2); }
        .al-faq details > div a { color: var(--pr-accent-strong); }
        @media (max-width: 64rem) { .al-how { grid-template-columns: minmax(0, 1fr); } .al-how > * + * { border-left: 0; border-top: 1px solid var(--pr-rule); } }
        .al-options.is-compact { grid-template-columns: repeat(auto-fill, minmax(min(100%, 9rem), 1fr)); }
        /* Daftar aturan tetap: line-height tema (stisla) terlalu renggang untuk daftar pendek */
        .ts-fixed li { line-height: 1.5; }
        .al-history td { vertical-align: top; }
        .al-history td div + div { margin-top: 2px; }
        @media (max-width: 64rem) {
            /* Di layar sempit form dulu, pratinjau sesudahnya (bukan di atas form seperti bawaan .lt-aside) */
            .lt-grid .lt-aside { order: 1; }
        }
        @media (max-width: 40rem) {
            .emp-fields.al-days { grid-template-columns: minmax(0, 1fr); }
            .tl-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .tl-stats > div { padding: var(--pr-space-sm) var(--pr-space-md); }
            /* Riwayat jadi kartu bertumpuk: waktu & pelaku di atas, perubahan selebar layar */
            .al-history thead { display: none; }
            .al-history tr { display: grid; grid-template-columns: auto 1fr; column-gap: var(--pr-space-sm); padding: var(--pr-space-sm) 0; border-bottom: 1px solid var(--pr-rule); }
            .al-history tr:last-child { border-bottom: 0; }
            .al-history td { padding: 0 var(--pr-space-md); border-bottom: 0; }
            .al-history td:last-child { grid-column: 1 / -1; padding-top: 4px; }
        }
    </style>
@endpush

@section('main')
    @php
        $req = '<span class="emp-req" aria-hidden="true">*</span>';
        $num = fn($v) => \App\Models\AnnualLeaveSetting::num($v);
        $defaults = \App\Models\AnnualLeaveSetting::DEFAULTS;
        $excluded = old('excluded_statuses', $setting->excluded());
        $checkedGradings = old('grading_ids', $setting->gradingIds());
        $gradingNames = collect($gradings)->pluck('name', 'id');
        $gradingOrder = collect($gradings)->pluck('id')->flip();
        $lastBy = $setting->updatedBy?->employee?->employee_name ?? $setting->updatedBy?->username;
        $nextYear = $year + 1;
    @endphp
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <h1 class="pr-title">Pengaturan Annual Leave</h1>
                    <p class="pr-lede">
                        Jatah cuti tahunan yang dibagikan otomatis setiap malam jam 23:10 ke karyawan yang memenuhi syarat.
                        @if ($saved && $setting->updated_at)
                            Terakhir diubah {{ $setting->updated_at->locale('id')->translatedFormat('j F Y, H:i') }}@if ($lastBy) oleh {{ $lastBy }}@endif.
                        @else
                            Belum pernah diubah: semua angka masih nilai bawaan.
                        @endif
                        Tanda {!! $req !!} wajib diisi.
                    </p>
                </div>
                <div class="pr-actions">
                    @can('ManageLeavestype')
                        <a href="{{ route('pages.Leavestype') }}" class="pr-btn"><i class="fas fa-list" aria-hidden="true"></i> Jenis cuti</a>
                    @endcan
                </div>
            </header>

            @if (session('success'))
                <p class="rs-flash {{ session('success') === 'Tidak ada yang berubah.' ? 'ts-flash-none' : '' }}" role="status">{{ session('success') }}</p>
            @endif

            <section class="pr-panel" aria-label="Saldo Annual Leave tahun ini">
                <dl class="tl-stats">
                    <div><dt>Punya saldo {{ $year }}</dt><dd>{{ number_format($balances->people ?? 0, 0, ',', '.') }}</dd><span>karyawan</span></div>
                    @php($left = (float) ($balances->days_left ?? 0))
                    <div><dt>Sisa saldo {{ $year }}</dt><dd>{{ number_format($left, fmod($left, 1) ? 1 : 0, ',', '.') }}</dd><span>hari, semua karyawan</span></div>
                    <div><dt>Jatah berlaku</dt><dd>{{ $num($setting->regular_days) }} / {{ $num($setting->grading_days) }}</dd><span>hari, karyawan / grading terpilih</span></div>
                    <div><dt>Karyawan aktif</dt><dd>{{ number_format($employees->count(), 0, ',', '.') }}</dd><span>dasar pratinjau di bawah</span></div>
                </dl>
            </section>

            <section class="pr-panel" aria-labelledby="al-h-how">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="al-h-how">Cara kerja pembagian</h2>
                        <span class="pr-panel-sub">Setiap malam jam 23:10 sistem memeriksa setiap karyawan dengan urutan di bawah. Yang lolos semua langkah langsung mendapat saldo {{ $year }}; tidak perlu ada yang dibagikan manual.</span>
                    </div>
                </div>
                <div class="al-how">
                    <ol class="al-flow" id="al-flow">
                        <li class="al-step" data-step="active">
                            <div>
                                <p class="al-step-q">Status karyawan Active?</p>
                                <p class="al-step-a">Karyawan resign, nonaktif, atau dihapus dilewati. Tetap, tidak diatur di halaman ini.</p>
                            </div>
                            <span class="al-step-mark"></span>
                        </li>
                        <li class="al-step" data-step="status">
                            <div>
                                <p class="al-step-q">Status kepegawaian tidak dikecualikan?</p>
                                <p class="al-step-a">Status yang dicentang di <a href="#al-h-rules">Status tanpa jatah</a> dilewati. Sekarang: <span data-live="excluded">{{ collect($setting->excluded())->map(fn($x) => $statuses[$x] ?? $x)->implode(', ') ?: 'tidak ada' }}</span>.</p>
                            </div>
                            <span class="al-step-mark"></span>
                        </li>
                        <li class="al-step" data-step="tenure">
                            <div>
                                <p class="al-step-q">Sudah bekerja minimal <span data-live="months">{{ $setting->min_tenure_months }}</span> bulan?</p>
                                <p class="al-step-a">Dihitung dari tanggal bergabung, diatur di <a href="#min_tenure_months">Masa kerja minimal</a>. Karyawan baru diberi pada malam masa kerjanya genap, jumlahnya penuh (tidak dipotong prorata).</p>
                            </div>
                            <span class="al-step-mark"></span>
                        </li>
                        <li class="al-step" data-step="balance">
                            <div>
                                <p class="al-step-q">Belum punya saldo Annual Leave {{ $year }}?</p>
                                <p class="al-step-a">Satu karyawan hanya mendapat satu saldo per tahun. Yang sudah punya dilewati, jadi saldonya tidak pernah dobel atau tertimpa.</p>
                            </div>
                            <span class="al-step-mark"></span>
                        </li>
                        <li class="al-step is-final" data-step="days">
                            <div>
                                <p class="al-step-q">Diberi <span data-live="graded">{{ $num($setting->grading_days) }}</span> hari kalau gradingnya dicentang, selain itu <span data-live="regular">{{ $num($setting->regular_days) }}</span> hari</p>
                                <p class="al-step-a">Diatur di <a href="#al-h-days">Jatah per tahun</a>. Grading dibaca saat saldo dibuat; naik grading di tengah tahun berlaku untuk saldo tahun berikutnya.</p>
                            </div>
                            <span class="al-step-mark"></span>
                        </li>
                    </ol>

                    <div class="al-try">
                        <h3 id="al-h-try">Cek satu karyawan</h3>
                        <p>Pilih nama untuk melihat langkah mana yang lolos dan berapa harinya. Memakai isian form di bawah, termasuk yang belum disimpan.</p>
                        <label class="sr-only" for="al-try-input">Nama karyawan aktif</label>
                        <input type="search" id="al-try-input" class="emp-input" list="al-try-list" placeholder="Ketik nama atau NIK" autocomplete="off" aria-describedby="al-h-try">
                        <datalist id="al-try-list">
                            @foreach ($employees as $e)<option value="{{ $e['n'] }}"></option>@endforeach
                        </datalist>
                        <div class="al-try-out" id="al-try-out" aria-live="polite"></div>

                        <p class="ts-fixed-title" style="padding:var(--pr-space-md) 0 0">Cara mengubah</p>
                        <ol class="al-uses">
                            <li>Ubah angka atau centang di form di bawah.</li>
                            <li>Lihat panel <a href="#al-h-impact">Dampak angka ini</a>: jumlah karyawan dan hari langsung dihitung ulang.</li>
                            <li>Tekan <strong>Simpan pengaturan</strong>. Berlaku untuk saldo yang dibagikan mulai malam ini; saldo yang sudah ada tidak berubah.</li>
                        </ol>
                    </div>
                </div>
            </section>

            <form action="{{ route('annualleavesetting.update') }}" method="POST" id="al-form" novalidate>
                @csrf
                @method('PUT')

                @if ($errors->any())
                    <div class="emp-errors" role="alert">
                        <strong>{{ $errors->count() }} isian perlu diperbaiki.</strong>
                        <ul>@foreach ($errors->keys() as $key)<li>{{ $labels[\Illuminate\Support\Str::before($key, '.')] ?? $key }}: {{ $errors->first($key) }}</li>@endforeach</ul>
                    </div>
                @endif

                <div class="lt-grid">
                    <div class="emp-sections">
                        <section class="pr-panel" aria-labelledby="al-h-days">
                            <div class="pr-panel-head">
                                <div>
                                    <h2 class="pr-panel-title" id="al-h-days">Jatah per tahun <span class="al-tag">langkah 5</span></h2>
                                    <span class="pr-panel-sub">Diberikan sekali per tahun kalender. Saldo {{ $year }} yang sudah dibagikan tidak berubah; angka baru dipakai untuk saldo yang diberikan berikutnya.</span>
                                </div>
                            </div>
                            <div class="emp-fields al-days">
                                @foreach ([
                                    ['regular_days', 'Karyawan yang gradingnya tidak dicentang, termasuk yang belum punya grading.'],
                                    ['grading_days', 'Karyawan yang gradingnya dicentang di bawah.'],
                                ] as [$key, $help])
                                    <div class="emp-field">
                                        <label for="{{ $key }}">{{ $labels[$key] }} {!! $req !!}</label>
                                        <div class="lt-suffix">
                                            <input type="number" inputmode="decimal" class="emp-input @error($key) is-invalid @enderror" id="{{ $key }}" name="{{ $key }}"
                                                value="{{ old($key, $num($setting->{$key})) }}" step="0.5" min="0" max="60" required
                                                aria-describedby="{{ $key }}-help @error($key) {{ $key }}-error @enderror">
                                            <span>hari</span>
                                        </div>
                                        <span class="emp-help" id="{{ $key }}-help">{{ $help }} Bawaan: {{ $num($defaults[$key]) }} hari.</span>
                                        @error($key)<span class="emp-error" id="{{ $key }}-error">{{ $message }}</span>@enderror
                                    </div>
                                @endforeach
                                <fieldset class="al-group" aria-describedby="grading-help">
                                    <legend>Grading yang mendapat jatah grading terpilih</legend>
                                    @if (count($gradings))
                                        <div class="al-options">
                                            @foreach ($gradings as $g)
                                                <label class="emp-check">
                                                    <input type="checkbox" name="grading_ids[]" value="{{ $g['id'] }}" @checked(in_array($g['id'], $checkedGradings, true))>
                                                    <span class="al-opt-name">{{ $g['name'] }}@if ($g['code']) <span class="al-opt-code">{{ $g['code'] }}</span>@endif</span>
                                                    <span class="al-opt-count {{ $g['active'] ? '' : 'is-zero' }}">{{ $g['active'] }} aktif</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    @else
                                        <p class="emp-help">Belum ada grading. Tambahkan di menu Gradings, lalu kembali ke sini.</p>
                                    @endif
                                    <span class="emp-help" id="grading-help">Urut dari level tertinggi; angka di kanan = karyawan aktif.@if ($noGrading) {{ $noGrading }} karyawan aktif belum punya grading dan mendapat jatah karyawan.@endif</span>
                                    @error('grading_ids')<span class="emp-error">{{ $message }}</span>@enderror
                                    @error('grading_ids.*')<span class="emp-error">{{ $message }}</span>@enderror
                                </fieldset>
                            </div>
                        </section>

                        <section class="pr-panel" aria-labelledby="al-h-rules">
                            <div class="pr-panel-head">
                                <div>
                                    <h2 class="pr-panel-title" id="al-h-rules">Siapa yang berhak <span class="al-tag">langkah 2 dan 3</span></h2>
                                    <span class="pr-panel-sub">Hanya karyawan berstatus Active. Dicek setiap malam, jadi karyawan yang masa kerjanya baru cukup di tengah tahun langsung diberi malam itu.</span>
                                </div>
                            </div>
                            <div class="emp-fields">
                                <div class="emp-field">
                                    <label for="min_tenure_months">{{ $labels['min_tenure_months'] }} {!! $req !!}</label>
                                    <div class="lt-suffix">
                                        <input type="number" inputmode="numeric" class="emp-input @error('min_tenure_months') is-invalid @enderror" id="min_tenure_months" name="min_tenure_months"
                                            value="{{ old('min_tenure_months', $setting->min_tenure_months) }}" step="1" min="0" max="60" required
                                            aria-describedby="min_tenure_months-help @error('min_tenure_months') min_tenure_months-error @enderror">
                                        <span>bulan</span>
                                    </div>
                                    <span class="emp-help" id="min_tenure_months-help">Dihitung dari tanggal bergabung. Isi 0 supaya karyawan baru langsung dapat jatah. Bawaan: {{ $defaults['min_tenure_months'] }} bulan.</span>
                                    @error('min_tenure_months')<span class="emp-error" id="min_tenure_months-error">{{ $message }}</span>@enderror
                                </div>
                                <fieldset class="al-group" aria-describedby="excluded-help">
                                    <legend>{{ $labels['excluded_statuses'] }}</legend>
                                    <div class="al-options is-compact">
                                        @foreach ($statuses as $value => $label)
                                            <label class="emp-check">
                                                <input type="checkbox" name="excluded_statuses[]" value="{{ $value }}" @checked(in_array($value, $excluded, true))>
                                                <span class="al-opt-name">{{ $label }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    <span class="emp-help" id="excluded-help">Status yang dicentang tidak diberi jatah. DW dan On Job Training memang tidak bisa mengajukan cuti biasa, jadi kalau diberi jatah, saldonya tidak bisa dipakai.</span>
                                    @error('excluded_statuses')<span class="emp-error">{{ $message }}</span>@enderror
                                    @error('excluded_statuses.*')<span class="emp-error">{{ $message }}</span>@enderror
                                </fieldset>
                            </div>
                        </section>

                        <div class="pr-actions" style="justify-content:flex-end">
                            <a href="{{ route('annualleavesetting.index') }}" class="pr-btn">Batalkan perubahan</a>
                            <button type="submit" class="pr-btn pr-btn-primary">Simpan pengaturan</button>
                        </div>
                    </div>

                    <aside class="pr-panel lt-aside" aria-labelledby="al-h-impact">
                        <div class="pr-panel-head">
                            <div>
                                <h2 class="pr-panel-title" id="al-h-impact">Dampak angka ini</h2>
                                <span class="pr-panel-sub">Dari {{ number_format($employees->count(), 0, ',', '.') }} karyawan aktif sekarang, berubah saat angka diubah.</span>
                            </div>
                        </div>
                        @if ($employees->isEmpty())
                            <div class="rs-empty"><p>Belum ada karyawan aktif, jadi belum ada yang bisa dihitung.</p></div>
                        @else
                            <dl class="ts-example" aria-live="polite">
                                <div><dt>Diberi pada 1 Januari {{ $nextYear }}</dt><dd id="ex-next">Menghitung</dd></div>
                                <div><dt>Masih akan diberi di sisa {{ $year }}</dt><dd id="ex-rest">Menghitung</dd></div>
                                <div class="al-split">
                                    <div><dt>Tidak diberi karena status</dt><dd id="ex-status">Menghitung</dd></div>
                                    <div><dt>Masa kerja belum cukup</dt><dd id="ex-tenure">Menghitung</dd></div>
                                </div>
                                <div><dt>Bergabung hari ini, jatah pertama</dt><dd id="ex-first">Menghitung</dd></div>
                            </dl>
                        @endif
                        <p class="ts-fixed-title">Tidak diatur di sini</p>
                        <ul class="ts-fixed">
                            <li>Hanya karyawan berstatus Active yang diberi.</li>
                            <li>Satu saldo per karyawan per tahun kalender, tidak pernah dobel.</li>
                            <li>Sisa saldo tahun lalu tidak dipindah ke tahun baru.</li>
                            <li>Karyawan tanpa tanggal bergabung tidak diberi.</li>
                        </ul>
                    </aside>
                </div>
            </form>

            <section class="pr-panel al-faq" aria-labelledby="al-h-faq" style="margin-top:var(--pr-space-lg)">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="al-h-faq">Pertanyaan umum</h2>
                        <span class="pr-panel-sub">Klik pertanyaan untuk membuka jawabannya.</span>
                    </div>
                </div>
                <details>
                    <summary>Kalau angka diubah, apakah saldo yang sudah dibagikan ikut berubah?</summary>
                    <div>Tidak. Saldo {{ $year }} yang sudah ada tetap. Angka baru dipakai untuk saldo yang dibagikan sesudah disimpan: karyawan yang masa kerjanya baru cukup di sisa {{ $year }}, lalu semua karyawan pada 1 Januari {{ $nextYear }}.</div>
                </details>
                <details>
                    <summary>Bagaimana menambah atau mengoreksi saldo satu karyawan?</summary>
                    <div>
                        Halaman ini hanya mengatur aturan untuk semua karyawan. Untuk satu orang, ubah saldonya di
                        @can('ManageLeavesbalance')<a href="{{ route('pages.Leavesbalance') }}">Saldo cuti</a>@else menu Saldo cuti (perlu akses ManageLeavesbalance)@endcan.
                    </div>
                </details>
                <details>
                    <summary>Karyawan naik grading di tengah tahun, apakah jatahnya bertambah?</summary>
                    <div>Saldo tahun berjalan tidak berubah karena sudah dibuat. Saldo tahun berikutnya otomatis memakai grading barunya. Kalau ingin ditambah sekarang, koreksi saldonya di Saldo cuti.</div>
                </details>
                <details>
                    <summary>Karyawan baru kapan mendapat jatah, dan berapa?</summary>
                    <div>Pada malam masa kerjanya genap {{ $setting->min_tenure_months }} bulan (lihat langkah 3), sebanyak jatah penuh sesuai gradingnya. Contoh: bergabung 15 Maret {{ $year }} dengan masa kerja minimal 12 bulan, saldo {{ $nextYear }} dibuat malam 15 Maret {{ $nextYear }}.</div>
                </details>
                <details>
                    <summary>Karyawan tidak punya grading atau status kepegawaian kosong?</summary>
                    <div>Tanpa grading: mendapat jatah karyawan (bukan jatah grading terpilih). Status kepegawaian kosong: tetap diberi, karena hanya status yang dicentang yang dikecualikan. Lengkapi datanya di menu Karyawan supaya hasilnya sesuai.</div>
                </details>
                <details>
                    <summary>Sisa cuti tahun lalu dibawa ke tahun baru?</summary>
                    <div>Tidak. Setiap tahun karyawan mendapat saldo baru; sisa tahun lalu tidak dijumlahkan.</div>
                </details>
            </section>

            <section class="pr-panel" aria-labelledby="al-h-history" style="margin-top:var(--pr-space-lg)">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="al-h-history">Riwayat perubahan</h2>
                        <span class="pr-panel-sub">10 perubahan terakhir.</span>
                    </div>
                </div>
                @if ($history->isEmpty())
                    <div class="rs-empty"><p>Belum ada perubahan. Setiap kali pengaturan disimpan, nilai lama dan barunya dicatat di sini dan di Activity Logs.</p></div>
                @else
                    @php($show = fn($v) => is_array($v) ? ($v ? collect($v)->sortBy(fn($x) => $gradingOrder[$x] ?? 99)->map(fn($x) => $statuses[$x] ?? $gradingNames[$x] ?? $x)->implode(', ') : 'tidak ada') : $num($v))
                    <div style="overflow-x:auto">
                        <table class="rs-table al-history">
                            <thead><tr><th scope="col">Waktu</th><th scope="col">Oleh</th><th scope="col">Perubahan</th></tr></thead>
                            <tbody>
                                @foreach ($history as $log)
                                    @php($old = $log->properties['old'] ?? [])
                                    @php($new = $log->properties['attributes'] ?? [])
                                    <tr>
                                        <td class="ts-when">{{ $log->created_at->locale('id')->translatedFormat('j M Y, H:i') }}</td>
                                        <td class="ts-who">{{ $log->causer?->employee?->employee_name ?? $log->causer?->username ?? 'Sistem' }}</td>
                                        <td>
                                            @foreach ($new as $key => $to)
                                                <div>{{ $labels[$key] ?? $key }}: {{ $show($old[$key] ?? 0) }} menjadi <strong>{{ $show($to) }}</strong></div>
                                            @endforeach
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </section>
    </div>
@endsection

@push('scripts')
    <script>
        // Pratinjau langsung: aturan sama dengan AnnualLeaveSetting::eligibleQuery() + daysFor()
        (function() {
            const people = @json($employees);
            const form = document.getElementById('al-form');
            if (!people.length || !form) return;

            const $ = id => document.getElementById(id);
            const fmt = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
            const num = v => String(Math.round(v * 100) / 100).replace('.', ',');
            const int = v => v.toLocaleString('id-ID');
            const parse = s => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); };
            const subMonths = (date, months) => {
                // Sama dengan Carbon subMonthsNoOverflow: tanggal 31 jadi akhir bulan tujuan
                const r = new Date(date.getFullYear(), date.getMonth() - months, 1);
                r.setDate(Math.min(date.getDate(), new Date(r.getFullYear(), r.getMonth() + 1, 0).getDate()));
                return r;
            };
            const addMonths = (date, months) => subMonths(date, -months);
            const today = new Date(); today.setHours(0, 0, 0, 0);
            const nextJan = new Date({{ $nextYear }}, 0, 1);
            const yearEnd = new Date({{ $year }}, 11, 31);
            const bad = '<small>Isi angka yang valid</small>';

            function render() {
                const regular = parseFloat(String($('regular_days').value).replace(',', '.'));
                const graded = parseFloat(String($('grading_days').value).replace(',', '.'));
                const picked = new Set([...form.querySelectorAll('input[name="grading_ids[]"]:checked')].map(i => i.value));
                const months = parseInt($('min_tenure_months').value, 10);
                const excluded = [...form.querySelectorAll('input[name="excluded_statuses[]"]:checked')].map(i => i.value);

                if (!(regular >= 0) || !(graded >= 0) || !(months >= 0)) {
                    ['ex-next', 'ex-rest', 'ex-status', 'ex-tenure', 'ex-first'].forEach(id => $(id).innerHTML = bad);
                    return;
                }

                const cutNext = subMonths(nextJan, months), cutYearEnd = subMonths(yearEnd, months);
                let reg = 0, top = 0, byStatus = 0, byTenure = 0, rest = 0, noDate = 0;
                for (const p of people) {
                    if (p.s && excluded.includes(p.s)) { byStatus++; continue; }
                    if (!p.j) { noDate++; continue; }
                    const joined = parse(p.j);
                    if (joined <= cutNext) { picked.has(p.g) ? top++ : reg++; } else { byTenure++; }
                    if (!p.h && joined <= cutYearEnd) rest++;
                }

                const total = reg * regular + top * graded;
                $('ex-next').innerHTML = `${int(reg + top)} karyawan, ${num(total)} hari`
                    + `<small>${int(reg)} × ${num(regular)} hari${top ? `, ${int(top)} grading terpilih × ${num(graded)} hari` : ''}.</small>`;
                $('ex-rest').innerHTML = rest
                    ? `${int(rest)} karyawan<small>Belum punya saldo {{ $year }}; diberi pada malam masa kerjanya cukup.</small>`
                    : `Tidak ada<small>Semua yang berhak di {{ $year }} sudah punya saldo.</small>`;
                $('ex-status').innerHTML = `${int(byStatus)}<small>${excluded.length ? 'status dicentang' : 'tidak ada'}</small>`;
                $('ex-tenure').innerHTML = `${int(byTenure)}<small>per 1 Januari${noDate ? ', ' + int(noDate) + ' tanpa tanggal bergabung' : ''}</small>`;
                $('ex-first').innerHTML = months === 0
                    ? `Malam ini<small>Tanpa syarat masa kerja.</small>`
                    : `${fmt.format(addMonths(today, months))}<small>Setelah ${months} bulan bekerja.</small>`;
            }

            // Alur "Cara kerja": angka di teks ikut isian form, dan cek satu karyawan
            const statusNames = @json($statuses);
            const gradingNames = @json($gradingNames);
            const byName = new Map(people.map(p => [p.n, p]));
            const tryInput = $('al-try-input');
            const setLive = (key, text) => document.querySelectorAll(`[data-live="${key}"]`).forEach(el => el.textContent = text);
            const marks = {};
            document.querySelectorAll('#al-flow [data-step]').forEach(li => marks[li.dataset.step] = li.querySelector('.al-step-mark'));
            const mark = (step, state, text) => { marks[step].className = 'al-step-mark' + (state ? ' is-' + state : ''); marks[step].textContent = text || ''; };

            function check() {
                const regular = parseFloat(String($('regular_days').value).replace(',', '.'));
                const graded = parseFloat(String($('grading_days').value).replace(',', '.'));
                const months = parseInt($('min_tenure_months').value, 10);
                const excluded = [...form.querySelectorAll('input[name="excluded_statuses[]"]:checked')].map(i => i.value);
                const picked = new Set([...form.querySelectorAll('input[name="grading_ids[]"]:checked')].map(i => i.value));

                setLive('regular', regular >= 0 ? num(regular) : '?');
                setLive('graded', graded >= 0 ? num(graded) : '?');
                setLive('months', months >= 0 ? months : '?');
                setLive('excluded', excluded.map(s => statusNames[s] || s).join(', ') || 'tidak ada');

                const out = $('al-try-out');
                const p = tryInput ? byName.get(tryInput.value) : null;
                if (!p) {
                    Object.keys(marks).forEach(k => mark(k, null));
                    out.innerHTML = tryInput && tryInput.value ? 'Nama tidak ditemukan di karyawan aktif. Pilih dari daftar yang muncul saat mengetik.' : '';
                    return;
                }

                const stop = (step, why, head = 'Tidak diberi') => {
                    const order = Object.keys(marks);
                    order.forEach((k, i) => i < order.indexOf(step) ? mark(k, 'pass', 'Lolos') : k === step ? mark(k, 'fail', 'Berhenti') : mark(k, 'skip', 'Tidak dicek'));
                    out.innerHTML = `<strong>${head}</strong>${why}`;
                };
                const gName = p.g ? (gradingNames[p.g] || 'grading lain') : 'belum punya grading';

                if (p.s && excluded.includes(p.s)) return stop('status', `Status kepegawaiannya ${statusNames[p.s] || p.s}, yang dicentang di Status tanpa jatah.`);
                if (!p.j) return stop('tenure', 'Tanggal bergabungnya kosong. Lengkapi di data karyawan.');
                const joined = parse(p.j), eligibleOn = addMonths(joined, months >= 0 ? months : 0);
                if (eligibleOn > today) return stop('tenure', `Bergabung ${fmt.format(joined)}. Masa kerjanya cukup pada ${fmt.format(eligibleOn)}, saldonya dibuat malam itu.`, 'Belum diberi');

                const days = picked.has(p.g) ? graded : regular;
                const which = picked.has(p.g) ? `jatah grading terpilih (${gName})` : `jatah karyawan (${gName}, tidak dicentang)`;
                if (p.h) {
                    ['active', 'status', 'tenure'].forEach(k => mark(k, 'pass', 'Lolos'));
                    mark('balance', 'fail', 'Sudah punya'); mark('days', 'skip', 'Tidak dicek');
                    out.innerHTML = `<strong>Sudah punya saldo {{ $year }}</strong>Saldo tahun ini tidak diubah. Pada 1 Januari {{ $nextYear }} ia mendapat ${num(days)} hari, ${which}.`;
                    return;
                }
                ['active', 'status', 'tenure', 'balance'].forEach(k => mark(k, 'pass', 'Lolos'));
                mark('days', 'pass', `${num(days)} hari`);
                out.innerHTML = `<strong>Diberi ${num(days)} hari malam ini</strong>Memakai ${which}. Saldo {{ $year }}-nya dibuat jam 23:10.`;
            }

            form.addEventListener('input', () => { render(); check(); });
            form.addEventListener('change', () => { render(); check(); });
            if (tryInput) { tryInput.addEventListener('input', check); tryInput.addEventListener('change', check); }
            render();
            check();
        })();
    </script>
@endpush
