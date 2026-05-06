<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../inc/page-shell.php';

function portal_icon_svg(string $name, string $class = 'icon'): string
{
    static $icons = [
        'shield'      => '<path d="M12 2l9 4v6c0 6-4 10-9 10S3 18 3 12V6z"></path><path d="m9.5 12.5 2.5 2.5 4-5"></path>',
        'dashboard'   => '<rect x="3" y="3" width="8" height="8" rx="1.5"></rect><rect x="13" y="3" width="8" height="5" rx="1.5"></rect><rect x="13" y="10" width="8" height="11" rx="1.5"></rect><rect x="3" y="13" width="8" height="8" rx="1.5"></rect>',
        'filter'      => '<polygon points="22 3 2 3 10 12.46 10 21 14 23 14 12.46 22 3"></polygon>',
        'support'     => '<path d="M18 20a4 4 0 0 0 4-4v-1a6 6 0 1 0-12 0v1a4 4 0 0 0 4 4"></path><path d="M12 5a6 6 0 0 1 12 0"></path><path d="M12 10h2"></path><path d="M22 10h-2"></path>',
        'users'       => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path>',
        'cloud'       => '<path d="M7.5 18a4.5 4.5 0 010-9 5.5 5.5 0 0110.1-1.9A4 4 0 0120 10a4 4 0 01-.5 8H7.5z"></path>',
        'activity'    => '<path d="M4 19h16"></path><path d="M6 15l4-9 4 6 4-3"></path>',
        'quota'       => '<path d="M21 15a9 9 0 10-18 0"></path><path d="M12 12l3-3"></path><path d="M7.5 16a5.5 5.5 0 019 0"></path>',
        'domain'      => '<circle cx="12" cy="12" r="9"></circle><path d="M3 12h18"></path><path d="M12 3a15 15 0 010 18"></path><path d="M12 3a15 15 0 000 18"></path>',
        'file-text'   => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><line x1="10" y1="9" x2="8" y2="9"></line>',
        'mail'        => '<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22 6 12 13 2 6"></polyline>',
        'inbox'       => '<path d="M22 12h-6l-2 3h-4l-2-3H2"></path><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"></path>',
        'download'    => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line>',
        'edit'        => '<path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>',
        'alias'       => '<path d="M10 14a5 5 0 0 1 0-7l1.5-1.5a5 5 0 0 1 7 7L17 14"></path><path d="M14 10a5 5 0 0 1 0 7L12.5 18.5a5 5 0 0 1-7-7L7 10"></path>',
        'forward'     => '<polyline points="15 17 20 12 15 7"></polyline><path d="M4 18v-2a4 4 0 0 1 4-4h12"></path>',
        'login'       => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path><polyline points="10 17 15 12 10 7"></polyline><line x1="15" y1="12" x2="3" y2="12"></line>',
        'password'    => '<circle cx="8.5" cy="15.5" r="1.5"></circle><path d="M10 15.5h9"></path><path d="M17 15.5v2"></path><path d="M20 15.5v2"></path><rect x="2" y="10" width="12" height="11" rx="5.5"></rect>',
        'trash'       => '<polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"></path><path d="M10 11v6"></path><path d="M14 11v6"></path><path d="M15 6V4a2 2 0 0 0-2-2h-2a2 2 0 0 0-2 2v2"></path>',
        'ticket'      => '<path d="M3 9V5a2 2 0 0 1 2-2h4"></path><path d="M21 9V5a2 2 0 0 0-2-2h-4"></path><path d="M3 15v4a2 2 0 0 0 2 2h4"></path><path d="M21 15v4a2 2 0 0 1-2 2h-4"></path><line x1="7" y1="9" x2="7" y2="9"></line><line x1="7" y1="15" x2="7" y2="15"></line><line x1="17" y1="9" x2="17" y2="9"></line><line x1="17" y1="15" x2="17" y2="15"></line>',
        'business'    => '<path d="M4 22h16"></path><path d="M5 22V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v17"></path><path d="M9 10h6"></path><path d="M12 13v7"></path>',
        'folder'      => '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path>',
        'mail-lock'   => '<rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="M3 7l9 6 9-6"></path><path d="M15 12v-2a3 3 0 0 1 6 0v2"></path><path d="M15 12h6v4a2 2 0 0 1-2 2h-2a2 2 0 0 1-2-2z"></path>',
        'user-plus'   => '<path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="8.5" cy="7" r="4"></circle><line x1="20" y1="8" x2="20" y2="14"></line><line x1="23" y1="11" x2="17" y2="11"></line>',
        'save'        => '<path d="M21 19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline>',
        'refresh-cw'  => '<polyline points="23 4 23 10 17 10"></polyline><polyline points="1 20 1 14 7 14"></polyline><path d="M3.51 9a9 9 0 0 1 14.13-3.36L23 10"></path><path d="M20.49 15a9 9 0 0 1-14.13 3.36L1 14"></path>',
        'unlock'      => '<rect x="3" y="11" width="18" height="11" rx="2"></rect><path d="M7 11V7a5 5 0 0 1 9.9-1"></path><circle cx="12" cy="16" r="2"></circle>',
        'check-shield'=> '<path d="M12 2l9 4v5c0 5-4 9-9 9s-9-4-9-9V6z"></path><path d="m9 12 2 2 4-4"></path>',
        'arrow-left'  => '<line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline>',
        'send'        => '<path d="M22 2 11 13"></path><path d="m22 2-7 20-4-9-9-4Z"></path>',
        'list'        => '<line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><circle cx="4" cy="6" r="1"></circle><circle cx="4" cy="12" r="1"></circle><circle cx="4" cy="18" r="1"></circle>',
        'sync'        => '<path d="M21 2v6h-6"></path><path d="M3 22v-6h6"></path><path d="M20 8a8 8 0 0 0-13.66-3.66L3 7"></path><path d="M4 16a8 8 0 0 0 13.66 3.66L21 17"></path>',
        'upload'      => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line>',
        'file'        => '<path d="M4 2h10l6 6v14a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2z"></path><polyline points="14 2 14 8 20 8"></polyline>',
        'x-circle'    => '<circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line>',
        'check'       => '<polyline points="20 6 9 17 4 12"></polyline>',
        'clock'       => '<circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline>',
        'vacation'    => '<path d="M22 16.92V19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h3.08"></path><path d="M22 8V5a2 2 0 0 0-2-2h-3"></path><path d="M2 7l10 6 10-6"></path><circle cx="17" cy="7" r="3"></circle><path d="M17 5v2l1.5 1.5"></path>',
    ];

    if (!isset($icons[$name])) {
        $name = 'dashboard';
    }

    $classAttr = htmlspecialchars($class, ENT_QUOTES, 'UTF-8');

    return '<svg class="' . $classAttr . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $icons[$name] . '</svg>';
}

function admin_portal_layout_start(
    string $pageTitle,
    string $brandTitle,
    string $brandSubtitle = '',
    array $navActions = [],
    string $extraHead = '',
    string $bodyClass = '',
    string $brandIcon = 'shield',
    string $footerText = '',
    array $extraStylesheets = []
): void {
    global $portalLayoutFooterText;

    $safeTitle = htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8');
    $safeBodyClass = $bodyClass !== '' ? ' class="' . htmlspecialchars($bodyClass, ENT_QUOTES, 'UTF-8') . '"' : '';
    $safeBrandSubtitle = $brandSubtitle !== '' ? '<small>' . htmlspecialchars($brandSubtitle, ENT_QUOTES, 'UTF-8') . '</small>' : '';

    $portalLayoutFooterText = trim($footerText) !== ''
        ? trim($footerText)
        : 'helsystem IT Support · Interner Administrationsbereich.';
    $sharedFontHead = helsystem_render_shared_font_head(true);

    $escapedBrandTitle = htmlspecialchars($brandTitle, ENT_QUOTES, 'UTF-8');
    $brandTitleMarkup = '';
    if ($escapedBrandTitle !== '') {
        $processedTitle = $escapedBrandTitle;
        if (stripos($brandTitle, 'helsystem') !== false) {
            $processedTitle = preg_replace_callback(
                '/hel(system)/i',
                static function (array $matches): string {
                    $full = $matches[0];
                    $helPart = substr($full, 0, 3);
                    $systemPart = substr($full, 3);

                    return '<span class="brand-word-hel">' . $helPart . '</span><span class="brand-word-system">' . $systemPart . '</span>';
                },
                $processedTitle,
                1
            );
        }

        $brandTitleMarkup = '<span class="brand-title-text">' . $processedTitle . '</span>';
    }

    $baseStyles = <<<'CSS'
        .wrap {
            width: var(--portal-wrap);
            margin: 0 auto;
            position: relative;
            z-index: 1;
        }

        .topbar {
            padding: 28px 0 16px;
            position: relative;
            z-index: 5;
        }

        .portal-navbar {
            padding: 18px 22px;
            display: grid;
            grid-template-columns: auto minmax(0, 1fr);
            align-items: center;
            gap: 18px;
        }

        .nav-brand {
            display: inline-flex;
            align-items: center;
            gap: 16px;
            color: #f8fafc;
            letter-spacing: 0.03em;
        }

        .brand-icon {
            width: 2.6rem;
            height: 2.6rem;
            color: #38bdf8;
        }

        .brand-label {
            display: flex;
            flex-direction: column;
            line-height: 1.05;
        }

        .brand-title-text {
            display: inline-flex;
            align-items: baseline;
            gap: 0.35rem;
            font-family: 'Ubuntu', sans-serif;
            font-size: clamp(1.9rem, 3vw, 2.6rem);
            font-weight: 400;
            letter-spacing: 0.05em;
        }

        .brand-title-text .brand-word-hel {
            font-weight: 300;
        }

        .brand-title-text .brand-word-system {
            color: #7dd3fc;
            font-weight: 500;
        }

        .brand-label small {
            margin-top: 6px;
            font-size: 0.78rem;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: rgba(148, 163, 184, 0.85);
        }

        .nav-actions {
            min-width: 0;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            min-height: 44px;
            padding: 11px 16px;
            text-decoration: none;
            text-transform: uppercase;
            letter-spacing: .08em;
            font-size: .8rem;
            color: var(--portal-muted);
            background: rgba(255,255,255,.015);
            border: 1px solid rgba(255,255,255,.05);
            transition: color .18s ease, border-color .18s ease, background .18s ease, transform .18s ease, box-shadow .18s ease;
        }

        .btn-link:hover,
        .btn-link:focus-visible {
            color: var(--portal-text);
            border-color: rgba(255, 196, 0, 0.22);
            background: rgba(255, 183, 3, 0.06);
            transform: translateY(-1px);
            box-shadow: 0 12px 22px rgba(255, 123, 0, 0.16);
        }

        .wrapper {
            margin: 12px auto 36px;
            display: flex;
            flex-direction: column;
            gap: 24px;
            padding-bottom: 36px;
        }

        .panel {
            background: rgba(15, 23, 42, 0.9);
            border-radius: 22px;
            border: 1px solid rgba(148, 163, 184, 0.16);
            box-shadow: 0 32px 70px rgba(2, 6, 23, 0.45);
            padding: 32px;
            backdrop-filter: blur(16px);
        }

        .panel.panel--flat {
            background: transparent;
            border: none;
            box-shadow: none;
            padding: 0;
        }

        .panel-header {
            display: flex;
            flex-direction: column;
            gap: 12px;
            margin-bottom: 24px;
        }

        .panel-header h1,
        .panel-header h2 {
            margin: 0;
            display: inline-flex;
            align-items: center;
            gap: 12px;
        }

        .panel-header h1 {
            font-size: clamp(1.6rem, 2.4vw, 2rem);
        }

        .panel-header h2 {
            font-size: clamp(1.2rem, 2vw, 1.6rem);
        }

        .panel-header p {
            margin: 0;
            color: rgba(148, 163, 184, 0.85);
            max-width: 60ch;
        }

        .heading-icon {
            width: 1.6rem;
            height: 1.6rem;
            color: #38bdf8;
        }

        .panel-header__title {
            display: inline-flex;
            align-items: center;
            gap: 12px;
            margin: 0 0 18px;
        }

        .panel-header__title .heading-icon {
            width: 1.8rem;
            height: 1.8rem;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 18px;
        }

        .summary-card {
            position: relative;
            padding: 24px;
            border-radius: 18px;
            background: rgba(30, 41, 59, 0.82);
            border: 1px solid rgba(148, 163, 184, 0.18);
            display: flex;
            flex-direction: column;
            gap: 10px;
            transition: transform 0.2s ease, border-color 0.2s ease;
            color: inherit;
            text-decoration: none;
            overflow: hidden;
        }

        .summary-card:hover {
            transform: translateY(-4px);
            border-color: rgba(56, 189, 248, 0.35);
        }

        .summary-card .label {
            font-size: 0.85rem;
            color: rgba(148, 163, 184, 0.75);
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .summary-card .value {
            font-size: 1.6rem;
            font-weight: 600;
        }

        .summary-card .trend {
            color: rgba(148, 163, 184, 0.85);
            font-size: 0.9rem;
        }

        .summary-card .card-header {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
        }

        .summary-card .card-icon {
            width: 1.4rem;
            height: 1.4rem;
            color: #38bdf8;
        }

        .filter-grid {
            display: grid;
            gap: 18px;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            align-items: end;
        }

        .filter-grid label {
            display: block;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: rgba(148, 163, 184, 0.75);
            margin-bottom: 6px;
        }

        .filter-grid input,
        .filter-grid select {
            width: 100%;
            padding: 12px 14px;
            border-radius: 12px;
            border: 1px solid rgba(148, 163, 184, 0.22);
            background: rgba(15, 23, 42, 0.55);
            color: #e2e8f0;
        }

        .filter-grid input:focus,
        .filter-grid select:focus {
            border-color: rgba(56, 189, 248, 0.65);
            outline: none;
        }

        .ticket-form {
            display: grid;
            gap: 24px;
        }

        .ticket-form-grid {
            display: grid;
            gap: 18px;
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .ticket-form-grid .field-full {
            grid-column: 1 / -1;
        }

        .ticket-form label {
            display: block;
            font-size: 0.82rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: rgba(148, 163, 184, 0.75);
            margin-bottom: 6px;
        }

        .ticket-form input,
        .ticket-form select,
        .ticket-form textarea {
            width: 100%;
            padding: 12px 14px;
            border-radius: 12px;
            border: 1px solid rgba(148, 163, 184, 0.22);
            background: rgba(15, 23, 42, 0.55);
            color: #e2e8f0;
        }

        .ticket-form textarea {
            resize: vertical;
            min-height: 180px;
        }

        .ticket-form input:focus,
        .ticket-form select:focus,
        .ticket-form textarea:focus {
            border-color: rgba(56, 189, 248, 0.65);
            outline: none;
        }

        .ticket-form datalist option {
            color: #0f172a;
        }

        .filter-actions {
            display: flex;
            gap: 12px;
        }

        .portal-subnav {
            width: var(--portal-wrap);
            margin: 0 auto;
            overflow-x: auto;
            padding-bottom: 4px;
        }

        .admin-menu-bar {
            display: inline-flex;
            flex-wrap: nowrap;
            gap: 8px;
            padding: 8px;
            background: rgba(15, 23, 42, 0.72);
            border: 1px solid rgba(148, 163, 184, 0.22);
            border-radius: 18px;
            backdrop-filter: blur(14px);
            width: max-content;
            min-width: 100%;
        }

        .material-symbols-outlined {
            font-family: 'Material Symbols Outlined';
            font-weight: normal;
            font-style: normal;
            font-size: 1.35rem;
            line-height: 1;
            letter-spacing: normal;
            text-transform: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            -webkit-font-smoothing: antialiased;
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
        }

        .admin-menu-item {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 16px;
            border-radius: 12px;
            color: rgba(226, 232, 240, 0.88);
            text-decoration: none;
            font-weight: 500;
            transition: background 0.2s ease, color 0.2s ease, transform 0.2s ease;
        }

        .admin-menu-item:hover {
            background: rgba(56, 189, 248, 0.18);
            color: #f8fafc;
            transform: translateY(-1px);
        }

        .admin-menu-item.logout {
            background: rgba(248, 113, 113, 0.12);
            color: #fecaca;
        }

        .admin-menu-item.logout:hover {
            background: rgba(248, 113, 113, 0.24);
            color: #fee2e2;
            transform: translateY(-1px);
        }

        .admin-menu-item--locked {
            opacity: 0.45;
            pointer-events: none;
        }

        .admin-menu-item.is-active {
            background: rgba(56, 189, 248, 0.22);
            color: #f8fafc;
            cursor: default;
        }

        .portal-table-wrapper {
            overflow-x: auto;
        }

        .portal-table {
            width: 100%;
            border-collapse: collapse;
            color: inherit;
        }

        .portal-table th,
        .portal-table td {
            padding: 14px 16px;
            border-bottom: 1px solid rgba(148, 163, 184, 0.14);
            text-align: left;
            font-size: 0.95rem;
            white-space: nowrap;
        }

        .portal-table tbody td {
            max-width: 360px;
        }

        .portal-table th {
            font-size: 0.8rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: rgba(148, 163, 184, 0.75);
        }

        .portal-table tbody tr:hover {
            background: rgba(15, 23, 42, 0.65);
        }

        .chart-panel {
            padding-bottom: 12px;
        }

        .chart-container {
            position: relative;
            height: 360px;
        }

        .admin-alert {
            padding: 14px 18px;
            border-radius: 14px;
            border: 1px solid;
            font-weight: 500;
        }

        .admin-alert--success {
            border-color: rgba(34, 197, 94, 0.4);
            background: rgba(34, 197, 94, 0.12);
            color: #bbf7d0;
        }

        .admin-alert--error {
            border-color: rgba(248, 113, 113, 0.35);
            background: rgba(248, 113, 113, 0.12);
            color: #fecaca;
        }

        .admin-alert--warning {
            border-color: rgba(250, 204, 21, 0.32);
            background: rgba(250, 204, 21, 0.12);
            color: #fde68a;
        }

        .mail-alerts {
            display: grid;
            gap: 12px;
        }

        .quota-progress {
            margin-top: 24px;
            padding: 18px 22px;
            border-radius: 18px;
            border: 1px solid rgba(74, 222, 128, 0.28);
            background: linear-gradient(120deg, rgba(74, 222, 128, 0.12), rgba(14, 116, 144, 0.08));
            display: grid;
            gap: 12px;
        }

        .quota-progress__header {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            font-size: 0.95rem;
            font-weight: 500;
            color: rgba(226, 232, 240, 0.95);
        }

        .quota-progress__bar,
        .progress {
            width: 100%;
            height: 10px;
            border-radius: 999px;
            background: rgba(148, 163, 184, 0.2);
            overflow: hidden;
        }

        .quota-progress__fill,
        .progress span {
            display: block;
            height: 100%;
            border-radius: inherit;
            background: linear-gradient(90deg, rgba(255, 212, 59, 0.95), rgba(14, 165, 233, 0.92));
            transition: width 0.3s ease;
        }

        .mailbox-grid {
            display: grid;
            gap: 22px;
            grid-template-columns: repeat(auto-fit, minmax(390px, 1fr));
            margin: 18px 0 24px;
        }

        .mailbox-card,
        .form-card,
        .alias-form,
        .vacation-form,
        .dns-info {
            background: rgba(15, 23, 42, 0.52);
            border-radius: 18px;
            border: 1px solid rgba(148, 163, 184, 0.12);
            padding: 22px;
            display: grid;
            gap: 18px;
            position: relative;
            box-shadow: 0 26px 46px -36px rgba(15, 23, 42, 0.85);
        }

        .mailbox-card.highlight {
            border-color: rgba(255, 212, 59, 0.26);
            background: linear-gradient(160deg, rgba(255, 212, 59, 0.13), rgba(14, 165, 233, 0.08));
            box-shadow: 0 28px 60px -32px rgba(255, 123, 0, 0.38);
        }

        .mailbox-card.empty {
            justify-content: center;
            text-align: center;
            min-height: 180px;
        }

        .mailbox-card .card-header,
        .mailbox-card .mailbox-card-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
        }

        .mailbox-card .card-header h3,
        .mailbox-card .mailbox-card-header h3,
        .form-card h3,
        .dns-info h3,
        .alias-form h3,
        .vacation-form h3 {
            margin: 0;
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--portal-text);
        }

        .mailbox-card .mailbox-address {
            font-size: 1.3rem;
            color: var(--portal-yellow);
            text-shadow: 0 0 10px rgba(255, 212, 59, 0.45);
            letter-spacing: 0.01em;
        }

        .mailbox-card .card-header p,
        .mailbox-card .mailbox-card-header p {
            margin: 4px 0 0;
            font-size: 0.88rem;
            color: rgba(226, 232, 240, 0.78);
        }

        .mailbox-card .mailbox-card-header .identity {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .mailbox-card .delete-form {
            margin-left: auto;
        }

        .mailbox-card .delete-form.confirm {
            display: grid;
            justify-items: end;
            gap: 8px;
        }

        .mailbox-card .delete-confirm {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
        }

        .mailbox-card .delete-confirm input[type="text"] {
            width: 110px;
            text-align: center;
            letter-spacing: 0.25em;
            font-size: 1rem;
            font-weight: 600;
        }

        .mailbox-card .delete-hint,
        .note {
            font-size: 0.82rem;
            color: var(--portal-muted);
        }

        .mailbox-usage {
            display: grid;
            gap: 8px;
        }

        .mailbox-usage .quota {
            font-weight: 600;
            font-size: 1.05rem;
        }

        .mailbox-usage .meta,
        .quota-meta {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            font-size: 0.85rem;
            color: var(--portal-muted);
        }

        .quota-meta {
            margin-top: 8px;
        }

        .mailbox-actions-grid,
        .stack,
        .stacked-actions,
        .alias-form form,
        .vacation-form form,
        .dns-info,
        .create-mailbox-form {
            display: grid;
            gap: 14px;
        }

        .create-mailbox-form {
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        }

        .full,
        .create-mailbox-form .input-group.full {
            grid-column: 1 / -1;
            width: 100%;
        }

        .form-inline,
        .inline-form,
        .grid-2,
        .grid-4 {
            display: grid;
            gap: 12px;
        }

        .inline-form {
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            align-items: center;
        }

        .grid-2 {
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        }

        .grid-4 {
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            align-items: flex-end;
        }

        .mailbox-actions-grid .inline-form {
            grid-template-columns: repeat(auto-fit, minmax(140px, max-content));
        }

        .mailbox-actions-grid .inline-form.limits {
            grid-template-columns: 1fr;
        }

        .mailbox-actions-grid .inline-form button {
            width: auto;
        }

        .input-group,
        .label-block,
        .stacked-form label {
            display: grid;
            gap: 6px;
            font-size: 0.85rem;
            color: var(--portal-muted);
        }

        .input-group span,
        .label-block span,
        .stacked-form span {
            font-weight: 500;
            color: rgba(226, 232, 240, 0.85);
        }

        .input-group small {
            font-size: 0.78rem;
            color: var(--portal-muted);
        }

        .panel input[type="text"],
        .panel input[type="password"],
        .panel input[type="email"],
        .panel input[type="number"],
        .panel select,
        .panel textarea {
            width: 100%;
            padding: 12px 14px;
            border-radius: 12px;
            border: 1px solid rgba(148, 163, 184, 0.16);
            background: rgba(15, 23, 42, 0.6);
            color: var(--portal-text);
            font-size: 0.95rem;
        }

        .panel textarea {
            min-height: 120px;
            resize: vertical;
        }

        .panel input:focus,
        .panel select:focus,
        .panel textarea:focus {
            border-color: rgba(56, 189, 248, 0.65);
            outline: none;
        }

        .password-field,
        .stacked-form,
        .password-inline,
        .limit-grid {
            display: grid;
            gap: 10px;
        }

        .password-inline {
            grid-template-columns: minmax(0, 1fr) auto;
            align-items: center;
        }

        .password-inline input[type="password"],
        .password-inline input[type="text"] {
            min-width: 0;
        }

        .password-toggle,
        .limit-checks label {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.8rem;
            color: var(--portal-muted);
            cursor: pointer;
        }

        .password-toggle input {
            accent-color: var(--portal-cyan);
        }

        .limit-grid {
            grid-template-columns: repeat(2, minmax(80px, 1fr));
        }

        .limit-grid input {
            width: 100%;
            max-width: 96px;
            text-align: right;
        }

        .limit-checks {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            font-size: 0.82rem;
            color: var(--portal-muted);
        }

        .mail-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            border-radius: 999px;
            font-size: 0.78rem;
            font-weight: 600;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            border: 1px solid transparent;
        }

        .mail-chip--active {
            background: rgba(34, 197, 94, 0.18);
            border-color: rgba(34, 197, 94, 0.35);
            color: #bbf7d0;
        }

        .mail-chip--inactive {
            background: rgba(248, 113, 113, 0.18);
            border-color: rgba(248, 113, 113, 0.32);
            color: #fecaca;
        }

        .mail-chip--muted {
            background: rgba(148, 163, 184, 0.18);
            border-color: rgba(148, 163, 184, 0.28);
            color: rgba(226, 232, 240, 0.85);
        }

        .mail-grid {
            display: grid;
            gap: 18px;
        }

        .mail-grid--two {
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        }

        .mail-field {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .mail-field label {
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: rgba(148, 163, 184, 0.75);
        }

        .mail-input,
        .mail-textarea {
            width: 100%;
            padding: 12px 14px;
            border-radius: 12px;
            border: 1px solid rgba(148, 163, 184, 0.22);
            background: rgba(15, 23, 42, 0.55);
            color: #e2e8f0;
            transition: border-color 0.2s ease;
        }

        .mail-input:focus,
        .mail-textarea:focus {
            border-color: rgba(56, 189, 248, 0.65);
            outline: none;
        }

        .mail-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 6px;
        }

        @media (max-width: 900px) {
            .ticket-form-grid {
                grid-template-columns: 1fr;
            }
        }

        .table-action {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 14px;
            border-radius: 12px;
            text-decoration: none;
            font-weight: 500;
            background: rgba(56, 189, 248, 0.16);
            color: #e0f2fe;
            transition: background 0.2s ease, color 0.2s ease;
        }

        .table-action:hover {
            background: rgba(56, 189, 248, 0.28);
            color: #f8fafc;
        }

        .table-action .icon {
            width: 1.1rem;
            height: 1.1rem;
        }

        .qr-block {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            align-items: center;
            margin-top: 22px;
            padding: 22px 24px;
            border-radius: 18px;
            background: rgba(15, 23, 42, 0.72);
            border: 1px solid rgba(148, 163, 184, 0.22);
        }

        .qr-block img {
            width: 180px;
            height: 180px;
            border-radius: 16px;
            box-shadow: 0 18px 32px rgba(56, 189, 248, 0.25);
        }

        .qr-info h3 {
            margin: 0 0 12px;
            font-size: 1rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #bae6fd;
        }

        .qr-info p {
            margin: 0 0 10px;
            color: rgba(226, 232, 240, 0.82);
        }

        .qr-info code {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 8px;
            background: rgba(56, 189, 248, 0.16);
            border: 1px solid rgba(56, 189, 248, 0.35);
        }

        .btn-primary {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 10px 18px;
            border-radius: 14px;
            background: linear-gradient(135deg, rgba(56, 189, 248, 0.95), rgba(14, 165, 233, 0.95));
            color: #02111f;
            font-weight: 600;
            text-decoration: none;
            border: none;
            cursor: pointer;
            transition: transform 0.2s ease, background 0.2s ease, color 0.2s ease;
        }

        .btn-primary:hover {
            transform: translateY(-1px);
        }

        .btn-ghost,
        .btn-outline,
        .btn-danger {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 10px 18px;
            border-radius: 14px;
            font-weight: 600;
            text-decoration: none;
            transition: background 0.2s ease, color 0.2s ease, transform 0.2s ease;
        }

        .btn-ghost {
            background: rgba(15, 23, 42, 0.6);
            border: 1px solid rgba(148, 163, 184, 0.24);
            color: rgba(226, 232, 240, 0.85);
        }

        .btn-ghost:hover {
            color: #f8fafc;
            border-color: rgba(148, 163, 184, 0.4);
            transform: translateY(-1px);
        }

        .btn-outline {
            border: 1px solid rgba(56, 189, 248, 0.45);
            color: #bae6fd;
            background: transparent;
        }

        .btn-outline:hover {
            border-color: rgba(56, 189, 248, 0.65);
            color: #f8fafc;
            transform: translateY(-1px);
        }

        .btn-danger {
            background: linear-gradient(135deg, rgba(248, 113, 113, 0.9), rgba(239, 68, 68, 0.9));
            color: #0f172a;
        }

        .icon {
            display: inline-flex;
        }

        :root {
            --portal-bg: #07090f;
            --portal-bg-2: #0d1119;
            --portal-panel: rgba(14, 16, 24, 0.9);
            --portal-panel-2: rgba(19, 23, 34, 0.94);
            --portal-line: rgba(255, 196, 0, 0.18);
            --portal-line-strong: rgba(255, 196, 0, 0.3);
            --portal-yellow: #ffd43b;
            --portal-orange: #ff7b00;
            --portal-red: #ff4d6d;
            --portal-cyan: #00e5ff;
            --portal-text: #f8fafc;
            --portal-muted: #b7c2d0;
            --portal-shadow: 0 28px 80px rgba(0, 0, 0, 0.42);
            --portal-wrap: min(1440px, calc(100% - 40px));
        }

        html,
        body {
            min-height: 100%;
        }

        body {
            margin: 0;
            font-family: 'Ubuntu', sans-serif;
            color: var(--portal-text);
            background:
                radial-gradient(circle at 18% 18%, rgba(255, 179, 0, 0.16), transparent 22%),
                radial-gradient(circle at 82% 12%, rgba(255, 77, 109, 0.14), transparent 26%),
                radial-gradient(circle at 50% 80%, rgba(0, 229, 255, 0.08), transparent 24%),
                linear-gradient(160deg, #05070d 0%, #090c14 42%, #0d1119 100%);
            line-height: 1.65;
            overflow-x: hidden;
        }

        body::before {
            content: '';
            position: fixed;
            inset: 0;
            pointer-events: none;
            background:
                repeating-linear-gradient(to bottom, rgba(255,255,255,.022) 0 1px, transparent 1px 4px),
                linear-gradient(90deg, rgba(255,200,0,.02), transparent 18%, transparent 82%, rgba(0,229,255,.025));
            opacity: .22;
            mix-blend-mode: screen;
        }

        body::after {
            content: '';
            position: fixed;
            inset: 0;
            pointer-events: none;
            background: radial-gradient(circle at center, transparent 55%, rgba(0, 0, 0, .25) 100%);
        }

        .portal-navbar,
        .panel,
        .admin-menu-bar,
        .summary-card,
        .qr-block {
            position: relative;
            overflow: hidden;
            background: linear-gradient(180deg, rgba(17, 20, 30, 0.96), rgba(10, 12, 20, 0.92));
            border: 1px solid var(--portal-line);
            box-shadow: 0 0 0 1px rgba(255,255,255,.02) inset, var(--portal-shadow);
            backdrop-filter: blur(14px);
        }

        .portal-navbar::before,
        .panel::before,
        .admin-menu-bar::before,
        .summary-card::before,
        .qr-block::before {
            content: '';
            position: absolute;
            inset: 0;
            pointer-events: none;
            background: linear-gradient(135deg, rgba(255,255,255,.03), transparent 34%, transparent 70%, rgba(0,229,255,.035));
        }

        .portal-navbar {
            clip-path: polygon(0 0, 98% 0, 100% 22%, 100% 100%, 2% 100%, 0 78%);
            border-radius: 0;
        }

        .brand-icon {
            color: var(--portal-yellow);
            padding: 10px;
            border-radius: 14px;
            background: linear-gradient(180deg, rgba(255, 196, 0, 0.16), rgba(255, 123, 0, 0.08));
            box-shadow: 0 0 14px rgba(255, 212, 59, 0.3);
        }

        .brand-title-text {
            font-family: 'Orbitron', sans-serif;
            text-transform: uppercase;
            letter-spacing: .09em;
            font-size: clamp(1.05rem, 1.8vw, 1.35rem);
        }

        .brand-title-text .brand-word-system {
            color: var(--portal-yellow);
            text-shadow: 0 0 7px rgba(255, 212, 59, .92), 0 0 20px rgba(255, 123, 0, .35);
        }

        .brand-label small,
        .panel-header p,
        .summary-card .label,
        .summary-card .trend,
        .portal-footer,
        .filter-grid label,
        .ticket-form label,
        .mail-field label,
        .portal-table th {
            color: var(--portal-muted);
        }

        .panel,
        .summary-card,
        .qr-block {
            border-radius: 0;
            clip-path: polygon(0 0, 98% 0, 100% 14%, 100% 100%, 2% 100%, 0 86%);
        }

        .panel-header h1,
        .panel-header h2,
        .panel-header__title {
            font-family: 'Orbitron', sans-serif;
            text-transform: uppercase;
            letter-spacing: .05em;
        }

        .panel-header h1,
        .panel-header__title,
        .summary-card .value {
            color: var(--portal-yellow);
            text-shadow: 0 0 8px rgba(255, 212, 59, .55), 0 0 22px rgba(255, 123, 0, .22);
        }

        .panel-header h2 {
            color: var(--portal-orange);
            text-shadow: 0 0 8px rgba(255, 123, 0, .3);
        }

        .admin-menu-bar {
            border-radius: 0;
            clip-path: polygon(0 0, 98% 0, 100% 24%, 100% 100%, 2% 100%, 0 76%);
            padding: 10px;
        }

        .admin-menu-item {
            border-radius: 0;
            clip-path: polygon(0 0, 92% 0, 100% 35%, 100% 100%, 8% 100%, 0 65%);
            text-transform: uppercase;
            letter-spacing: .08em;
            font-size: .78rem;
            border: 1px solid rgba(255,255,255,.05);
            background: rgba(255,255,255,.015);
        }

        .admin-menu-item.dashboard,
        .admin-menu-item.menu-tone-cyan { color: #7dd3fc; border-color: rgba(125, 211, 252, 0.2); }
        .admin-menu-item.kunden,
        .admin-menu-item.menu-tone-orange { color: #fdba74; border-color: rgba(251, 146, 60, 0.2); }
        .admin-menu-item.ticket,
        .admin-menu-item.menu-tone-yellow { color: var(--portal-yellow); border-color: rgba(255, 212, 59, 0.2); }
        .admin-menu-item.zeit,
        .admin-menu-item.rechnungen,
        .admin-menu-item.rechnung { color: #c084fc; border-color: rgba(192, 132, 252, 0.2); }
        .admin-menu-item.mail-admins { color: var(--portal-cyan); border-color: rgba(0, 229, 255, 0.2); }
        .admin-menu-item.logout,
        .admin-menu-item.menu-tone-red { color: #fda4af; border-color: rgba(251, 113, 133, 0.2); }

        .admin-menu-item:hover,
        .admin-menu-item.is-active {
            color: var(--portal-text);
            background: rgba(255, 183, 3, 0.08);
            border-color: var(--portal-line-strong);
            box-shadow: 0 12px 22px rgba(255, 123, 0, 0.16);
        }

        .btn-link,
        .btn-primary,
        .btn-ghost,
        .btn-outline,
        .btn-danger,
        .table-action {
            border-radius: 0;
            clip-path: polygon(0 0, 95% 0, 100% 34%, 100% 100%, 5% 100%, 0 66%);
        }

        .btn-primary {
            background: linear-gradient(90deg, rgba(255, 212, 59, .98), rgba(255, 123, 0, .88));
            color: #11131a;
            box-shadow: 0 18px 32px rgba(255, 123, 0, .24);
        }

        .btn-link,
        .btn-outline,
        .table-action {
            color: var(--portal-cyan);
            background: linear-gradient(180deg, rgba(0, 229, 255, .08), rgba(18, 22, 32, .92));
            border-color: rgba(0, 229, 255, .18);
        }

        .btn-ghost {
            color: var(--portal-muted);
            background: rgba(255,255,255,.015);
            border-color: rgba(255,255,255,.05);
        }

        .portal-table tbody tr:hover {
            background: rgba(255, 183, 3, 0.05);
        }

        .portal-footer {
            margin: 0 0 60px;
            padding: 22px 24px;
            background: linear-gradient(180deg, rgba(16, 19, 29, 0.96), rgba(10, 12, 20, 0.92));
            border: 1px solid var(--portal-line);
            box-shadow: 0 0 0 1px rgba(255,255,255,.02) inset, var(--portal-shadow);
            clip-path: polygon(0 0, 98% 0, 100% 28%, 100% 100%, 2% 100%, 0 72%);
            position: relative;
            z-index: 1;
            color: rgba(148, 163, 184, 0.7);
            font-size: 0.85rem;
            text-align: center;
        }

        @media (max-width: 780px) {
            .wrap {
                width: calc(100% - 32px);
            }

            .portal-subnav {
                width: calc(100% - 32px);
            }

            .panel {
                padding: 24px;
            }
        }

        @media (max-width: 600px) {
            .portal-navbar {
                grid-template-columns: minmax(0, 1fr);
            }

            .nav-brand {
                flex-direction: column;
                align-items: flex-start;
            }

            .nav-actions {
                width: 100%;
                justify-content: flex-start;
                flex-wrap: wrap;
            }
        }
    CSS;

    echo '<!DOCTYPE html>';
    echo '<html lang="de">';
    echo '<head>';
    echo '<meta charset="UTF-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">';
    echo '<title>' . $safeTitle . '</title>';
    echo $sharedFontHead;
    foreach ($extraStylesheets as $stylesheet) {
        if (!is_string($stylesheet) || trim($stylesheet) === '') {
            continue;
        }

        echo '<link rel="stylesheet" href="' . htmlspecialchars(trim($stylesheet), ENT_QUOTES, 'UTF-8') . '">';
    }
    echo '<style>' . $baseStyles . '</style>';
    if ($extraHead !== '') {
        echo $extraHead;
    }
    echo '</head>';
    echo '<body' . $safeBodyClass . '>';
    echo '<header class="topbar">';
    echo '<div class="wrap">';
    echo '<nav class="portal-navbar" aria-label="Seitenkopf">';
    $brandLabel = '<div class="brand-label">' . ($brandTitleMarkup !== '' ? $brandTitleMarkup : '') . $safeBrandSubtitle . '</div>';
    echo '<div class="nav-brand">' . portal_icon_svg($brandIcon, 'icon brand-icon') . $brandLabel . '</div>';
    if (!empty($navActions)) {
        echo '<div class="nav-actions">';
        foreach ($navActions as $action) {
            $rawHref = isset($action['href']) ? trim((string) $action['href']) : '';
            $label = htmlspecialchars((string) ($action['label'] ?? ''), ENT_QUOTES, 'UTF-8');
            $icon = isset($action['icon']) ? portal_icon_svg((string) $action['icon']) : '';
            $target = !empty($action['target']) ? ' target="' . htmlspecialchars((string) $action['target'], ENT_QUOTES, 'UTF-8') . '" rel="noopener"' : '';
            $class = 'btn-link' . (!empty($action['class']) ? ' ' . htmlspecialchars((string) $action['class'], ENT_QUOTES, 'UTF-8') : '');

            if ($rawHref === '') {
                echo '<span class="' . $class . '">' . $icon . '<span>' . $label . '</span></span>';
                continue;
            }

            $href = htmlspecialchars($rawHref, ENT_QUOTES, 'UTF-8');
            echo '<a class="' . $class . '" href="' . $href . '"' . $target . '>' . $icon . '<span>' . $label . '</span></a>';
        }
        echo '</div>';
    }
    echo '</nav>';
    echo '</div>';
    echo '</header>';
    echo '<main class="wrapper wrap">';
}

function admin_portal_layout_end(): void
{
    global $portalLayoutFooterText;

    echo '</main>';
    $footerText = $portalLayoutFooterText ?? 'helsystem IT Support · Interner Administrationsbereich.';
    echo '<div class="wrap">';
    echo '<footer class="portal-footer">&copy; ' . date('Y') . ' ' . htmlspecialchars($footerText, ENT_QUOTES, 'UTF-8') . '</footer>';
    echo '</div>';
    echo '</body></html>';
}

function portal_auth_layout_start(
    string $pageTitle,
    string $headline,
    string $subline = '',
    string $extraHead = '',
    string $bodyClass = '',
    string $brandSubtitle = 'Sicherer Zugang',
    string $brandIcon = 'shield'
): void {
    $safeTitle = htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8');
    $safeHeadline = htmlspecialchars($headline, ENT_QUOTES, 'UTF-8');
    $safeSubline = htmlspecialchars($subline, ENT_QUOTES, 'UTF-8');
    $safeBodyClass = trim('portal-auth-page ' . $bodyClass);

    $authStyles = <<<'CSS'
        .portal-auth-page .wrapper {
            min-height: calc(100vh - 180px);
            justify-content: center;
        }

        .portal-auth-shell {
            max-width: 560px;
            margin: 0 auto;
            display: grid;
            gap: 22px;
        }

        .portal-auth-card {
            display: grid;
            gap: 20px;
        }

        .portal-auth-header {
            display: grid;
            gap: 10px;
        }

        .portal-auth-header h1 {
            margin: 0;
            font-family: 'Orbitron', sans-serif;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: var(--portal-yellow);
            text-shadow: 0 0 8px rgba(255, 212, 59, .55), 0 0 22px rgba(255, 123, 0, .22);
        }

        .portal-auth-header p {
            margin: 0;
            color: var(--portal-muted);
            line-height: 1.7;
        }

        .portal-auth-form {
            display: grid;
            gap: 16px;
        }

        .portal-auth-form label {
            display: grid;
            gap: 8px;
            font-size: 0.82rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--portal-muted);
        }

        .portal-auth-form input,
        .portal-auth-form select,
        .portal-auth-form textarea {
            width: 100%;
            padding: 12px 14px;
            border-radius: 12px;
            border: 1px solid rgba(148, 163, 184, 0.22);
            background: rgba(15, 23, 42, 0.55);
            color: #e2e8f0;
        }

        .portal-auth-form textarea {
            min-height: 140px;
            resize: vertical;
        }

        .portal-auth-form input:focus,
        .portal-auth-form select:focus,
        .portal-auth-form textarea:focus {
            border-color: rgba(56, 189, 248, 0.65);
            outline: none;
        }

        .portal-auth-form--otp {
            gap: 20px;
        }

        .portal-auth-code-inputs {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: 12px;
        }

        .portal-auth-code-input {
            width: 100%;
            padding: 14px 0;
            text-align: center;
            font-size: 1.5rem;
            letter-spacing: 0.12em;
            border-radius: 16px;
        }

        .portal-auth-hint {
            margin: -4px 0 0;
            color: var(--portal-muted);
            font-size: 0.9rem;
            line-height: 1.6;
        }

        .portal-auth-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: center;
        }

        @media (max-width: 640px) {
            .portal-auth-code-inputs {
                gap: 8px;
            }

            .portal-auth-code-input {
                font-size: 1.25rem;
            }
        }
    CSS;

    admin_portal_layout_start(
        $pageTitle,
        'helsystem Ticketsystem',
        $brandSubtitle,
        [],
        '<style>' . $authStyles . '</style>' . $extraHead,
        $safeBodyClass,
        $brandIcon,
        'helsystem IT Support · Sichere Portalanmeldung.'
    );

    echo '<section class="panel portal-auth-shell">';
    echo '<div class="portal-auth-header">';
    echo '<h1>' . $safeHeadline . '</h1>';
    if ($safeSubline !== '') {
        echo '<p>' . $safeSubline . '</p>';
    }
    echo '</div>';
}

if (!function_exists('icon_svg')) {
    function icon_svg(string $name, string $class = 'icon'): string
    {
        return portal_icon_svg($name, $class);
    }
}

function portal_auth_layout_end(): void
{
    echo '</section>';
    admin_portal_layout_end();
}
