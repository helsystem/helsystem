<?php
session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/functions.php';
require_once __DIR__ . '/inc/portal_layout.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

$page_title = 'Admin-Dashboard – helsystem';
$allowed_statuses = ['offen', 'in_bearbeitung', 'geschlossen', 'geschlossen_kunde'];
$default_status_filter = ['offen', 'in_bearbeitung'];
$status_filter = [];

if (isset($_GET['status'])) {
    $raw_status = $_GET['status'];
    if (!is_array($raw_status)) {
        $raw_status = [$raw_status];
    }
    foreach ($raw_status as $status_value) {
        $status_value = is_string($status_value) ? trim($status_value) : '';
        if ($status_value !== '' && in_array($status_value, $allowed_statuses, true)) {
            $status_filter[$status_value] = $status_value;
        }
    }
    $status_filter = array_values($status_filter);
}
if (!$status_filter) {
    $status_filter = $default_status_filter;
}
$kunde_filter = isset($_GET['kunde']) ? (int)$_GET['kunde'] : 0;
if (!$kunde_filter && isset($_GET['firma_id'])) {
    $kunde_filter = (int) $_GET['firma_id'];
}

try {
    $openTickets = (int) $pdo->query("SELECT COUNT(*) FROM tickets WHERE status = 'offen'")->fetchColumn();
} catch (PDOException $e) {
    $openTickets = 0;
    error_log('Fehler beim Zählen offener Tickets: ' . $e->getMessage());
}

try {
    $inProgressTickets = (int) $pdo->query("SELECT COUNT(*) FROM tickets WHERE status = 'in_bearbeitung'")->fetchColumn();
} catch (PDOException $e) {
    $inProgressTickets = 0;
    error_log('Fehler beim Zählen bearbeiteter Tickets: ' . $e->getMessage());
}

try {
    $closedTickets = (int) $pdo->query("SELECT COUNT(*) FROM tickets WHERE status IN ('geschlossen', 'geschlossen_kunde')")->fetchColumn();
} catch (PDOException $e) {
    $closedTickets = 0;
    error_log('Fehler beim Zählen geschlossener Tickets: ' . $e->getMessage());
}

try {
    $firmen_stmt = $pdo->query("SELECT id, firmenname FROM firmen ORDER BY firmenname");
    $firmen = $firmen_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $firmen = [];
    error_log("Fehler beim Laden der Firmen: " . $e->getMessage());
}

// Tickets laden
$sql = "SELECT t.*, COALESCE(f.firmenname, 'Unbekannte Firma') AS firmenname FROM tickets t LEFT JOIN firmen f ON t.firma_id = f.id";
$conditions = [];
$params = [];
if ($status_filter) {
    $status_placeholders = [];
    foreach ($status_filter as $index => $status_value) {
        $param_name = 'status_' . $index;
        $status_placeholders[] = ':' . $param_name;
        $params[$param_name] = $status_value;
    }
    if ($status_placeholders) {
        $conditions[] = 't.status IN (' . implode(', ', $status_placeholders) . ')';
    }
}
if ($kunde_filter) {
    $conditions[] = 't.firma_id = :firma_id';
    $params['firma_id'] = $kunde_filter;
}
if ($conditions) {
    $sql .= ' WHERE ' . implode(' AND ', $conditions);
}
$sql .= " ORDER BY FIELD(t.status,'offen','in_bearbeitung','geschlossen','geschlossen_kunde'), t.updated_at DESC";
try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $tickets = [];
    error_log("Fehler beim Laden der Tickets: " . $e->getMessage());
}

$meldung = $_SESSION['message'] ?? '';
$fehler = $_SESSION['error'] ?? '';
unset($_SESSION['message'], $_SESSION['error']);

$summaryCards = [
    [
        'icon' => 'support',
        'label' => 'Offen',
        'value' => number_format((int) $openTickets, 0, ',', '.'),
        'tone' => 'red',
    ],
    [
        'icon' => 'clock',
        'label' => 'Bearbeitung',
        'value' => number_format((int) $inProgressTickets, 0, ',', '.'),
        'tone' => 'yellow',
    ],
    [
        'icon' => 'check',
        'label' => 'Geschlossen',
        'value' => number_format((int) $closedTickets, 0, ',', '.'),
        'tone' => 'green',
    ],
];

$dashboardStyles = <<<'HTML'
    <style>
        .dashboard-subnav {
            margin-bottom: 20px;
        }

        .dashboard-subnav .admin-menu-bar {
            display: flex;
            gap: 10px;
            padding: 10px;
            clip-path: polygon(0 0, 99% 0, 100% 35%, 100% 100%, 1% 100%, 0 65%);
        }

        .dashboard-stage {
            display: grid;
            gap: 18px;
        }

        .dashboard-layout {
            display: grid;
            grid-template-columns: 1fr;
            gap: 18px;
            align-items: start;
        }

        .dashboard-overview,
        .dashboard-filter-panel,
        .dashboard-tickets {
            min-height: 100%;
            position: relative;
            backdrop-filter: blur(14px);
        }

        .dashboard-overview,
        .dashboard-filter-panel {
            padding: 24px;
            background: linear-gradient(180deg, rgba(17, 20, 30, 0.96), rgba(10, 12, 20, 0.92));
            border: 1px solid rgba(255, 183, 3, 0.18);
            box-shadow: 0 0 0 1px rgba(255,255,255,.02) inset, 0 0 30px rgba(255, 123, 0, .09);
            clip-path: polygon(0 0, 97% 0, 100% 10%, 100% 100%, 3% 100%, 0 90%);
        }

        .dashboard-overview::before,
        .dashboard-filter-panel::before,
        .dashboard-tickets::before {
            content: '';
            position: absolute;
            inset: 0;
            pointer-events: none;
            background: linear-gradient(130deg, transparent 0 15%, rgba(255, 196, 0, .05) 16% 17%, transparent 18% 63%, rgba(0, 229, 255, .05) 64% 65%, transparent 66% 100%);
            mix-blend-mode: screen;
            opacity: .7;
        }

        .dashboard-overview h1 {
            margin: 0;
            font-family: "Orbitron", sans-serif;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: #ffd43b;
            font-size: clamp(1.45rem, 2vw, 1.95rem);
            text-shadow: 0 0 8px rgba(255, 212, 59, .85), 0 0 22px rgba(255, 123, 0, .35);
        }

        .dashboard-overview-head,
        .dashboard-filter-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 8px;
            position: relative;
            z-index: 1;
        }

        .dashboard-overview-body {
            display: grid;
            grid-template-columns: 1fr;
            gap: 14px;
            align-items: start;
            position: relative;
            z-index: 1;
        }

        .metrics-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-top: 0;
            position: relative;
            z-index: 1;
        }

        .metrics-grid .summary-card {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 14px;
            background: linear-gradient(180deg, rgba(21, 25, 37, .95), rgba(11, 14, 22, .88));
            border: 1px solid rgba(255,255,255,.05);
            box-shadow: inset 0 0 0 1px rgba(255,255,255,.02), 0 0 20px rgba(0, 0, 0, .25);
            clip-path: polygon(0 0, 90% 0, 100% 20%, 100% 100%, 10% 100%, 0 80%);
            min-height: 0;
            text-decoration: none;
            color: #f8fafc;
            position: relative;
            overflow: hidden;
        }

        .metrics-grid .summary-card.tone-red {
            border-color: rgba(255, 77, 109, .34);
            background: linear-gradient(180deg, rgba(52, 17, 28, .94), rgba(24, 11, 17, .92));
            box-shadow: inset 0 0 0 1px rgba(255,255,255,.02), 0 0 22px rgba(255, 77, 109, .18);
        }

        .metrics-grid .summary-card.tone-yellow {
            border-color: rgba(255, 183, 3, .34);
            background: linear-gradient(180deg, rgba(53, 37, 7, .94), rgba(22, 16, 8, .92));
            box-shadow: inset 0 0 0 1px rgba(255,255,255,.02), 0 0 22px rgba(255, 183, 3, .18);
        }

        .metrics-grid .summary-card.tone-green {
            border-color: rgba(81, 207, 102, .34);
            background: linear-gradient(180deg, rgba(18, 47, 25, .94), rgba(10, 22, 13, .92));
            box-shadow: inset 0 0 0 1px rgba(255,255,255,.02), 0 0 22px rgba(81, 207, 102, .18);
        }

        .metrics-grid .summary-card .card-header {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
            flex: 1 1 auto;
        }

        .metrics-grid .summary-card .card-icon {
            width: 16px;
            height: 16px;
            flex: 0 0 16px;
        }

        .metrics-grid .summary-card .label {
            display: inline-flex;
            align-items: baseline;
            gap: 10px;
            min-width: 0;
            width: 100%;
            font-size: .74rem;
            letter-spacing: .1em;
            text-transform: uppercase;
            color: #d7dee8;
            line-height: 1;
        }

        .metrics-grid .summary-card .label > span:first-child {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .metrics-grid .summary-card .value {
            margin-top: 0;
            margin-left: auto;
            font-size: 1.12rem;
            line-height: 1;
            font-family: "Orbitron", sans-serif;
            text-align: right;
            flex: 0 0 auto;
        }

        .summary-card.tone-yellow .value,
        .summary-card.tone-yellow .card-icon,
        .summary-card.tone-yellow .label {
            color: #ffd43b;
            text-shadow: 0 0 8px rgba(255,212,59,.45);
        }

        .summary-card.tone-cyan .value,
        .summary-card.tone-cyan .card-icon {
            color: #00e5ff;
            text-shadow: 0 0 8px rgba(0,229,255,.7);
        }

        .summary-card.tone-orange .value,
        .summary-card.tone-orange .card-icon {
            color: #ff7b00;
            text-shadow: 0 0 8px rgba(255,123,0,.7);
        }

        .summary-card.tone-green .value,
        .summary-card.tone-green .card-icon,
        .summary-card.tone-green .label {
            color: #51cf66;
            text-shadow: 0 0 8px rgba(81,207,102,.45);
        }

        .summary-card.tone-red .value,
        .summary-card.tone-red .card-icon,
        .summary-card.tone-red .label {
            color: #ff4d6d;
            text-shadow: 0 0 8px rgba(255,77,109,.45);
        }

        .dashboard-filter-panel h2,
        .overview-filter-headline {
            margin: 0;
            font-family: "Orbitron", sans-serif;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: #ff7b00;
            font-size: .9rem;
            text-shadow: 0 0 8px rgba(255, 123, 0, .45);
        }

        .metrics-grid .summary-card::after,
        .dashboard-tickets::after {
            content: '';
            position: absolute;
            inset: 0;
            pointer-events: none;
            background: linear-gradient(118deg, transparent 0 18%, rgba(255,183,3,.06) 19% 20%, transparent 21% 62%, rgba(255,123,0,.08) 63% 64%, transparent 65% 100%), radial-gradient(circle at 88% 12%, rgba(255,212,59,.12) 0 2px, transparent 3px);
            mix-blend-mode: screen;
            opacity: .55;
        }

        .summary-card.status-ok {
            border-color: rgba(255, 212, 59, .3);
            box-shadow: 0 0 18px rgba(255, 183, 3, .12);
        }

        .summary-card.status-new {
            border-color: rgba(255, 123, 0, .32);
            box-shadow: 0 0 18px rgba(255, 123, 0, .12);
        }

        .summary-card.status-error {
            border-color: rgba(255, 77, 109, .36);
            box-shadow: 0 0 18px rgba(255, 77, 109, .14);
        }

        .overview-filter-box {
            padding: 14px 16px;
            border: 1px solid rgba(255, 183, 3, 0.16);
            background: linear-gradient(180deg, rgba(20, 23, 34, .94), rgba(12, 15, 24, .9));
            box-shadow: inset 0 0 0 1px rgba(255,255,255,.02), 0 0 18px rgba(0,0,0,.18);
            clip-path: polygon(0 0, 96% 0, 100% 16%, 100% 100%, 4% 100%, 0 84%);
            max-width: 100%;
        }

        .overview-filter-box .dashboard-filter-head {
            margin-bottom: 6px;
        }

        .portal-form {
            width: 100%;
            position: relative;
            z-index: 1;
        }

        .dashboard-filter-panel .form-note {
            margin: 0 0 16px;
            color: #b7c2d0;
        }

        .filter-kicker,
        .ticket-kicker {
            display: block;
            margin-bottom: 8px;
            font-size: .76rem;
            text-transform: uppercase;
            letter-spacing: .11em;
            color: #94a3b8;
        }

        .filter-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.5fr) minmax(220px, .7fr);
            gap: 12px;
            align-items: end;
        }

        .filter-field {
            display: grid;
            gap: 0;
            align-content: end;
        }

        .filter-field label {
            display: block;
            margin-bottom: 4px;
            font-size: 0.68rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #ffd43b;
            text-shadow: 0 0 4px rgba(255,244,140,.9), 0 0 10px rgba(255,183,3,.78), 0 0 18px rgba(255,123,0,.4);
        }

        .filter-field select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid rgba(255, 183, 3, 0.14);
            background: linear-gradient(180deg, rgba(20, 23, 34, .95), rgba(12, 15, 24, .9));
            color: #f8fafc;
            clip-path: polygon(0 0, 98% 0, 100% 18%, 100% 100%, 2% 100%, 0 82%);
            box-shadow: inset 0 0 0 1px rgba(255,255,255,.02);
        }

        .filter-field select:focus {
            outline: none;
            border-color: rgba(255, 183, 3, 0.45);
            box-shadow: 0 0 0 1px rgba(255, 212, 59, 0.08), 0 0 18px rgba(255, 123, 0, 0.12);
        }

        .status-options {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .status-option {
            display: inline-flex;
            align-items: center;
            justify-content: flex-start;
            gap: 8px;
            padding: 9px 10px;
            background: linear-gradient(180deg, rgba(21, 25, 37, .95), rgba(11, 14, 22, .88));
            border: 1px solid rgba(255,255,255,.05);
            color: #f8fafc;
            clip-path: polygon(0 0, 94% 0, 100% 24%, 100% 100%, 6% 100%, 0 76%);
            transition: border-color 0.2s ease, box-shadow 0.2s ease, transform 0.2s ease;
            min-height: 0;
            white-space: nowrap;
        }

        .status-option input[type='checkbox'] {
            width: 14px;
            height: 14px;
            accent-color: #ffb703;
            margin: 0;
            flex: 0 0 auto;
        }

        .status-option span {
            font-size: 0.8rem;
            text-transform: capitalize;
            line-height: 1.2;
        }

        .status-option small {
            color: #94a3b8;
            font-size: .75rem;
            text-transform: uppercase;
            letter-spacing: .08em;
        }

        .status-option[data-active='true'] {
            box-shadow: 0 0 16px rgba(255,123,0,.1);
            transform: translateY(-1px);
        }

        .status-option[data-status='offen'] {
            border-color: rgba(255, 77, 109, 0.18);
        }

        .status-option[data-status='offen'] span,
        .status-option[data-status='offen'] input[type='checkbox'] {
            accent-color: #ff4d6d;
            color: #ffe0e6;
        }

        .status-option[data-status='offen'][data-active='true'] {
            border-color: rgba(255, 77, 109, 0.42);
            background: linear-gradient(180deg, rgba(52, 17, 28, .92), rgba(24, 11, 17, .92));
            box-shadow: 0 0 16px rgba(255,77,109,.14);
        }

        .status-option[data-status='in_bearbeitung'] {
            border-color: rgba(255, 183, 3, 0.18);
        }

        .status-option[data-status='in_bearbeitung'] input[type='checkbox'] {
            accent-color: #ffb703;
        }

        .status-option[data-status='in_bearbeitung'][data-active='true'] {
            border-color: rgba(255, 183, 3, 0.42);
            background: linear-gradient(180deg, rgba(53, 37, 7, .92), rgba(22, 16, 8, .92));
            box-shadow: 0 0 16px rgba(255,183,3,.14);
        }

        .status-option[data-status='geschlossen'],
        .status-option[data-status='geschlossen_kunde'] {
            border-color: rgba(81, 207, 102, 0.18);
        }

        .status-option[data-status='geschlossen'] input[type='checkbox'],
        .status-option[data-status='geschlossen_kunde'] input[type='checkbox'] {
            accent-color: #51cf66;
        }

        .status-option[data-status='geschlossen'][data-active='true'],
        .status-option[data-status='geschlossen_kunde'][data-active='true'] {
            border-color: rgba(81, 207, 102, 0.42);
            background: linear-gradient(180deg, rgba(18, 47, 25, .92), rgba(10, 22, 13, .92));
            box-shadow: 0 0 16px rgba(81,207,102,.14);
        }

        .status-chip {
            display: inline-block;
            font-size: 0.94rem;
            font-weight: 700;
            letter-spacing: 0.03em;
            white-space: nowrap;
        }

        .status-chip--offen {
            color: #ff7f96;
            text-shadow: 0 0 10px rgba(255, 77, 109, 0.85), 0 0 18px rgba(255, 77, 109, 0.35);
        }

        .status-chip--inbearbeitung {
            color: #ffd43b;
            text-shadow: 0 0 10px rgba(255, 212, 59, 0.85), 0 0 18px rgba(255, 183, 3, 0.3);
        }

        .status-chip--erledigt {
            color: #7ee787;
            text-shadow: 0 0 10px rgba(81, 207, 102, 0.8), 0 0 18px rgba(81, 207, 102, 0.28);
        }

        .table-actions {
            display: inline-flex;
            gap: 8px;
            align-items: center;
            flex-wrap: wrap;
        }

        .table-action {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            padding: 0;
            min-width: 0;
            border-radius: 12px;
            font-weight: 600;
            text-decoration: none;
            transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
            border: 1px solid transparent;
            clip-path: none;
        }

        .table-action span {
            display: none;
        }

        .table-action--primary {
            background: rgba(255, 212, 59, 0.12);
            color: #ffd43b;
            border-color: rgba(255, 212, 59, 0.26);
            box-shadow: 0 0 16px rgba(255, 212, 59, 0.12);
        }

        .table-action--primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 0 22px rgba(255, 212, 59, 0.22);
        }

        .table-action--danger {
            background: rgba(255, 77, 109, 0.12);
            color: #ff7f96;
            border: 1px solid rgba(255, 77, 109, 0.26);
            box-shadow: 0 0 16px rgba(255, 77, 109, 0.12);
        }

        .table-action--danger:hover {
            transform: translateY(-1px);
            box-shadow: 0 0 22px rgba(255, 77, 109, 0.22);
        }

        .table-action .icon {
            width: 15px;
            height: 15px;
        }

        .dashboard-tickets {
            padding: 24px;
            position: relative;
        }

        .dashboard-tickets h2 {
            margin: 0 0 14px;
            font-family: "Orbitron", sans-serif;
            color: #ffd43b;
            text-transform: uppercase;
            letter-spacing: .05em;
            font-size: 1rem;
            position: relative;
            z-index: 1;
        }

        .ticket-table-wrap {
            margin-top: 18px;
            border: 1px solid rgba(255,255,255,.06);
            background: linear-gradient(180deg, rgba(18, 21, 31, .92), rgba(11, 14, 22, .86));
            box-shadow: inset 0 0 0 1px rgba(255,255,255,.02), 0 0 18px rgba(0, 0, 0, .24);
            overflow: hidden;
            clip-path: polygon(0 0, 99% 0, 100% 8%, 100% 100%, 1% 100%, 0 92%);
            position: relative;
            z-index: 1;
        }

        .ticket-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            table-layout: fixed;
        }

        .ticket-table thead {
            background: linear-gradient(180deg, rgba(255,255,255,.045), rgba(255,255,255,.015));
        }

        .ticket-table th {
            padding: 14px 16px;
            text-align: left;
            font-size: .72rem;
            letter-spacing: .12em;
            text-transform: uppercase;
            color: #94a3b8;
            border-bottom: 1px solid rgba(255,255,255,.08);
        }

        .ticket-table td {
            padding: 16px;
            vertical-align: top;
            border-top: 1px solid rgba(255,255,255,.06);
            color: #f8fafc;
            font-size: .84rem;
        }

        .ticket-table tbody tr {
            background: linear-gradient(180deg, rgba(18, 21, 31, .92), rgba(11, 14, 22, .86));
            transition: background .18s ease, transform .18s ease;
        }

        .ticket-table tbody tr:hover {
            background: linear-gradient(180deg, rgba(27, 31, 45, .95), rgba(13, 16, 24, .9));
        }

        .ticket-table tbody tr.ticket-row--offen {
            box-shadow: inset 3px 0 0 rgba(255,77,109,.85);
        }

        .ticket-table tbody tr.ticket-row--in_bearbeitung {
            box-shadow: inset 3px 0 0 rgba(255,183,3,.85);
        }

        .ticket-table tbody tr.ticket-row--geschlossen,
        .ticket-table tbody tr.ticket-row--geschlossen_kunde {
            box-shadow: inset 3px 0 0 rgba(81,207,102,.85);
        }

        .ticket-id {
            display: inline-block;
            font-family: "Orbitron", sans-serif;
            color: #ffd43b;
            text-shadow: 0 0 8px rgba(255,212,59,.7);
            font-size: .82rem;
            white-space: nowrap;
        }

        .ticket-customer,
        .ticket-subject {
            font-weight: 700;
            color: #f8fafc;
            line-height: 1.35;
        }

        .ticket-customer-meta {
            margin-top: 4px;
            color: #94a3b8;
            font-size: .78rem;
            line-height: 1.45;
        }

        .ticket-description {
            color: #b7c2d0;
            font-size: .84rem;
            line-height: 1.5;
            white-space: pre-wrap;
            word-break: break-word;
        }

        .ticket-created {
            color: #d8e0ea;
            white-space: nowrap;
            font-size: .82rem;
        }

        .empty-state {
            margin: 0;
            color: #b7c2d0;
        }

        @media (max-width: 980px) {
            .dashboard-layout,
            .dashboard-overview-body,
            .filter-grid {
                grid-template-columns: 1fr;
            }

            .dashboard-overview-head,
            .dashboard-filter-head {
                align-items: flex-start;
                flex-direction: column;
            }

            .metrics-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 780px) {
            .metrics-grid,
            .status-options {
                grid-template-columns: 1fr;
            }

            .status-option {
                width: 100%;
            }

            .ticket-table-wrap {
                overflow-x: auto;
            }

            .ticket-table {
                min-width: 900px;
            }

            .table-actions {
                justify-content: flex-start;
            }
        }
    </style>
HTML;

admin_portal_layout_start(
    $page_title,
    'helsystem Ticketsystem',
    'Admin-Dashboard',
    [],
    $dashboardStyles
);
?>
    <div class="subnav dashboard-subnav">
        <?php include __DIR__ . '/inc/nav.php'; ?>
    </div>

    <?php if ($meldung): ?>
        <section class="panel">
            <div class="admin-alert admin-alert--success"><?= htmlspecialchars($meldung, ENT_QUOTES, 'UTF-8') ?></div>
        </section>
    <?php endif; ?>

    <?php if ($fehler): ?>
        <section class="panel">
            <div class="admin-alert admin-alert--error"><?= htmlspecialchars($fehler, ENT_QUOTES, 'UTF-8') ?></div>
        </section>
    <?php endif; ?>

    <div class="dashboard-layout">
        <section class="panel dashboard-overview">
            <div class="dashboard-overview-head">
                <h1>Ops Overview</h1>
            </div>

            <div class="dashboard-overview-body">
                <div class="summary-grid metrics-grid">
                <?php foreach ($summaryCards as $card): ?>
                    <?php
                    $cardTag = isset($card['href']) ? 'a' : 'div';
                    $cardClasses = ['summary-card'];
                    if (!empty($card['tone'])) {
                        $cardClasses[] = 'tone-' . preg_replace('/[^a-z0-9\-]+/i', '', (string) $card['tone']);
                    }
                    if (!empty($card['class'])) {
                        $cardClasses[] = (string) $card['class'];
                    }
                    $cardAttributes = ' class="' . htmlspecialchars(implode(' ', $cardClasses), ENT_QUOTES, 'UTF-8') . '"';
                    if (!empty($card['href'])) {
                        $cardAttributes .= ' href="' . htmlspecialchars($card['href'], ENT_QUOTES, 'UTF-8') . '"';
                    }
                    if (!empty($card['title'])) {
                        $cardAttributes .= ' title="' . htmlspecialchars($card['title'], ENT_QUOTES, 'UTF-8') . '"';
                    }
                    ?>
                    <<?= $cardTag . $cardAttributes ?>>
                        <div class="card-header">
                            <?= portal_icon_svg($card['icon'] ?? 'dashboard', 'icon card-icon') ?>
                            <span class="label">
                                <span><?= htmlspecialchars($card['label'], ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="value"><?= htmlspecialchars($card['value'], ENT_QUOTES, 'UTF-8') ?></span>
                            </span>
                        </div>
                    </<?= $cardTag ?>>
                <?php endforeach; ?>
                </div>

                <div class="overview-filter-box">
                    <div class="dashboard-filter-head">
                        <h2 class="overview-filter-headline">Form Node</h2>
                    </div>
                    <form method="get" class="portal-form" data-auto-submit="true">
                        <div class="filter-grid">
                            <div class="filter-field">
                                <label>Status</label>
                                <div class="status-options">
                                    <?php
                                    $status_labels = [
                                        'offen' => 'Offen',
                                        'in_bearbeitung' => 'In Bearbeitung',
                                        'geschlossen' => 'Erledigt',
                                        'geschlossen_kunde' => 'Vom Kunden geschlossen',
                                    ];
                                    foreach ($status_labels as $status_value => $status_label):
                                        $is_checked = $status_filter ? in_array($status_value, $status_filter, true) : true;
                                    ?>
                                        <label class="status-option" data-status="<?= htmlspecialchars($status_value, ENT_QUOTES, 'UTF-8') ?>" data-active="<?= $is_checked ? 'true' : 'false' ?>">
                                            <input type="checkbox" name="status[]" value="<?= htmlspecialchars($status_value, ENT_QUOTES, 'UTF-8') ?>" <?= $is_checked ? 'checked' : '' ?>>
                                            <span><?= htmlspecialchars($status_label, ENT_QUOTES, 'UTF-8') ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="filter-field">
                                <label for="kunde">Kunde</label>
                                <select name="kunde" id="kunde">
                                    <option value="">Alle</option>
                                    <?php foreach ($firmen as $firma): ?>
                                        <?php $firmaId = (int) $firma['id']; ?>
                                        <option value="<?= $firmaId ?>" <?= ($kunde_filter === $firmaId) ? 'selected' : '' ?>><?= htmlspecialchars($firma['firmenname'], ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </section>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const filterForm = document.querySelector('.portal-form[data-auto-submit="true"]');
            if (!filterForm) {
                return;
            }

            const updateStatusOptionState = () => {
                filterForm.querySelectorAll('.status-option').forEach((option) => {
                    const checkbox = option.querySelector('input[type="checkbox"]');
                    option.dataset.active = checkbox && checkbox.checked ? 'true' : 'false';
                });
            };

            const submitWithState = () => {
                updateStatusOptionState();
                if (typeof filterForm.requestSubmit === 'function') {
                    filterForm.requestSubmit();
                } else {
                    filterForm.submit();
                }
            };

            updateStatusOptionState();

            filterForm.querySelectorAll("input[name='status[]']").forEach((checkbox) => {
                checkbox.addEventListener('change', submitWithState);
            });

            const customerSelect = filterForm.querySelector("select[name='kunde']");
            if (customerSelect) {
                customerSelect.addEventListener('change', submitWithState);
            }
        });
    </script>

    <section class="panel dashboard-tickets">
        <?php if (count($tickets) > 0): ?>
            <span class="ticket-kicker">ticket stream</span>
            <h2>Aktuelle Tickets</h2>
            <div class="ticket-table-wrap">
                <?php
                $statusChipConfig = [
                    'offen' => ['class' => 'status-chip--offen', 'label' => 'Offen'],
                    'in_bearbeitung' => ['class' => 'status-chip--inbearbeitung', 'label' => 'Bearbeitung'],
                    'geschlossen' => ['class' => 'status-chip--erledigt', 'label' => 'Fertig'],
                    'geschlossen_kunde' => ['class' => 'status-chip--erledigt', 'label' => 'Fertig'],
                ];
                ?>
                <table class="ticket-table">
                    <thead>
                        <tr>
                            <th style="width: 8%;">ID</th>
                            <th style="width: 18%;">Kunde</th>
                            <th style="width: 16%;">Betreff</th>
                            <th style="width: 26%;">Beschreibung</th>
                            <th style="width: 12%;">Erstellt am</th>
                            <th style="width: 10%;">Status</th>
                            <th style="width: 10%;">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($tickets as $ticket): ?>
                        <?php
                        $rowStatus = is_string($ticket['status']) ? $ticket['status'] : '';
                        $rowClass = $rowStatus !== ''
                            ? 'ticket-row--' . preg_replace('/[^a-z0-9_\-]+/i', '-', $rowStatus)
                            : '';
                        $chipConfig = $statusChipConfig[$rowStatus] ?? [
                            'class' => 'status-chip--erledigt',
                            'label' => $rowStatus !== '' ? ucfirst(str_replace('_', ' ', $rowStatus)) : 'Unbekannt',
                        ];
                        $subject = (string) ($ticket['kategorie'] ?? $ticket['pc_name'] ?? '-');
                        $description = trim((string) ($ticket['problem_beschreibung'] ?? $ticket['beschreibung'] ?? $ticket['nachricht'] ?? ''));
                        $creatorName = trim((string) ($ticket['ersteller_name'] ?? ''));
                        ?>
                        <tr class="<?= htmlspecialchars($rowClass, ENT_QUOTES, 'UTF-8') ?>">
                            <td>
                                <div class="ticket-id">#<?= htmlspecialchars($ticket['id'], ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td>
                                <div class="ticket-customer"><?= htmlspecialchars($ticket['firmenname'], ENT_QUOTES, 'UTF-8') ?></div>
                                <?php if ($creatorName !== ''): ?>
                                    <div class="ticket-customer-meta"><?= htmlspecialchars($creatorName, ENT_QUOTES, 'UTF-8') ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="ticket-subject"><?= htmlspecialchars($subject, ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td>
                                <div class="ticket-description"><?= htmlspecialchars($description !== '' ? $description : '–', ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td>
                                <div class="ticket-created"><?= htmlspecialchars(date('d.m.Y H:i', strtotime($ticket['created_at'])), ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td>
                                <span class="status-chip <?= htmlspecialchars($chipConfig['class'], ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($chipConfig['label'], ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                            <td>
                                <div class="table-actions">
                                    <a href="ticket_manage.php?id=<?= $ticket['id'] ?>" class="table-action table-action--primary" aria-label="Ticket bearbeiten" title="Ticket bearbeiten">
                                        <?= portal_icon_svg('edit', 'icon') ?>
                                        <span>Bearbeiten</span>
                                    </a>
                                    <a href="ticket_delete.php?id=<?= $ticket['id'] ?>" class="table-action table-action--danger" onclick="return confirm('Ticket wirklich löschen?')" aria-label="Ticket löschen" title="Ticket löschen">
                                        <?= portal_icon_svg('trash', 'icon') ?>
                                        <span>Löschen</span>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="empty-state">Keine Tickets gefunden.</p>
        <?php endif; ?>
    </section>

<?php admin_portal_layout_end(); ?>

