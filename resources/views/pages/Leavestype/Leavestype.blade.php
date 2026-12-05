@extends('layouts.app')
@section('title', 'Jenis cuti')
@push('styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <style>
        /* Hallmark · shape: app screen · genre: modern-minimal · theme: brand · redesign: full
         * paper: oklch(98.4% 0.004 265) · accent: oklch(61% 0.17 276) · display: Nunito · body: Nunito
         * nav: kept (Stisla shell) · signature: each leave type shows its rules as sentences beside this year's balances and requests, so HR sees what a rule does before opening it · states: active, inactive, special, annual (automatic), empty
         * axes: light/rounded-sans/chromatic-indigo · posture: app · contrast: pass · v2.0.0 */
        /* Hallmark · pre-emit critique: P4 H4 E4 S4 R4 V4 · weakest: E, five yes/no rule columns; answered by one sentence list per type */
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

        /* ── Jenis cuti: tabel ── */
        .tl-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 170px), 1fr)); margin: 0; }
        .tl-stats > div { padding: var(--pr-space-md) var(--pr-space-lg); border-right: 1px solid var(--pr-rule); border-bottom: 1px solid var(--pr-rule); }
        .tl-stats > div.is-warn { background: var(--pr-warn-soft); }
        .tl-stats dt { font-size: var(--pr-text-sm); font-weight: 600; color: var(--pr-ink-2); }
        .tl-stats dd { margin: 2px 0 0; font-size: var(--pr-text-xl); font-weight: 800; font-variant-numeric: tabular-nums; color: var(--pr-ink); }
        .tl-stats dd small { font-size: var(--pr-text-sm); font-weight: 600; color: var(--pr-muted); }
        .tl-stats > div > span { display: block; font-size: var(--pr-text-xs); line-height: 1.45; color: var(--pr-ink-2); }
        .lt-tags { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 4px; }
        .lt-tag { display: inline-block; padding: 0 8px; border-radius: var(--pr-pill); background: var(--pr-paper-2); font-size: var(--pr-text-xs); font-weight: 700; color: var(--pr-ink-2); white-space: nowrap; }
        .lt-tag.is-accent { background: var(--pr-accent-soft); color: var(--pr-accent-deep); }
        .lt-rule-list { margin: 0; padding: 0; list-style: none; font-size: var(--pr-text-sm); line-height: 1.5; color: var(--pr-ink); }
        .lt-rule-list li + li { margin-top: 2px; }
        .lt-num { font-weight: 800; font-variant-numeric: tabular-nums; color: var(--pr-ink); }
        #types-table td { vertical-align: top; }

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
        /* Panduan: alur jenis cuti, biasa vs khusus, pertanyaan umum */
        .lg-how { display: grid; grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr); }
        .lg-how > * { min-width: 0; padding: var(--pr-space-md) var(--pr-space-lg) var(--pr-space-lg); }
        .lg-how > * + * { border-left: 1px solid var(--pr-rule); }
        .lg-how > .lg-flow { margin: 0; list-style: none; counter-reset: step; }
        .lg-step { position: relative; display: grid; grid-template-columns: 28px minmax(0, 1fr); column-gap: var(--pr-space-sm); padding-bottom: var(--pr-space-md); }
        .lg-step:last-child { padding-bottom: 0; }
        .lg-step::before { counter-increment: step; content: counter(step); display: grid; place-items: center; width: 28px; height: 28px; border-radius: 50%; background: var(--pr-accent-soft); color: var(--pr-accent-strong); font-size: var(--pr-text-sm); font-weight: 700; }
        .lg-step:not(:last-child)::after { content: ""; position: absolute; left: 13px; top: 32px; bottom: 4px; width: 2px; background: var(--pr-rule); }
        .lg-step h3 { margin: 3px 0 0; font-size: var(--pr-text-sm); font-weight: 700; color: var(--pr-ink); }
        .lg-step p, .lg-step ul { margin: 2px 0 0; font-size: var(--pr-text-xs); line-height: 1.55; color: var(--pr-ink-2); }
        .lg-step ul { padding-left: 1.1em; }
        .lg-step a, .lg-faq a { color: var(--pr-accent-strong); }
        .lg-step a:focus-visible, .lg-faq a:focus-visible { outline: 2px solid var(--pr-accent); outline-offset: 2px; }
        .lg-step li { line-height: 1.55; }
        .lg-step li + li { margin-top: 2px; }
        .lg-note { display: block; margin-top: 8px; padding: 8px 12px; font-size: var(--pr-text-xs); line-height: 1.55; border-radius: var(--pr-radius-sm); background: var(--pr-warn-soft); color: var(--pr-ink); }
        .lg-kinds h3 { margin: 0 0 var(--pr-space-xs); font-size: var(--pr-text-sm); font-weight: 700; color: var(--pr-ink); }
        .lg-kind { padding: var(--pr-space-sm) 0; border-top: 1px solid var(--pr-rule); }
        .lg-kind:first-of-type { border-top: 0; padding-top: 0; }
        .lg-kind dt { font-size: var(--pr-text-sm); font-weight: 700; color: var(--pr-ink); }
        .lg-kind dd { margin: 2px 0 0; font-size: var(--pr-text-xs); line-height: 1.55; color: var(--pr-ink-2); }
        .lg-faq details { border-top: 1px solid var(--pr-rule); }
        .lg-faq summary { padding: var(--pr-space-sm) var(--pr-space-lg); font-size: var(--pr-text-sm); font-weight: 700; color: var(--pr-ink); cursor: pointer; }
        .lg-faq summary:focus-visible { outline: 2px solid var(--pr-accent); outline-offset: -2px; }
        .lg-faq details > div { padding: 0 var(--pr-space-lg) var(--pr-space-md); font-size: var(--pr-text-sm); line-height: 1.6; color: var(--pr-ink-2); }
        .lt-tag.is-warn { background: var(--pr-warn-soft); color: var(--pr-ink); }
        @media (max-width: 64rem) { .lg-how { grid-template-columns: minmax(0, 1fr); } .lg-how > * + * { border-left: 0; border-top: 1px solid var(--pr-rule); } }
        @media (prefers-reduced-motion: reduce) { .lt-meter i, .lt-seg span { transition: none; } }
    </style>
@endpush

@section('main')
    @php
        $annualSetting = \App\Models\AnnualLeaveSetting::current();
        $annualNum = fn($v) => \App\Models\AnnualLeaveSetting::num($v);
    @endphp
    <div class="main-content pr">
        <section class="section">
            <header class="pr-head">
                <div>
                    <h1 class="pr-title">Jenis cuti</h1>
                    <p class="pr-lede">Master jenis cuti dan syaratnya. Dicek saat karyawan mengajukan cuti, dan menentukan tampilan tanggal cuti di roster.</p>
                </div>
                <div class="pr-actions">
                    <a href="{{ route('Leavestype.create') }}" class="pr-btn pr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> Tambah jenis cuti</a>
                </div>
            </header>

            <section class="pr-panel" aria-label="Ringkasan">
                <dl class="tl-stats">
                    <div><dt>Jenis cuti</dt><dd id="st-total">Memuat</dd><span id="st-total-sub">aktif</span></div>
                    <div><dt>Cuti khusus</dt><dd id="st-special">Memuat</dd><span>punya syarat gender, status, atau durasi</span></div>
                    <div><dt>Karyawan punya saldo {{ $year }}</dt><dd id="st-emp">Memuat</dd><span>untuk jenis cuti apa pun</span></div>
                    <div id="pending-box"><dt>Pengajuan menunggu</dt><dd id="st-pending">Memuat</dd><span>tahun {{ $year }}</span></div>
                </dl>
            </section>

            <section class="pr-panel" aria-labelledby="lg-h-how">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="lg-h-how">Cara kerja jenis cuti</h2>
                        <span class="pr-panel-sub">Karyawan hanya bisa mengajukan jenis cuti yang <strong>saldonya</strong> ia punya. Jadi setiap jenis cuti perlu dua hal: aturannya di halaman ini, dan saldonya untuk tiap karyawan.</span>
                    </div>
                </div>
                <div class="lg-how">
                    <ol class="lg-flow">
                        <li class="lg-step">
                            <div>
                                <h3>HR membuat jenis cuti</h3>
                                <p>Lewat <strong>Tambah jenis cuti</strong>: nama, jatah hari per tahun, dan syaratnya (gender, status menikah, status kepegawaian, durasi, lampiran).</p>
                            </div>
                        </li>
                        <li class="lg-step">
                            <div>
                                <h3>Saldo dibuat untuk karyawan yang berhak</h3>
                                <ul>
                                    <li><strong>Annual Leave</strong>: otomatis setiap malam jam 23:10, {{ $annualNum($annualSetting->regular_days) }} hari ({{ $annualNum($annualSetting->grading_days) }} untuk grading terpilih)@can('ManageAnnualLeaveSetting'), diatur di <a href="{{ route('annualleavesetting.index') }}">Pengaturan Annual Leave</a>@endcan.</li>
                                    <li><strong>Cuti khusus</strong>: dibuat oleh proses <code>leave:generate-special</code> dari jatah di form, untuk karyawan aktif yang memenuhi syarat dan sudah bekerja minimal 1 tahun.</li>
                                </ul>
                                <span class="lg-note">Proses cuti khusus belum terjadwal otomatis: setelah menambah atau mengubah cuti khusus, minta admin sistem menjalankannya. Cuti biasa selain Annual Leave tidak punya proses pembuat saldo.</span>
                            </div>
                        </li>
                        <li class="lg-step">
                            <div>
                                <h3>Karyawan mengajukan, sistem mengecek</h3>
                                <p>Karyawan harus Active dan jenis cutinya aktif. DW dan On Job Training ditolak kecuali statusnya dicentang di cuti khusus. Lalu syarat khusus, saldo yang cukup, dan tanggal yang tidak bentrok dengan cuti lain.</p>
                            </div>
                        </li>
                        <li class="lg-step">
                            <div>
                                <h3>Saldo dipotong saat diajukan</h3>
                                <p>Dipotong sejak status Pending. Tanggal merah tidak dihitung, kecuali cuti berdurasi tepat N hari (dihitung hari kalender). Kalau ditolak, saldonya dikembalikan.</p>
                            </div>
                        </li>
                        <li class="lg-step">
                            <div>
                                <h3>Atasan menyetujui, roster terisi</h3>
                                <p>Tanggal cuti tampil di roster sesuai pilihan <em>Tampil di roster sebagai</em> (bawaan: Leave).</p>
                            </div>
                        </li>
                    </ol>

                    <div class="lg-kinds">
                        <h3>Biasa atau khusus?</h3>
                        <dl>
                            <div class="lg-kind">
                                <dt>Biasa</dt>
                                <dd>Tanpa syarat apa pun selain saldo. Saat ini hanya Annual Leave yang mendapat saldo otomatis; jenis cuti biasa lain tidak bisa diajukan karena tidak ada yang membuat saldonya.</dd>
                            </div>
                            <div class="lg-kind">
                                <dt>Khusus</dt>
                                <dd>Centang <em>Cuti ini punya syarat</em> di form. Wajib mengisi jatah saldo. Contoh: Cuti Melahirkan (perempuan, tepat 90 hari, wajib lampiran), Cuti Menikah (maksimal 3 hari), Cuti Duka.</dd>
                            </div>
                            <div class="lg-kind">
                                <dt>Nonaktif</dt>
                                <dd>Jenis cuti tidak bisa diajukan lagi walau saldonya masih ada. Pakai ini daripada menghapus, supaya riwayat saldo dan pengajuan tetap utuh.</dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </section>

            <section class="pr-panel" aria-labelledby="lt-title">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="lt-title">Daftar jenis cuti</h2>
                        <span class="pr-panel-sub" id="lt-count">Memuat</span>
                    </div>
                    <div class="pr-search">
                        <i class="fas fa-search" aria-hidden="true"></i>
                        <label for="lt-search" class="sr-only">Cari jenis cuti</label>
                        <input type="search" id="lt-search" placeholder="Cari jenis cuti">
                    </div>
                </div>
                <div class="pr-table-wrap">
                    <table class="table" id="types-table">
                        <thead>
                            <tr>
                                <th>Jenis cuti</th>
                                <th>Syarat</th>
                                <th>Jatah</th>
                                <th>Saldo {{ $year }}</th>
                                <th>Pengajuan {{ $year }}</th>
                                <th class="text-right"><span class="sr-only">Aksi</span></th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </section>

            <section class="pr-panel lg-faq" aria-labelledby="lg-h-faq">
                <div class="pr-panel-head">
                    <div>
                        <h2 class="pr-panel-title" id="lg-h-faq">Pertanyaan umum</h2>
                        <span class="pr-panel-sub">Klik pertanyaan untuk membuka jawabannya.</span>
                    </div>
                </div>
                <details>
                    <summary>Saya sudah menambah jenis cuti, kenapa karyawan belum bisa memilihnya?</summary>
                    <div>Karena karyawan belum punya saldonya. Kolom <strong>Saldo {{ $year }}</strong> di tabel menunjukkan berapa karyawan yang sudah punya. Untuk cuti khusus, saldo dibuat setelah proses <code>leave:generate-special</code> dijalankan admin sistem. Cuti biasa selain Annual Leave tidak mendapat saldo, jadi jadikan cuti khusus kalau ingin bisa diajukan.</div>
                </details>
                <details>
                    <summary>Kalau syarat atau jatah diubah, apa yang terjadi pada saldo dan pengajuan lama?</summary>
                    <div>Pengajuan lama tidak berubah. Syarat baru dicek pada pengajuan berikutnya. Saldo yang sudah dibuat juga tetap; jatah baru hanya dipakai untuk saldo yang dibuat sesudahnya. Koreksi saldo satu karyawan di @can('ManageLeavesbalance')<a href="{{ route('pages.Leavesbalance') }}">Saldo cuti</a>@else menu Saldo cuti @endcan.</div>
                </details>
                <details>
                    <summary>Apa beda "tepat N hari" dan "maksimal N hari"?</summary>
                    <div><strong>Tepat N hari</strong>: karyawan hanya memilih tanggal mulai, tanggal selesai dihitung otomatis termasuk akhir pekan dan tanggal merah (cocok untuk cuti melahirkan). <strong>Maksimal N hari</strong>: karyawan memilih tanggal sendiri, tetapi satu pengajuan tidak boleh lebih dari N hari; tanggal merah tidak dihitung.</div>
                </details>
                <details>
                    <summary>Kenapa DW dan On Job Training tidak bisa mengajukan cuti?</summary>
                    <div>Keduanya tidak punya hak cuti secara bawaan. Kalau sebuah cuti khusus memang berlaku untuk mereka, centang DW atau On Job Training di bagian Status kepegawaian pada form cuti itu.</div>
                </details>
                <details>
                    <summary>Apakah "Cuti dibayar" memengaruhi payroll?</summary>
                    <div>Belum. Saat ini hanya penanda; payroll menghitung semua hari cuti di roster sebagai hari dibayar.</div>
                </details>
                <details>
                    <summary>Boleh menghapus jenis cuti?</summary>
                    <div>Tidak disarankan: saldo karyawan ikut terhapus. Nonaktifkan saja lewat tombol <strong>Ubah</strong>, hapus centang <em>Aktif</em>.</div>
                </details>
            </section>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    @include('partials.datatables-error', ['permission' => 'ManageLeavestype'])
    <script>
        $(function() {
            const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            const n = v => Number(v || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 });

            const table = $('#types-table').DataTable({
                processing: true, serverSide: true, autoWidth: false,
                dom: 'rt<"pr-dt-bottom"<"pr-dt-left"li>p>',
                pageLength: 25, ordering: false,
                language: {
                    processing: 'Memuat', lengthMenu: 'Tampilkan _MENU_', info: '_START_ sampai _END_ dari _TOTAL_', infoEmpty: 'Tidak ada data',
                    infoFiltered: '', zeroRecords: 'Tidak ada jenis cuti yang cocok.', emptyTable: 'Belum ada jenis cuti.',
                    paginate: { previous: 'Sebelumnya', next: 'Berikutnya' },
                },
                ajax: { url: '{{ route('leavestypes.leavestypes') }}' },
                columns: [
                    { data: 'name', render: (d, t, r) => `<span class="pr-cell-name">${esc(d)}</span><span class="lt-tags">`
                        + (r.is_active ? '' : '<span class="status-badge is-rejected">Nonaktif</span>')
                        + (r.is_special ? '<span class="lt-tag is-accent">Khusus</span>' : '<span class="lt-tag">Biasa</span>')
                        + (r.is_paid ? '' : '<span class="lt-tag">Tidak dibayar</span>')
                        + (r.is_annual ? '<span class="lt-tag">Dibagikan otomatis tiap tahun</span>' : '')
                        + (!r.is_annual && r.is_active && !r.employees ? `<span class="lt-tag is-warn">${r.is_special ? 'Belum bisa diajukan: saldo belum dibuat' : 'Belum bisa diajukan: cuti biasa tidak dapat saldo otomatis'}</span>` : '') + '</span>' },
                    { data: 'rules', render: d => d && d.length ? `<ul class="lt-rule-list">${d.map(x => `<li>${esc(x)}</li>`).join('')}</ul>` : '<span class="pr-muted">Tanpa syarat</span>' },
                    { data: 'default_balance', render: (d, t, r) => r.annual
                        ? `<span class="lt-num">${n(r.annual.regular)} hari</span><span class="pr-cell-sub">${n(r.annual.graded)} untuk ${n(r.annual.gradings)} grading terpilih${r.annual.setting_url ? `, <a href="${esc(r.annual.setting_url)}">atur</a>` : ''}</span>`
                        : (d === null ? '<span class="pr-muted">Tidak ada</span>' : `<span class="lt-num">${n(d)} hari</span><span class="pr-cell-sub">per tahun</span>`) },
                    { data: 'employees', render: (d, t, r) => d ? `<span class="lt-num">${n(d)} karyawan</span><span class="pr-cell-sub">sisa ${n(r.days_left)} hari</span>` : '<span class="pr-muted">Belum ada</span>' },
                    { data: 'req_approved', render: (d, t, r) => (d || r.req_pending)
                        ? `<span class="lt-num">${n(d)} disetujui</span><span class="pr-cell-sub">${n(r.req_approved_days)} hari${r.req_pending ? `, ${n(r.req_pending)} menunggu` : ''}</span>`
                        : '<span class="pr-muted">Belum ada</span>' },
                    { data: 'edit_url', className: 'text-right', render: (d, t, r) => `<a href="${esc(d)}" class="pr-btn pr-btn-sm" aria-label="Ubah ${esc(r.name)}">Ubah</a>` },
                ],
                drawCallback: function(settings) {
                    const j = settings.json; if (!j) return;
                    const s = j.stats || {};
                    $('#lt-count').text(`${n(j.recordsFiltered)} jenis cuti`);
                    $('#st-total').text(n(s.total)); $('#st-total-sub').text(`${n(s.active)} aktif`);
                    $('#st-special').text(n(s.special)); $('#st-emp').text(n(s.employees)); $('#st-pending').text(n(s.pending));
                    $('#pending-box').toggleClass('is-warn', s.pending > 0);
                },
            });
            let ts; $('#lt-search').on('input', function() { clearTimeout(ts); const v = this.value; ts = setTimeout(() => table.search(v).draw(), 300); });

            @if (session('success'))
                Swal.fire({ icon: 'success', title: 'Tersimpan', text: @json(session('success')) });
            @endif
            @if (session('error'))
                Swal.fire({ icon: 'error', title: 'Gagal', text: @json(session('error')) });
            @endif
        });
    </script>
@endpush
