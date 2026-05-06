<?php
session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/functions.php';
require_once __DIR__ . '/inc/portal_layout.php';

if (empty($_SESSION['lexware_sync_token'])) {
    $_SESSION['lexware_sync_token'] = bin2hex(random_bytes(32));
}

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/_auth_2fa_guard.php';

$adminName = $_SESSION['admin_nutzer'] ?? 'Admin';

$validStatusFilters = ['alle', 'offen', 'abzurechnen', 'abgerechnet'];

function normalizeStatusFilter(?string $value, array $validFilters): string
{
    $value = strtolower(trim((string) $value));
    if ($value === '') {
        return 'alle';
    }

    if (!in_array($value, $validFilters, true)) {
        return 'alle';
    }

    return $value;
}

function fetchBillingTickets(PDO $pdo, int $firmaId, string $statusFilter): array
{
    $sql = "SELECT
                tickets.id,
                tickets.firma_id,
                tickets.beschreibung,
                tickets.status,
                tickets.abrechnungsart,
                tickets.abrechnung_status,
                tickets.abrechnung_notiz,
                tickets.abrechnung_bearbeiter,
                tickets.abrechnung_updated_at,
                tickets.bearbeitungszeit_min,
                firmen.firmenname
            FROM tickets
            INNER JOIN firmen ON tickets.firma_id = firmen.id
            WHERE tickets.abrechnungsart IN ('separat', 'seperat')";

    $conditions = [];
    $params = [];

    if ($statusFilter === 'abgerechnet') {
        $conditions[] = "tickets.abrechnung_status = 'abgerechnet'";
    } elseif ($statusFilter === 'abzurechnen') {
        $conditions[] = "tickets.abrechnung_status = 'abzurechnen'";
    } elseif ($statusFilter === 'offen') {
        $conditions[] = "(tickets.abrechnung_status = 'offen' OR tickets.abrechnung_status IS NULL)";
    } else { // 'alle' oder unbekannt -> alle nicht abgerechneten Tickets
        $conditions[] = "(tickets.abrechnung_status IS NULL OR tickets.abrechnung_status <> 'abgerechnet')";
    }

    if ($firmaId > 0) {
        $conditions[] = 'tickets.firma_id = :firma_id';
        $params[':firma_id'] = $firmaId;
    }

    if ($conditions) {
        $sql .= ' AND ' . implode(' AND ', $conditions);
    }

    $sql .= "
        ORDER BY
            CASE
                WHEN tickets.abrechnung_status = 'abgerechnet' THEN 2
                WHEN tickets.abrechnung_status = 'abzurechnen' THEN 1
                ELSE 0
            END,
            tickets.id DESC";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Fehler beim Laden der Abrechnungsdaten: ' . $e->getMessage());
        return [];
    }
}

function groupBillingTickets(array $tickets): array
{
    $groups = [];
    $totals = [
        'ticket_count' => 0,
        'open_minutes' => 0,
        'total_minutes' => 0,
    ];

    foreach ($tickets as $ticket) {
        $firmaId = (int) ($ticket['firma_id'] ?? 0);
        $firmenname = $ticket['firmenname'] ?? '';
        $minutes = (int) ($ticket['bearbeitungszeit_min'] ?? 0);
        $status = $ticket['abrechnung_status'] ?? '';
        $status = $status !== '' ? $status : 'offen';
        $isSettled = ($status === 'abgerechnet');

        if (!isset($groups[$firmaId])) {
            $groups[$firmaId] = [
                'firmenname' => $firmenname,
                'tickets' => [],
                'total_minutes' => 0,
                'open_minutes' => 0,
            ];
        }

        $groups[$firmaId]['tickets'][] = $ticket;
        $groups[$firmaId]['total_minutes'] += $minutes;
        if (!$isSettled) {
            $groups[$firmaId]['open_minutes'] += $minutes;
        }

        $totals['ticket_count']++;
        $totals['total_minutes'] += $minutes;
        if (!$isSettled) {
            $totals['open_minutes'] += $minutes;
        }
    }

    foreach ($groups as &$group) {
        $group['open_amount'] = ($group['open_minutes'] * 95) / 60;
    }
    unset($group);

    $totals['open_amount'] = ($totals['open_minutes'] * 95) / 60;

    return [$groups, $totals];
}

function formatEuro(float $amount): string
{
    return number_format($amount, 2, ',', '.');
}

$selectedStatus = normalizeStatusFilter($_GET['status'] ?? '', $validStatusFilters);
$firmaFilter = isset($_GET['firma_id']) ? (int) $_GET['firma_id'] : 0;

$feedback = $_SESSION['message'] ?? '';
$errorMessage = $_SESSION['error'] ?? '';
$lexwareStatus = $_SESSION['lexware_sync_status'] ?? null;
unset($_SESSION['message'], $_SESSION['error'], $_SESSION['lexware_sync_status']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postStatus = normalizeStatusFilter($_POST['status'] ?? $selectedStatus, $validStatusFilters);
    $postFirmaId = isset($_POST['firma_id']) ? (int) $_POST['firma_id'] : $firmaFilter;

    if (isset($_POST['export_csv'])) {
        $exportTickets = fetchBillingTickets($pdo, $postFirmaId, $postStatus);
        [$exportGroups, $exportTotals] = groupBillingTickets($exportTickets);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=abrechnung.csv');

        $output = fopen('php://output', 'w');
        fputcsv($output, [
            'Ticket-ID',
            'Kunde',
            'Beschreibung',
            'Bearbeitungszeit (Minuten)',
            'Status',
            'Abrechnungsstatus',
            'Abrechnung-Bearbeiter',
            'Abrechnung aktualisiert am',
        ]);

        foreach ($exportTickets as $ticket) {
            $description = $ticket['beschreibung'] ?? '';
            $status = $ticket['status'] ?? '';
            $minutes = (int) ($ticket['bearbeitungszeit_min'] ?? 0);
            $billingStatus = $ticket['abrechnung_status'] ?? 'offen';
            $bearbeiter = $ticket['abrechnung_bearbeiter'] ?? '';
            $updated = $ticket['abrechnung_updated_at'] ? date('Y-m-d H:i', strtotime($ticket['abrechnung_updated_at'])) : '';

            fputcsv($output, [
                $ticket['id'],
                $ticket['firmenname'],
                $description,
                $status,
                $minutes,
                $billingStatus,
                $bearbeiter,
                $updated,
            ]);
        }

        fputcsv($output, []);
        fputcsv($output, ['Summe offen (Minuten)', $exportTotals['open_minutes']]);
        fputcsv($output, ['Summe offen (EUR)', formatEuro($exportTotals['open_amount'])]);

        fclose($output);
        exit;
    }

    if (isset($_POST['action'], $_POST['ticket_id'])) {
        $ticketId = (int) $_POST['ticket_id'];
        $action = $_POST['action'];
        $targetStatus = null;

        if ($action === 'mark_abgerechnet') {
            $targetStatus = 'abgerechnet';
        }

        if ($ticketId > 0 && $targetStatus !== null) {
            try {
                $stmt = $pdo->prepare(
                    "UPDATE tickets
                        SET abrechnung_status = :status,
                            abrechnung_updated_at = NOW(),
                            abrechnung_bearbeiter = :bearbeiter
                      WHERE id = :id"
                );
                $stmt->execute([
                    ':status' => $targetStatus,
                    ':bearbeiter' => $adminName,
                    ':id' => $ticketId,
                ]);

                if ($stmt->rowCount() > 0) {
                    $_SESSION['message'] = 'Ticket wurde als abgerechnet markiert.';
                } else {
                    $_SESSION['message'] = 'Es gab keine Änderungen am Ticketstatus.';
                }
            } catch (PDOException $e) {
                error_log('Fehler beim Aktualisieren des Abrechnungsstatus: ' . $e->getMessage());
                $_SESSION['error'] = 'Der Abrechnungsstatus konnte nicht aktualisiert werden.';
            }
        } else {
            $_SESSION['error'] = 'Ungültige Aktion.';
        }

        $redirectParams = [];
        if ($postStatus !== '') {
            $redirectParams['status'] = $postStatus;
        }
        if ($postFirmaId > 0) {
            $redirectParams['firma_id'] = $postFirmaId;
        }

        $query = $redirectParams ? '?' . http_build_query($redirectParams) : '';
        header('Location: abrechnung.php' . $query);
        exit;
    }
}

try {
    $firmenStmt = $pdo->query('SELECT id, firmenname FROM firmen ORDER BY firmenname');
    $firmen = $firmenStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $firmen = [];
    error_log('Fehler beim Laden der Firmenliste: ' . $e->getMessage());
}

$statusLabelMap = [
    'alle' => 'Offen & vorgemerkt',
    'offen' => 'Nur offen',
    'abzurechnen' => 'Nur abzurechnen',
    'abgerechnet' => 'Bereits abgerechnet',
];
$selectedStatusLabel = $statusLabelMap[$selectedStatus] ?? ucfirst($selectedStatus);
$selectedFirmaLabel = 'Alle Kunden';
if ($firmaFilter > 0) {
    foreach ($firmen as $firma) {
        if ((int) $firma['id'] === $firmaFilter) {
            $selectedFirmaLabel = $firma['firmenname'] ?? ('Kunde #' . $firmaFilter);
            break;
        }
    }
}
$filterSummaryText = sprintf('Filter: %s • Kunde: %s', $selectedStatusLabel, $selectedFirmaLabel);

$tickets = fetchBillingTickets($pdo, $firmaFilter, $selectedStatus);
[$customerGroups, $totals] = groupBillingTickets($tickets);

$summaryClass = $totals['open_minutes'] > 0 ? 'open' : 'settled';
$summaryText = $totals['open_minutes'] > 0
    ? sprintf(
        '%d Tickets – %d Minuten – %s € offen',
        $totals['ticket_count'],
        $totals['open_minutes'],
        formatEuro($totals['open_amount'])
    )
    : 'Alle Tickets abgerechnet ✅';

$page_title = 'Offene Rechnungen – helsystem';
$headExtras = <<<'HTML'
    <style>
        .portal-subnav {
            margin-bottom: 12px;
        }

        .billing-quick-filters {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 20px;
            align-items: center;
        }

        .billing-quick-filter {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 16px;
            border-radius: 14px;
            border: 1px solid rgba(148, 163, 184, 0.24);
            background: rgba(15, 23, 42, 0.6);
            color: #e2e8f0;
            font-weight: 600;
            text-decoration: none;
            transition: background 0.2s ease, transform 0.2s ease, border-color 0.2s ease;
        }

        .lexware-sync-form {
            margin-left: auto;
        }

        .lexware-sync-form .btn-sync {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 10px 18px;
            border-radius: 14px;
            border: none;
            background: linear-gradient(135deg, rgba(56, 189, 248, 0.95), rgba(14, 165, 233, 0.95));
            color: #02111f;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: transform 0.2s ease;
        }

        .lexware-sync-form .btn-sync:hover {
            transform: translateY(-1px);
        }

        .lexware-sync-progress {
            display: none;
            width: min(320px, 100%);
            margin-top: 10px;
            margin-left: auto;
        }

        .lexware-sync-form.is-syncing .lexware-sync-progress {
            display: block;
        }

        .lexware-sync-progress__label {
            font-size: 0.78rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: rgba(148, 163, 184, 0.9);
            margin-bottom: 6px;
        }

        .lexware-sync-progress__track {
            width: 100%;
            height: 8px;
            border-radius: 999px;
            background: rgba(15, 23, 42, 0.8);
            border: 1px solid rgba(56, 189, 248, 0.28);
            overflow: hidden;
            position: relative;
        }

        .lexware-sync-progress__bar {
            position: absolute;
            inset: 0;
            width: 42%;
            border-radius: 999px;
            background: linear-gradient(90deg, rgba(56, 189, 248, 0.9), rgba(255, 0, 204, 0.88));
            box-shadow: 0 0 18px rgba(56, 189, 248, 0.55);
            animation: lexware-progress-slide 1.1s ease-in-out infinite;
            transform-origin: left center;
        }

        @keyframes lexware-progress-slide {
            0% {
                transform: translateX(-110%) scaleX(0.85);
            }
            55% {
                transform: translateX(80%) scaleX(1.15);
            }
            100% {
                transform: translateX(240%) scaleX(0.85);
            }
        }

        .lexware-sync-form.is-syncing .btn-sync {
            cursor: wait;
            opacity: 0.88;
            pointer-events: none;
        }

        .billing-quick-filter .icon {
            width: 1.1rem;
            height: 1.1rem;
            color: #38bdf8;
        }

        .billing-quick-filter:hover {
            transform: translateY(-1px);
            border-color: rgba(56, 189, 248, 0.4);
        }

        .billing-quick-filter.active {
            background: rgba(56, 189, 248, 0.18);
            border-color: rgba(56, 189, 248, 0.45);
            color: #f8fafc;
        }

        .filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 18px;
            align-items: end;
        }

        .filter-field label {
            display: block;
            margin-bottom: 8px;
            font-size: 0.78rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: rgba(148, 163, 184, 0.78);
        }

        .filter-field select {
            width: 100%;
            border-radius: 12px;
            background: rgba(15, 23, 42, 0.72);
            border: 1px solid rgba(148, 163, 184, 0.28);
            color: #e2e8f0;
            padding: 10px 14px;
        }

        .filter-field select:focus {
            outline: none;
            border-color: rgba(56, 189, 248, 0.6);
            box-shadow: 0 0 0 3px rgba(56, 189, 248, 0.15);
        }

        .filter-action {
            display: flex;
            justify-content: center;
        }

        .filter-submit {
            background: linear-gradient(135deg, rgba(56, 189, 248, 0.95), rgba(14, 165, 233, 0.95));
            color: #02111f;
            border: none;
            border-radius: 14px;
            padding: 12px 20px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            transition: transform 0.2s ease;
        }

        .filter-submit:hover {
            transform: translateY(-1px);
        }

        .filter-submit .icon {
            width: 1.2rem;
            height: 1.2rem;
        }

        .export-actions {
            margin-top: 18px;
            display: flex;
            justify-content: flex-end;
        }

        .btn-secondary {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 10px 16px;
            border-radius: 14px;
            border: 1px solid rgba(148, 163, 184, 0.28);
            background: rgba(15, 23, 42, 0.65);
            color: #e2e8f0;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: background 0.2s ease, transform 0.2s ease;
        }

        .btn-secondary:hover {
            background: rgba(30, 41, 59, 0.85);
            transform: translateY(-1px);
        }

        .btn-danger {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 10px 16px;
            border-radius: 14px;
            border: none;
            background: rgba(248, 113, 113, 0.85);
            color: #fff5f5;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: transform 0.2s ease;
        }

        .btn-danger:hover {
            transform: translateY(-1px);
            background: rgba(248, 113, 113, 1);
        }

        .filter-context {
            margin: 14px 0 12px;
            color: rgba(148, 163, 184, 0.85);
            font-weight: 500;
        }

        .billing-summary {
            margin-top: 12px;
            padding: 18px 22px;
            border-radius: 18px;
            border: 1px solid rgba(148, 163, 184, 0.24);
            background: linear-gradient(135deg, rgba(56, 189, 248, 0.16), rgba(15, 23, 42, 0.65));
            color: #e2e8f0;
            font-weight: 600;
            letter-spacing: 0.02em;
        }

        .billing-summary.open {
            border-color: rgba(250, 204, 21, 0.35);
            background: linear-gradient(135deg, rgba(250, 204, 21, 0.16), rgba(15, 23, 42, 0.65));
            color: #fde68a;
        }

        .billing-summary.settled {
            border-color: rgba(34, 197, 94, 0.35);
            background: linear-gradient(135deg, rgba(34, 197, 94, 0.16), rgba(15, 23, 42, 0.65));
            color: #bbf7d0;
        }

        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 999px;
            font-size: 0.78rem;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }

        .status-pill--offen {
            background: rgba(56, 189, 248, 0.18);
            color: #bae6fd;
        }

        .status-pill--inbearbeitung {
            background: rgba(250, 204, 21, 0.18);
            color: #facc15;
        }

        .status-pill--geschlossen {
            background: rgba(34, 197, 94, 0.18);
            color: #bbf7d0;
        }

        .status-pill--billing-open {
            background: rgba(250, 204, 21, 0.18);
            color: #fde68a;
        }

        .status-pill--billing-done {
            background: rgba(34, 197, 94, 0.18);
            color: #bbf7d0;
        }

        .table-action--neutral {
            background: rgba(148, 163, 184, 0.22);
            color: #e2e8f0;
        }

        .table-action--neutral:hover {
            transform: translateY(-1px);
            background: rgba(148, 163, 184, 0.32);
        }

        .invoice-group-row td {
            background: rgba(15, 23, 42, 0.7);
            font-weight: 600;
            color: #e2e8f0;
            border-bottom: 1px solid rgba(148, 163, 184, 0.18);
        }

        .invoice-group-row .icon {
            width: 1.1rem;
            height: 1.1rem;
            margin-right: 10px;
            color: #38bdf8;
        }

        .billing-customer-summary td {
            font-weight: 600;
            color: rgba(148, 163, 184, 0.85);
            border-bottom: 1px solid rgba(148, 163, 184, 0.12);
        }

        .billing-customer-summary.open td {
            color: #fde68a;
        }

        .billing-table {
            width: 100%;
            table-layout: auto;
        }

        .billing-table th,
        .billing-table td {
            white-space: nowrap;
        }

        .billing-table .col-description {
            white-space: normal;
            max-width: 520px;
            line-height: 1.5;
        }

        .billing-table .billing-ticket-row td {
            vertical-align: top;
        }

        .billing-table .table-actions {
            gap: 8px;
            flex-wrap: wrap;
        }

        .billing-table .invoice-group-row td {
            white-space: normal;
        }

        .billing-customer-summary.settled td {
            color: #bbf7d0;
        }

        .billing-header-grid {
            display: grid;
            grid-template-columns: minmax(0, 2fr) minmax(0, 1.2fr);
            gap: 24px;
            align-items: flex-start;
        }

        .billing-toolbar {
            position: sticky;
            top: 12px;
            z-index: 5;
            margin-top: 18px;
            display: flex;
            justify-content: space-between;
            gap: 16px;
            padding: 14px 20px;
            border-radius: 16px;
            border: 1px solid rgba(56, 189, 248, 0.28);
            background: rgba(2, 6, 23, 0.85);
            backdrop-filter: blur(12px);
        }

        .billing-toolbar p {
            margin: 0;
            color: rgba(226, 232, 240, 0.9);
            font-weight: 600;
        }

        .billing-toolbar .toolbar-actions {
            display: inline-flex;
            gap: 12px;
        }

        .status-pill--offen {
            background: rgba(248, 113, 113, 0.22);
            color: #fecaca;
        }

        .status-pill--inbearbeitung {
            background: rgba(251, 191, 36, 0.2);
            color: #fcd34d;
        }

        .status-pill--geschlossen {
            background: rgba(34, 197, 94, 0.2);
            color: #bbf7d0;
        }

        .status-pill--billing-open {
            background: rgba(59, 130, 246, 0.2);
            color: #bfdbfe;
        }

        .status-pill--billing-done {
            background: rgba(16, 185, 129, 0.2);
            color: #6ee7b7;
        }

        .description-details {
            display: block;
        }

        .description-details summary {
            cursor: pointer;
            list-style: none;
            font-weight: 600;
            color: #38bdf8;
            margin-bottom: 6px;
        }

        .description-details summary::-webkit-details-marker {
            display: none;
        }

        .description-details[open] summary {
            color: #7dd3fc;
        }

        .description-details .description-text {
            color: rgba(226, 232, 240, 0.92);
            line-height: 1.45;
        }

        @media (max-width: 720px) {
            .filter-grid {
                grid-template-columns: 1fr;
            }

            .filter-action {
                justify-content: flex-start;
            }

            .billing-quick-filters {
                gap: 10px;
            }

            .billing-header-grid {
                grid-template-columns: 1fr;
            }

            .billing-toolbar {
                flex-direction: column;
                align-items: flex-start;
            }

            .lexware-sync-form {
                width: 100%;
                margin-left: 0;
            }

            .lexware-sync-form .btn-sync {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
HTML;

admin_portal_layout_start(
    $page_title,
    'helsystem Ticketsystem',
    'Offene Rechnungen',
    [],
    $headExtras,
    '',
    'file-text'
);
?>
    <div class="portal-subnav">
        <?php include __DIR__ . '/inc/nav.php'; ?>
    </div>

    <?php if ($feedback): ?>
        <section class="panel">
            <div class="admin-alert admin-alert--success"><?= htmlspecialchars($feedback, ENT_QUOTES, 'UTF-8') ?></div>
        </section>
    <?php endif; ?>

    <?php if ($errorMessage): ?>
        <section class="panel">
            <div class="admin-alert admin-alert--error"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></div>
        </section>
    <?php endif; ?>

    <?php if ($lexwareStatus): ?>
        <section class="panel">
            <div class="admin-alert <?= $lexwareStatus['status'] === 'ok' ? 'admin-alert--success' : ($lexwareStatus['status'] === 'error' ? 'admin-alert--error' : 'admin-alert--warning') ?>">
                <?= htmlspecialchars($lexwareStatus['message'], ENT_QUOTES, 'UTF-8') ?>
                <?php if (!empty($lexwareStatus['details'])): ?>
                    <ul>
                        <?php foreach ($lexwareStatus['details'] as $line): ?>
                            <li><?= htmlspecialchars($line, ENT_QUOTES, 'UTF-8') ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if (!empty($lexwareStatus['debug']) && is_array($lexwareStatus['debug'])): ?>
                    <details style="margin-top:10px;">
                        <summary>Lexware Debug anzeigen</summary>
                        <pre style="white-space:pre-wrap; margin-top:10px;"><?= htmlspecialchars(implode("\n", $lexwareStatus['debug']), ENT_QUOTES, 'UTF-8') ?></pre>
                    </details>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="panel panel--flat">
        <div class="billing-header-grid">
            <div>
                <div class="billing-quick-filters">
                    <?php
                    $quickFilters = [
                        'alle' => ['label' => 'Offen & vorgemerkt', 'icon' => 'ticket'],
                        'offen' => ['label' => 'Nur offene', 'icon' => 'clock'],
                        'abzurechnen' => ['label' => 'Nur abzurechnen', 'icon' => 'file-text'],
                    ];
                    foreach ($quickFilters as $key => $filter):
                        $params = [];
                        if ($firmaFilter > 0) {
                            $params['firma_id'] = $firmaFilter;
                        }
                        $params['status'] = $key;
                        $isActive = ($selectedStatus === $key) || ($key === 'alle' && $selectedStatus === 'alle');
                        $link = 'abrechnung.php?' . http_build_query($params);
                    ?>
                        <a href="<?= htmlspecialchars($link, ENT_QUOTES, 'UTF-8') ?>" class="billing-quick-filter<?= $isActive ? ' active' : '' ?>">
                            <?= portal_icon_svg($filter['icon'], 'icon') ?>
                            <span><?= htmlspecialchars($filter['label'], ENT_QUOTES, 'UTF-8') ?></span>
                        </a>
                    <?php endforeach; ?>
                    <form method="post" action="rechnungen_sync_run.php" class="lexware-sync-form" data-lexware-sync-form>
                        <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['lexware_sync_token'], ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="return_to" value="<?= htmlspecialchars($_SERVER['REQUEST_URI'] ?? '/ts/admin/abrechnung.php', ENT_QUOTES, 'UTF-8') ?>">
                        <button type="submit" class="btn-sync" data-lexware-sync-button>
                            <?= portal_icon_svg('sync', 'icon') ?>
                            <span data-lexware-sync-label>Lexware-Rechnungen abrufen</span>
                        </button>
                        <div class="lexware-sync-progress" aria-live="polite" aria-hidden="true" data-lexware-sync-progress>
                            <div class="lexware-sync-progress__label">Lexware-Import läuft …</div>
                            <div class="lexware-sync-progress__track">
                                <div class="lexware-sync-progress__bar"></div>
                            </div>
                        </div>
                    </form>
                </div>
                <p class="filter-context"><?= htmlspecialchars($filterSummaryText, ENT_QUOTES, 'UTF-8') ?></p>
                <div class="billing-summary <?= htmlspecialchars($summaryClass, ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars($summaryText, ENT_QUOTES, 'UTF-8') ?>
                </div>
            </div>
            <div>
                <form method="get" class="portal-form invoice-filter">
                    <div class="filter-grid">
                        <div class="filter-field">
                            <label for="firma_id">Kunde</label>
                            <select name="firma_id" id="firma_id">
                                <option value="">Alle Kunden</option>
                                <?php foreach ($firmen as $firma): ?>
                                    <?php $fid = (int) ($firma['id'] ?? 0); ?>
                                    <option value="<?= $fid ?>" <?= ($firmaFilter === $fid) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($firma['firmenname'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="filter-field">
                            <label for="status">Abrechnungsstatus</label>
                            <select name="status" id="status">
                                <option value="alle" <?= $selectedStatus === 'alle' ? 'selected' : '' ?>>Offen &amp; vorgemerkt</option>
                                <option value="offen" <?= $selectedStatus === 'offen' ? 'selected' : '' ?>>Nur offen</option>
                                <option value="abzurechnen" <?= $selectedStatus === 'abzurechnen' ? 'selected' : '' ?>>Nur abzurechnen</option>
                                <option value="abgerechnet" <?= $selectedStatus === 'abgerechnet' ? 'selected' : '' ?>>Bereits abgerechnet</option>
                            </select>
                        </div>
                        <div class="filter-action">
                            <button type="submit" class="filter-submit">
                                <?= portal_icon_svg('filter', 'icon') ?>
                                <span>Filter anwenden</span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </section>

    <div class="billing-toolbar">
        <p><?= htmlspecialchars($summaryText, ENT_QUOTES, 'UTF-8') ?></p>
        <div class="toolbar-actions">
            <form method="post">
                <input type="hidden" name="status" value="<?= htmlspecialchars($selectedStatus, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="firma_id" value="<?= $firmaFilter ?>">
                <button type="submit" name="export_csv" class="btn-secondary">
                    <?= portal_icon_svg('download', 'icon') ?>
                    <span>CSV Export</span>
                </button>
            </form>
        </div>
    </div>

    <section class="panel">
        <?php if (count($tickets) === 0): ?>
            <p class="empty-state">Keine offenen Abrechnungen vorhanden.</p>
        <?php else: ?>
            <div class="portal-table-wrapper">
                <table class="portal-table billing-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Kunde</th>
                            <th>Beschreibung</th>
                            <th>Status</th>
                            <th>Bearbeitungszeit (Minuten)</th>
                            <th>Abrechnung</th>
                            <th>Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($customerGroups as $group): ?>
                        <tr class="invoice-group-row">
                            <td colspan="7">
                                <?= portal_icon_svg('business', 'icon') ?>
                                <?= htmlspecialchars($group['firmenname'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                            </td>
                        </tr>
                        <?php foreach ($group['tickets'] as $ticket): ?>
                            <?php
                            $billingStatus = $ticket['abrechnung_status'] ?? '';
                            $billingStatus = $billingStatus !== '' ? $billingStatus : 'offen';
                            $rowStatusClass = preg_replace('/[^a-z_]+/i', '', strtolower($billingStatus));
                            if ($rowStatusClass === '') {
                                $rowStatusClass = 'offen';
                            }
                            $description = $ticket['beschreibung'] ?? '';
                            $descriptionLength = function_exists('mb_strlen') ? mb_strlen($description) : strlen($description);
                            $descriptionPreview = $descriptionLength > 80
                                ? trim((function_exists('mb_substr') ? mb_substr($description, 0, 80) : substr($description, 0, 80))) . ' …'
                                : $description;
                            $useDetails = $descriptionLength > 120 || strpos($description, "\n") !== false;
                            $ticketStatus = $ticket['status'] ?? '';
                            $minutesValue = (int) ($ticket['bearbeitungszeit_min'] ?? 0);
                            ?>
                            <tr class="billing-ticket-row billing-status-<?= htmlspecialchars($rowStatusClass, ENT_QUOTES, 'UTF-8') ?>">
                                <td data-label="Ticket">#<?= htmlspecialchars($ticket['id'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td data-label="Kunde"><?= htmlspecialchars($ticket['firmenname'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                <td data-label="Beschreibung" class="col-description">
                                    <?php if ($useDetails): ?>
                                        <details class="description-details">
                                            <summary><?= htmlspecialchars($descriptionPreview, ENT_QUOTES, 'UTF-8') ?></summary>
                                            <div class="description-text"><?= nl2br(htmlspecialchars($description, ENT_QUOTES, 'UTF-8')) ?></div>
                                        </details>
                                    <?php else: ?>
                                        <div class="description-text"><?= nl2br(htmlspecialchars($description, ENT_QUOTES, 'UTF-8')) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Status">
                                    <?php if ($ticketStatus === 'geschlossen'): ?>
                                        <span class="status-pill status-pill--geschlossen">geschlossen</span>
                                    <?php elseif ($ticketStatus === 'in_bearbeitung'): ?>
                                        <span class="status-pill status-pill--inbearbeitung">in Bearbeitung</span>
                                    <?php else: ?>
                                        <span class="status-pill status-pill--offen">offen</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Minuten"><?= $minutesValue ?></td>
                                <td data-label="Abrechnung">
                                    <?php if ($billingStatus === 'abgerechnet'): ?>
                                        <span class="status-pill status-pill--billing-done">abgerechnet</span>
                                    <?php elseif ($billingStatus === 'abzurechnen'): ?>
                                        <span class="status-pill status-pill--billing-open">abzurechnen</span>
                                    <?php else: ?>
                                        <span class="status-pill status-pill--offen">offen</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Aktionen">
                                    <div class="table-actions">
                                        <a href="ticket_manage.php?id=<?= (int) $ticket['id'] ?>" class="table-action table-action--neutral">
                                            <?= portal_icon_svg('edit', 'icon') ?>
                                            <span>Ticket</span>
                                        </a>
                                        <?php if ($billingStatus !== 'abgerechnet'): ?>
                                            <?php if ($billingStatus !== 'abzurechnen'): ?>
                                                <form method="post">
                                                    <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
                                                    <input type="hidden" name="action" value="mark_abzurechnen">
                                                    <input type="hidden" name="status" value="<?= htmlspecialchars($selectedStatus, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="firma_id" value="<?= $firmaFilter ?>">
                                                    <button type="submit" class="table-action table-action--neutral">
                                                        <?= portal_icon_svg('clock', 'icon') ?>
                                                        <span>Abzurechnen</span>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <form method="post">
                                                <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
                                                <input type="hidden" name="action" value="mark_abgerechnet">
                                                <input type="hidden" name="status" value="<?= htmlspecialchars($selectedStatus, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="firma_id" value="<?= $firmaFilter ?>">
                                                <button type="submit" class="table-action table-action--primary">
                                                    <?= portal_icon_svg('check', 'icon') ?>
                                                    <span>Abgerechnet</span>
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <span class="status-pill status-pill--billing-done">
                                                <?= portal_icon_svg('check', 'icon') ?>
                                                <span>Erledigt</span>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="billing-customer-summary<?= ($group['open_minutes'] > 0 ? ' open' : ' settled') ?>">
                            <td colspan="7">
                                Summe Kunde: <?= (int) $group['total_minutes'] ?> Minuten – <?= formatEuro($group['open_amount']) ?> € offen
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

<script>
(() => {
    const form = document.querySelector('[data-lexware-sync-form]');
    if (!form) {
        return;
    }

    const button = form.querySelector('[data-lexware-sync-button]');
    const label = form.querySelector('[data-lexware-sync-label]');
    const progress = form.querySelector('[data-lexware-sync-progress]');

    form.addEventListener('submit', () => {
        form.classList.add('is-syncing');
        if (button) {
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
        }
        if (label) {
            label.textContent = 'Lexware-Import läuft …';
        }
        if (progress) {
            progress.setAttribute('aria-hidden', 'false');
        }
    }, { once: true });
})();
</script>

<?php admin_portal_layout_end(); ?>

