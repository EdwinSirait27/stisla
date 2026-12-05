@extends('layouts.app')
@section('title', 'Saldo cuti ' . $emp->employee_name)
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <style>
        /* Hallmark · shape: app screen · genre: modern-minimal · theme: brand (shared pr-* tokens from Daftar cuti) · scope: app
         * signature: one person's leave read as a statement: why the annual allowance is that number (the same five checks the nightly job runs), then every movement of the balance down to what is left
         * states: no balance yet, not yet eligible, excluded status, corrected by HR, pending, rejected (refunded), other years · posture: app · contrast: shared tokens · v2.0.0 */
        /* Hallmark · pre-emit critique: P4 H4 E4 S4 R4 V4 · weakest: H, four panels of numbers; the steps panel answers "why" before the tables answer "where did it go" */
        /* Hallmark · waive 7b, 22, 24b: shared pr-* tokens and rules copied from Daftar cuti so this page matches it */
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

        /* ── Daftar cuti ── */
        .lv-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr));
            margin: 0;
        }

        .lv-stats > div {
            padding: var(--pr-space-md) var(--pr-space-lg);
            border-right: 1px solid var(--pr-rule);
        }

        .lv-stats > div:last-child { border-right: 0; }
        .lv-stats > div.is-warn { background: var(--pr-warn-soft); }

        .lv-stats dt {
            font-size: var(--pr-text-sm);
            font-weight: 600;
            color: var(--pr-ink-2);
        }

        .lv-stats dd {
            margin: 2px 0 0;
            font-size: var(--pr-text-2xl);
            font-weight: 800;
            font-variant-numeric: tabular-nums;
            color: var(--pr-ink);
        }

        .lv-stats dd small {
            font-size: var(--pr-text-sm);
            font-weight: 600;
            color: var(--pr-muted);
        }

        .lv-stats > div > span {
            display: block;
            font-size: var(--pr-text-xs);
            color: var(--pr-ink-2);
        }

        .lv-link {
            padding: 0;
            border: 0;
            background: none;
            font-family: var(--pr-font);
            font-size: var(--pr-text-xs);
            font-weight: 700;
            color: var(--pr-accent-strong);
            cursor: pointer;
        }

        .lv-link:hover { text-decoration: underline; }
        .lv-link:focus-visible { outline: 2px solid var(--pr-focus); outline-offset: 2px; }

        .lv-mine {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr));
        }

        .lv-mine-item {
            display: flex;
            flex-direction: column;
            gap: 4px;
            padding: var(--pr-space-md) var(--pr-space-lg);
            border-right: 1px solid var(--pr-rule);
        }

        .lv-mine-type {
            font-size: var(--pr-text-sm);
            font-weight: 700;
            color: var(--pr-ink-2);
        }

        .lv-mine-left {
            font-size: var(--pr-text-sm);
            color: var(--pr-ink-2);
        }

        .lv-mine-left strong {
            font-size: var(--pr-text-2xl);
            font-weight: 800;
            font-variant-numeric: tabular-nums;
            color: var(--pr-ink);
        }

        .lv-mine-sub {
            font-size: var(--pr-text-xs);
            color: var(--pr-muted);
        }

        .lv-meter {
            display: block;
            width: 100%;
            max-width: 140px;
            height: 6px;
            margin-top: 4px;
            border-radius: var(--pr-pill);
            background: var(--pr-paper-2);
            overflow: hidden;
        }

        .lv-meter.is-lg {
            max-width: none;
            height: 8px;
        }

        .lv-meter span {
            display: block;
            height: 100%;
            border-radius: var(--pr-pill);
            background: var(--pr-accent);
        }

        .lv-left {
            font-size: var(--pr-text-sm);
            color: var(--pr-ink-2);
            white-space: nowrap;
        }

        .lv-left strong {
            font-size: var(--pr-text-md);
            font-variant-numeric: tabular-nums;
            color: var(--pr-ink);
        }

        .lv-left.is-low strong { color: var(--pr-warn); }
        .lv-left.is-empty strong { color: var(--pr-error); }

        .lv-reason {
            display: block;
            font-size: var(--pr-text-sm);
            line-height: 1.45;
            color: var(--pr-ink);
            overflow-wrap: anywhere;
        }

        #bal-table td,
        #req-table td {
            vertical-align: top;
        }

        @media (max-width: 40rem) {
            .lv-stats > div,
            .lv-mine-item {
                border-right: 0;
                border-bottom: 1px solid var(--pr-rule);
                padding-left: var(--pr-space-md);
                padding-right: var(--pr-space-md);
            }
        }

        /* Saldo cuti per karyawan */
        .le-meta { margin: 4px 0 0; padding: 0; list-style: none; display: flex; flex-wrap: wrap; gap: 4px var(--pr-space-md); font-size: var(--pr-text-sm); color: var(--pr-ink-2); }
        .le-meta strong { color: var(--pr-ink); font-weight: 700; }
        .le-why { display: grid; grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr); }
        .le-why > * { min-width: 0; padding: var(--pr-space-md) var(--pr-space-lg) var(--pr-space-lg); }
        .le-why > * + * { border-left: 1px solid var(--pr-rule); }
        .le-why > .le-flow { margin: 0; list-style: none; counter-reset: step; }
        .le-step { position: relative; display: grid; grid-template-columns: 28px minmax(0, 1fr) auto; column-gap: var(--pr-space-sm); padding-bottom: var(--pr-space-md); }
        .le-step:last-child { padding-bottom: 0; }
        .le-step::before { counter-increment: step; content: counter(step); display: grid; place-items: center; width: 28px; height: 28px; border-radius: 50%; background: var(--pr-accent-soft); color: var(--pr-accent-strong); font-size: var(--pr-text-sm); font-weight: 700; }
        .le-step:not(:last-child)::after { content: ""; position: absolute; left: 13px; top: 32px; bottom: 4px; width: 2px; background: var(--pr-rule); }
        .le-step h3 { margin: 3px 0 0; font-size: var(--pr-text-sm); font-weight: 700; color: var(--pr-ink); }
        .le-step p { margin: 2px 0 0; font-size: var(--pr-text-xs); line-height: 1.55; color: var(--pr-ink-2); }
        .le-mark { align-self: start; margin-top: 3px; padding: 2px 8px; border-radius: var(--pr-radius-sm); font-size: var(--pr-text-xs); font-weight: 700; white-space: nowrap; }
        .le-mark.is-pass { background: var(--pr-success-soft); color: var(--pr-success); }
        .le-mark.is-fail { background: var(--pr-warn-soft); color: var(--pr-warn); }
        .le-mark.is-skip { color: var(--pr-muted); }
        .le-mark.is-info { background: var(--pr-paper-2); color: var(--pr-ink-2); }
        .le-next dt { font-size: var(--pr-text-xs); font-weight: 600; color: var(--pr-muted); }
        .le-next dd { margin: 2px 0 var(--pr-space-md); font-size: var(--pr-text-lg); font-weight: 800; color: var(--pr-ink); }
        .le-next dd small { display: block; font-size: var(--pr-text-xs); font-weight: 400; line-height: 1.5; color: var(--pr-ink-2); }
        .le-note { margin: 0 0 var(--pr-space-md); padding: var(--pr-space-sm) var(--pr-space-md); border-radius: var(--pr-radius-sm); background: var(--pr-warn-soft); font-size: var(--pr-text-xs); line-height: 1.55; color: var(--pr-ink); }
        .le-table { width: 100%; border-collapse: collapse; font-size: var(--pr-text-sm); }
        .le-table th { text-align: left; font-weight: 600; color: var(--pr-muted); padding: var(--pr-space-sm) var(--pr-space-md); border-bottom: 1px solid var(--pr-rule); white-space: nowrap; }
        .le-table td { padding: var(--pr-space-sm) var(--pr-space-md); border-bottom: 1px solid var(--pr-rule); vertical-align: top; color: var(--pr-ink); }
        .le-table tr:last-child td { border-bottom: 0; }
        .le-table .is-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .le-plus { color: var(--pr-success); font-weight: 700; }
        .le-minus { color: var(--pr-ink); font-weight: 700; }
        .le-ledger + .le-ledger { border-top: 1px solid var(--pr-rule); }
        .le-ledger h3 { margin: 0; padding: var(--pr-space-md) var(--pr-space-lg) var(--pr-space-xs); font-size: var(--pr-text-sm); font-weight: 700; color: var(--pr-ink); }
        .le-ledger tfoot td { font-weight: 800; border-top: 1px solid var(--pr-rule); border-bottom: 0; }
        .le-years { display: flex; flex-wrap: wrap; gap: var(--pr-space-xs); }
        .le-help { margin: 0; padding: var(--pr-space-md) var(--pr-space-lg) var(--pr-space-lg) calc(var(--pr-space-lg) + 1em); font-size: var(--pr-text-sm); line-height: 1.6; color: var(--pr-ink-2); }
        .le-help li { line-height: 1.6; }
        .le-help li + li { margin-top: 4px; }
        .le-sub { display: block; font-size: var(--pr-text-xs); color: var(--pr-muted); }
        .le-sep { height: var(--pr-space-lg); }
        @media (max-width: 64rem) { .le-why { grid-template-columns: minmax(0, 1fr); } .le-why > * + * { border-left: 0; border-top: 1px solid var(--pr-rule); } }
        @media (max-width: 40rem) { .le-table th, .le-table td { padding: var(--pr-space-xs) var(--pr-space-sm); } .le-hide-sm { display: none; } }
    </style>
@endpush

@section('main')
    @php
        $n = fn($v) => rtrim(rtrim(number_format((float) $v, 1, ',', '.'), '0'), ',');
        $d = fn($v) => $v ? \Carbon\Carbon::parse($v)->locale('id')->translatedFormat('j M Y') : '-';
        $annualRow = $rows->firstWhere('is_annual', true);
        $statusCls = ['Approved' => 'is-approved', 'Pending' => 'is-pending', 'Rejected' => 'is-rejected'];
        $statusLbl = ['Approved' => 'Disetujui', 'Pending' => 'Menunggu', 'Rejected' => 'Ditolak'];
        $rawJoin = $emp->getRawOriginal('join_date');
        $store = $emp->primaryStore->first()?->name;
        $dept = $emp->primaryDepartment->first()?->department_name;
        $atasan = $emp->atasanList->pluck('employee_name')->implode(', ');
        $markLbl = ['pass' => 'Lolos', 'fail' => 'Berhenti', 'skip' => 'Tidak dicek', 'info' => ''];
    @endphp
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <nav aria-label="Breadcrumb">
                        <ol class="pr-crumbs">
                            @canany(['leave.list.view', 'leave.list.view.manager', 'leave.list.view.human'])
                                <li><a href="{{ route('leave.list.index', ['year' => $year]) }}">Daftar cuti</a></li>
                            @endcanany
                            <li aria-current="page">{{ $emp->employee_name }}</li>
                        </ol>
                    </nav>
                    <h1 class="pr-title">Saldo cuti {{ $isSelf ? 'saya' : $emp->employee_name }}</h1>
                    <ul class="le-meta">
                        @if ($emp->employee_pengenal)<li>NIK <strong>{{ $emp->employee_pengenal }}</strong></li>@endif
                        <li>Status <strong>{{ $emp->status }}{{ $emp->status_employee ? ', ' . $emp->status_employee : '' }}</strong></li>
                        <li>Grading <strong>{{ $emp->grading?->grading_name ?? 'belum ada' }}</strong></li>
                        <li>Bergabung <strong>{{ $rawJoin ? $d($rawJoin) : 'belum diisi' }}</strong></li>
                        @if ($store || $dept)<li>{{ collect([$store, $dept])->filter()->implode(', ') }}</li>@endif
                        @if ($atasan)<li>Atasan <strong>{{ $atasan }}</strong></li>@endif
                    </ul>
                </div>
                <form method="GET" class="pr-actions">
                    <label for="le-year" class="sr-only">Tahun</label>
                    <select id="le-year" name="year" class="emp-select" onchange="this.form.submit()">
                        @foreach ($years as $y)<option value="{{ $y }}" @selected($y == $year)>Tahun {{ $y }}</option>@endforeach
                    </select>
                    <noscript><button class="pr-btn pr-btn-sm">Tampilkan</button></noscript>
                </form>
            </header>

            {{-- Ringkasan Annual Leave --}}
            <section class="pr-panel" aria-label="Annual Leave {{ $year }}">
                @if ($annualRow)
                    <dl class="lv-stats">
                        <div><dt>Hak Annual Leave {{ $year }}</dt><dd>{{ $n($annualRow['entitled']) }} <small>hari</small></dd><span>sisa + menunggu + disetujui</span></div>
                        <div><dt>Sudah dipakai</dt><dd>{{ $n($annualRow['approved']) }} <small>hari</small></dd><span>pengajuan disetujui</span></div>
                        <div class="{{ $annualRow['pending'] ? 'is-warn' : '' }}"><dt>Menunggu approval</dt><dd>{{ $n($annualRow['pending']) }} <small>hari</small></dd><span>sudah dipotong dari saldo</span></div>
                        <div><dt>Sisa</dt><dd>{{ $n($annualRow['left']) }} <small>hari</small></dd>
                            <span class="lv-meter is-lg" aria-hidden="true"><span style="width: {{ $annualRow['entitled'] > 0 ? max(0, min(100, round($annualRow['left'] / $annualRow['entitled'] * 100))) : 0 }}%"></span></span>
                        </div>
                    </dl>
                @else
                    <p class="pr-empty-note">Belum ada saldo Annual Leave {{ $year }}. Lihat langkah di bawah untuk tahu sebabnya dan kapan saldonya dibuat.</p>
                @endif
            </section>

            {{-- Kenapa sebanyak ini --}}
            <section class="pr-panel" aria-labelledby="le-h-why">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="le-h-why">Kenapa Annual Leave-nya {{ $annualRow ? $n($annualRow['start']) . ' hari' : 'belum ada' }}</h2>
                        <span class="pr-panel-sub">Langkah yang sama dengan yang dicek sistem setiap malam jam 23:10, memakai pengaturan yang berlaku sekarang.</span>
                    </div>
                </div>
                <div class="le-why">
                    <ol class="le-flow">
                        @foreach ($annual['steps'] as $s)
                            <li class="le-step">
                                <div><h3>{{ $s['q'] }}</h3><p>{{ $s['a'] }}</p></div>
                                @if ($markLbl[$s['state']])<span class="le-mark is-{{ $s['state'] }}">{{ $markLbl[$s['state']] }}</span>@endif
                            </li>
                        @endforeach
                    </ol>
                    <div>
                        @if ($annualRow && collect($annual['steps'])->contains('state', 'fail'))
                            <p class="le-note">Karyawan ini punya saldo {{ $year }}, padahal menurut aturan sekarang tidak berhak. Saldonya dibuat sebelum aturan berubah atau ditambahkan manual. Saldo yang sudah ada tidak dihapus otomatis{{ $canEdit ? '; ubah lewat tombol Koreksi di bawah kalau memang tidak berhak' : '' }}.</p>
                        @elseif ($annual['mismatch'] !== null)
                            <p class="le-note">Saldo {{ $year }} dibuat {{ $n($annual['mismatch']) }} hari, sedangkan pengaturan sekarang memberi {{ $n($annual['days']) }} hari. Biasanya karena saldo dibuat sebelum pengaturan atau grading diubah. Saldo yang sudah ada tidak ikut berubah{{ $canEdit ? '; koreksi lewat tombol Koreksi di bawah kalau perlu' : '' }}.</p>
                        @endif
                        <dl class="le-next">
                            <dt>Saldo Annual Leave berikutnya</dt>
                            @if ($annual['next'])
                                <dd>{{ $n($annual['next']['days']) }} hari, tahun {{ $annual['next']['year'] }}<small>Dibuat malam {{ $annual['next']['date']->locale('id')->translatedFormat('j F Y') }}, kalau data karyawan dan pengaturan tidak berubah.</small></dd>
                            @else
                                <dd>Tidak dijadwalkan<small>Karyawan ini tidak memenuhi syarat menurut langkah di samping.</small></dd>
                            @endif
                        </dl>
                        @can('ManageAnnualLeaveSetting')
                            <a href="{{ route('annualleavesetting.index') }}" class="pr-btn pr-btn-sm">Pengaturan Annual Leave</a>
                        @endcan
                    </div>
                </div>
            </section>

            {{-- Semua saldo tahun ini --}}
            <section class="pr-panel" aria-labelledby="le-h-all">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="le-h-all">Semua saldo {{ $year }}</h2>
                        <span class="pr-panel-sub">Satu baris per jenis cuti. Hak = sisa + menunggu + disetujui.</span>
                    </div>
                </div>
                @if ($rows->isEmpty())
                    <p class="pr-empty-note">Tidak ada saldo cuti di {{ $year }}.</p>
                @else
                    <div class="pr-table-wrap">
                        <table class="le-table">
                            <thead><tr><th>Jenis cuti</th><th class="is-num">Hak</th><th class="is-num">Dipakai</th><th class="is-num">Menunggu</th><th class="is-num">Sisa</th><th class="le-hide-sm">Dibuat</th>@if ($canEdit)<th><span class="sr-only">Aksi</span></th>@endif</tr></thead>
                            <tbody>
                                @foreach ($rows as $r)
                                    <tr>
                                        <td>{{ $r['type'] }}<span class="le-sub">{{ $r['is_annual'] ? 'Otomatis tiap tahun' : ($r['special'] ? 'Cuti khusus' : 'Cuti biasa') }}{{ $r['active'] ? '' : ', nonaktif' }}{{ $r['corrected'] ? ', pernah dikoreksi' : '' }}</span></td>
                                        <td class="is-num">{{ $n($r['entitled']) }}</td>
                                        <td class="is-num">{{ $n($r['approved']) }}</td>
                                        <td class="is-num">{{ $r['pending'] ? $n($r['pending']) : '0' }}</td>
                                        <td class="is-num"><strong>{{ $n($r['left']) }}</strong></td>
                                        <td class="le-hide-sm">{{ $d($r['created']) }}</td>
                                        @if ($canEdit)<td class="text-right">@if ($r['edit_url'])<a href="{{ $r['edit_url'] }}" class="pr-btn pr-btn-sm" aria-label="Koreksi saldo {{ $r['type'] }}">Koreksi</a>@endif</td>@endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            {{-- Mutasi saldo --}}
            @if ($rows->isNotEmpty())
                <section class="pr-panel" aria-labelledby="le-h-ledger">
                    <div class="pr-panel-head">
                        <div>
                            <h2 class="pr-panel-title" id="le-h-ledger">Mutasi saldo {{ $year }}</h2>
                            <span class="pr-panel-sub">Dari saldo dibuat sampai sisa sekarang. Saldo dipotong saat cuti diajukan dan dikembalikan kalau ditolak.</span>
                        </div>
                    </div>
                    @foreach ($rows as $r)
                        <div class="le-ledger">
                            <h3>{{ $r['type'] }}</h3>
                            <div class="pr-table-wrap">
                                <table class="le-table">
                                    <thead><tr><th>Tanggal</th><th>Keterangan</th><th class="is-num">Perubahan</th><th class="is-num">Saldo</th></tr></thead>
                                    <tbody>
                                        @foreach ($r['events'] as $e)
                                            <tr>
                                                <td>{{ $d($e['at']) }}</td>
                                                <td>{{ $e['text'] }}</td>
                                                <td class="is-num {{ $e['delta'] > 0 ? 'le-plus' : 'le-minus' }}">{{ $e['delta'] > 0 ? '+' : ($e['delta'] < 0 ? '−' : '') }}{{ $n(abs($e['delta'])) }}</td>
                                                <td class="is-num">{{ $n($e['after']) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot><tr><td colspan="3">Sisa sekarang</td><td class="is-num">{{ $n($r['left']) }} hari</td></tr></tfoot>
                                </table>
                            </div>
                        </div>
                    @endforeach
                </section>
            @endif

            {{-- Pengajuan --}}
            <section class="pr-panel" aria-labelledby="le-h-req">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="le-h-req">Pengajuan cuti {{ $year }}</h2>
                        <span class="pr-panel-sub">{{ $requests->count() }} pengajuan, terbaru di atas.</span>
                    </div>
                </div>
                @if ($requests->isEmpty())
                    <p class="pr-empty-note">Belum ada pengajuan cuti di {{ $year }}.</p>
                @else
                    <div class="pr-table-wrap">
                        <table class="le-table">
                            <thead><tr><th>Tanggal cuti</th><th>Jenis</th><th class="is-num">Hari</th><th>Status</th><th class="le-hide-sm">Alasan</th></tr></thead>
                            <tbody>
                                @foreach ($requests as $q)
                                    <tr>
                                        <td>{{ $d($q->start_date) }}@unless (\Carbon\Carbon::parse($q->start_date)->isSameDay(\Carbon\Carbon::parse($q->end_date))) sampai {{ $d($q->end_date) }}@endunless<span class="le-sub">Diajukan {{ $d($q->created_at) }}</span></td>
                                        <td>{{ $typeOf[$q->leave_balance_id] ?? '-' }}</td>
                                        <td class="is-num">{{ $n($q->total_days) }}</td>
                                        <td><span class="status-badge {{ $statusCls[$q->status] ?? 'is-draft' }}">{{ $statusLbl[$q->status] ?? $q->status }}</span>@if ($q->approver)<span class="le-sub">oleh {{ $q->approver->employee_name }}</span>@endif</td>
                                        <td class="le-hide-sm">{{ \Illuminate\Support\Str::limit($q->employee_reason ?? '-', 120) }}@if ($q->approver_reason)<span class="le-sub">Atasan: {{ \Illuminate\Support\Str::limit($q->approver_reason, 100) }}</span>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            {{-- Cara membaca --}}
            <section class="pr-panel" aria-labelledby="le-h-help">
                <div class="pr-panel-head"><div><h2 class="pr-panel-title" id="le-h-help">Cara membaca halaman ini</h2></div></div>
                <ul class="le-help">
                    <li><strong>Hak</strong> adalah saldo yang diberikan (termasuk koreksi HR). <strong>Sisa</strong> adalah yang masih bisa diajukan.</li>
                    <li>Saldo dipotong saat cuti <strong>diajukan</strong>, bukan saat disetujui. Jadi yang masih menunggu approval sudah tidak ada di sisa; kalau ditolak, harinya kembali.</li>
                    <li>Tanggal merah di tengah cuti tidak memotong saldo, kecuali cuti berdurasi tepat N hari (mis. cuti melahirkan).</li>
                    <li>Setiap tahun punya saldo sendiri; sisa tahun lalu tidak ditambahkan. Pilih tahun di kanan atas untuk melihat tahun lain.</li>
                    <li>Koreksi saldo oleh HR tercatat di mutasi mulai Desember 2026. Koreksi sebelum itu sudah termasuk di angka "Saldo dibuat".</li>
                </ul>
            </section>
        </section>
    </div>
@endsection
