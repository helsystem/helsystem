<?php

declare(strict_types=1);

require_once __DIR__ . '/../admin/inc/portal_layout.php';

function customer_portal_layout_start(
    string $pageTitle,
    string $brandSubtitle = 'Kundenportal',
    array $navActions = [],
    string $extraHead = '',
    string $bodyClass = '',
    string $brandIcon = 'dashboard'
): void {
    $companyName = trim((string) ($_SESSION['firma_name'] ?? ''));
    if ($companyName !== '') {
        array_unshift($navActions, [
            'label' => $companyName,
            'class' => 'header-customer-text',
        ]);
    }

    $customerPortalHead = <<<'HTML'
<style>
    .customer-portal-page .nav-actions {
        margin-left: auto;
    }

    .customer-portal-page .header-customer-text {
        display: inline-flex;
        align-items: center;
        justify-content: flex-end;
        min-width: 0;
        padding: 0;
        background: transparent !important;
        border: 0 !important;
        color: #ffffff !important;
        box-shadow: none !important;
        font-family: 'Ubuntu', sans-serif;
        font-size: clamp(1.7rem, 2.7vw, 2.4rem);
        font-weight: 400;
        letter-spacing: 0.04em;
        line-height: 1.05;
        pointer-events: none;
        cursor: default;
        text-transform: none;
    }

    .customer-portal-page .header-customer-text,
    .customer-portal-page .header-customer-text * {
        color: #ffffff !important;
        fill: currentColor;
    }

    .customer-portal-page .header-customer-text span {
        display: inline-block;
        max-width: min(44vw, 460px);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .customer-portal-page .portal-subnav {
        position: relative;
        overflow-x: visible;
        padding-bottom: 0;
    }

    .customer-portal-page .admin-menu-bar {
        display: flex;
        flex-wrap: wrap;
        width: 100%;
        min-width: 0;
        background: linear-gradient(180deg, rgba(17, 20, 30, 0.96), rgba(10, 12, 20, 0.92));
        border: 1px solid var(--portal-line);
        box-shadow: 0 0 0 1px rgba(255,255,255,.02) inset, var(--portal-shadow);
        backdrop-filter: blur(14px);
    }

    .customer-portal-page .summary-card,
    .customer-portal-page .detail-item,
    .customer-portal-page .comment-item,
    .customer-portal-page .description-card,
    .customer-portal-page .comments-section {
        box-shadow: 0 0 0 1px rgba(255,255,255,0.02) inset, 0 20px 45px rgba(2, 6, 23, 0.18);
    }

    .customer-portal-page .summary-card,
    .customer-portal-page .detail-item,
    .customer-portal-page .comment-item {
        position: relative;
        overflow: hidden;
        background: linear-gradient(180deg, rgba(15, 23, 42, 0.88), rgba(9, 14, 28, 0.82));
        border-color: rgba(255, 212, 59, 0.14);
    }

    .customer-portal-page .summary-card::after,
    .customer-portal-page .detail-item::after,
    .customer-portal-page .comment-item::after {
        content: '';
        position: absolute;
        inset: 0;
        pointer-events: none;
        background: linear-gradient(135deg, rgba(255, 212, 59, 0.08), transparent 42%, rgba(255, 123, 0, 0.05));
        opacity: 0.9;
    }

    .customer-portal-page .summary-card > *,
    .customer-portal-page .detail-item > *,
    .customer-portal-page .comment-item > * {
        position: relative;
        z-index: 1;
    }

    .customer-portal-page .summary-card .value,
    .customer-portal-page .detail-item span,
    .customer-portal-page .description-copy,
    .customer-portal-page .comment-item {
        color: #f8fafc;
    }

    .customer-portal-page .panel-header p,
    .customer-portal-page .helper-text,
    .customer-portal-page .form-note,
    .customer-portal-page .comment-meta,
    .customer-portal-page .attachment-note,
    .customer-portal-page .portal-table td {
        color: rgba(226, 232, 240, 0.78);
    }

    .customer-portal-page .panel-header__title strong {
        letter-spacing: 0.02em;
        text-shadow: 0 0 18px rgba(255, 212, 59, 0.16);
    }

    .customer-portal-page .panel-header__title small {
        color: rgba(226, 232, 240, 0.72) !important;
        letter-spacing: 0.08em;
        text-transform: uppercase;
    }

    .customer-portal-page .detail-item strong,
    .customer-portal-page .comment-item strong,
    .customer-portal-page .portal-table th,
    .customer-portal-page .ticket-form label,
    .customer-portal-page .profile-form label {
        color: #fde68a !important;
        text-shadow: 0 0 6px rgba(250, 204, 21, 0.2);
    }

    .customer-portal-page .ticket-form input,
    .customer-portal-page .ticket-form select,
    .customer-portal-page .ticket-form textarea,
    .customer-portal-page .profile-form input {
        border-color: rgba(255, 212, 59, 0.18) !important;
        background: rgba(8, 12, 24, 0.74) !important;
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.02);
    }

    .customer-portal-page .ticket-form input:focus,
    .customer-portal-page .ticket-form select:focus,
    .customer-portal-page .ticket-form textarea:focus,
    .customer-portal-page .profile-form input:focus {
        border-color: rgba(255, 212, 59, 0.48) !important;
        box-shadow: 0 0 0 1px rgba(255, 212, 59, 0.16), 0 0 18px rgba(255, 183, 3, 0.14);
    }

    .customer-portal-page .btn-primary {
        box-shadow: 0 18px 40px rgba(255, 183, 3, 0.2);
    }

    .customer-portal-page .btn-outline,
    .customer-portal-page .btn-ghost,
    .customer-portal-page .btn-secondary {
        border-color: rgba(255, 212, 59, 0.16) !important;
        background: rgba(15, 23, 42, 0.48);
        color: #e2e8f0 !important;
    }

    .customer-portal-page .btn-outline:hover,
    .customer-portal-page .btn-ghost:hover,
    .customer-portal-page .btn-secondary:hover {
        border-color: rgba(250, 204, 21, 0.28) !important;
        background: rgba(250, 204, 21, 0.08);
        color: #fff !important;
    }

    .customer-portal-page .status-chip,
    .customer-portal-page .priority-chip {
        box-shadow: inset 0 0 0 1px rgba(255,255,255,0.03);
    }

    .customer-portal-page .portal-table-wrapper {
        border: 1px solid rgba(255, 212, 59, 0.12);
        background: rgba(8, 12, 24, 0.56);
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.02);
    }

    .customer-portal-page .portal-table tbody tr:hover {
        background: rgba(255, 212, 59, 0.07);
    }

    @media (max-width: 700px) {
        .customer-portal-page .header-customer-text {
            font-size: clamp(1.3rem, 6vw, 1.8rem);
        }

        .customer-portal-page .header-customer-text span {
            max-width: 100%;
        }
    }
</style>
HTML;

    $combinedHead = $customerPortalHead . $extraHead;
    $combinedBodyClass = trim('customer-portal-page ' . $bodyClass);

    admin_portal_layout_start(
        $pageTitle,
        'helsystem Ticketsystem',
        $brandSubtitle,
        $navActions,
        $combinedHead,
        $combinedBodyClass,
        $brandIcon,
        'helsystem IT Support · Kundenportal.'
    );
}

function customer_portal_layout_end(): void
{
    admin_portal_layout_end();
}

function customer_portal_render_nav(?callable $navRenderer = null): void
{
    echo '<div class="portal-subnav">';
    if ($navRenderer) {
        $navRenderer();
    } else {
        require __DIR__ . '/nav.php';
    }
    echo '</div>';
}
