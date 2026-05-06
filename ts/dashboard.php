<?php
ini_set('display_errors', 0); // WICHTIG: Wieder auf 0 setzen für Produktivbetrieb!
ini_set('display_startup_errors', 0); // WICHTIG: Wieder auf 0 setzen für Produktivbetrieb!
error_reporting(E_ALL);

session_start();
require_once __DIR__ . '/inc/db.php';

if (!isset($_SESSION['firma_id'])) {
    header("Location: index.php");
    exit;
}

$firma_id = $_SESSION['firma_id'];
$stmt = $pdo->prepare("SELECT * FROM tickets WHERE firma_id = :firma_id ORDER BY FIELD(status,'offen','in_bearbeitung','geschlossen','geschlossen_kunde'), created_at DESC");
$stmt->execute(['firma_id' => $firma_id]);
$allTickets = $stmt->fetchAll();

$meldung = $_SESSION['message'] ?? '';
$fehler = $_SESSION['error'] ?? '';
unset($_SESSION['message'], $_SESSION['error']);

if (!function_exists('format_dashboard_datetime')) {
    function format_dashboard_datetime(?string $value): string
    {
        if ($value === null || trim($value) === '') {
            return 'Unbekannt';
        }

        try {
            return (new DateTime($value))->format('d.m.Y H:i');
        } catch (Throwable $e) {
            return $value;
        }
    }
}

$statusCounts = [
    'offen' => 0,
    'in_bearbeitung' => 0,
    'geschlossen' => 0,
    'geschlossen_kunde' => 0,
];

foreach ($allTickets as $ticket) {
    $status = $ticket['status'] ?? '';
    if (isset($statusCounts[$status])) {
        $statusCounts[$status]++;
    }
}

$allowedStatuses = ['offen', 'in_bearbeitung', 'geschlossen', 'geschlossen_kunde'];
$defaultStatuses = ['offen', 'in_bearbeitung'];
$statusLabels = [
    'offen' => 'Offen',
    'in_bearbeitung' => 'In Bearbeitung',
    'geschlossen' => 'Erledigt',
    'geschlossen_kunde' => 'Vom Kunden geschlossen',
];
$selectedStatuses = [];

if (isset($_GET['status'])) {
    $rawStatuses = $_GET['status'];
    if (!is_array($rawStatuses)) {
        $rawStatuses = [$rawStatuses];
    }

    foreach ($rawStatuses as $statusValue) {
        $statusValue = is_string($statusValue) ? trim($statusValue) : '';
        if ($statusValue !== '' && in_array($statusValue, $allowedStatuses, true)) {
            $selectedStatuses[$statusValue] = $statusValue;
        }
    }
}

if ($selectedStatuses === []) {
    $selectedStatuses = array_combine($defaultStatuses, $defaultStatuses);
}

$selectedStatuses = array_values($selectedStatuses);
$tickets = array_values(array_filter(
    $allTickets,
    static fn(array $ticket): bool => in_array((string) ($ticket['status'] ?? ''), $selectedStatuses, true)
));

$ticketTotal = count($tickets);
$activeTickets = $statusCounts['offen'] + $statusCounts['in_bearbeitung'];
$closedTotal = $statusCounts['geschlossen'] + $statusCounts['geschlossen_kunde'];

$summaryCards = [
    [
        'icon' => 'x-circle',
        'label' => 'Offen',
        'value' => (string) $statusCounts['offen'],
        'trend' => $statusCounts['offen'] === 1 ? 'Ein Ticket wartet auf Rückmeldung' : ($statusCounts['offen'] > 1 ? 'Mehrere Tickets warten auf Rückmeldung' : 'Aktuell keine offenen Tickets'),
        'class' => 'summary-card--alert',
    ],
    [
        'icon' => 'clock',
        'label' => 'In Bearbeitung',
        'value' => (string) $statusCounts['in_bearbeitung'],
        'trend' => $statusCounts['in_bearbeitung'] > 0 ? 'Daran arbeiten wir gerade' : 'Zurzeit ist nichts in Bearbeitung',
        'class' => 'summary-card--info',
    ],
    [
        'icon' => 'check',
        'label' => 'Geschlossen',
        'value' => (string) $closedTotal,
        'trend' => $closedTotal > 0 ? 'Bereits erledigte Vorgänge im Verlauf' : 'Noch keine geschlossenen Tickets',
        'class' => 'summary-card--success',
    ],
];

$dashboardStyles = <<<'HTML'
    <style>
        .portal-subnav {
            margin-bottom: 12px;
        }

        .dashboard-hero {
            display: grid;
            gap: 28px;
            grid-template-columns: minmax(0, 1.45fr) minmax(280px, 0.9fr);
            align-items: start;
        }

        .dashboard-hero-copy {
            display: grid;
            gap: 18px;
            max-width: 70ch;
        }

        .dashboard-kicker {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            color: #fde68a;
            font-size: 0.82rem;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            font-weight: 600;
        }

        .dashboard-kicker::before {
            content: '';
            width: 38px;
            height: 1px;
            background: linear-gradient(90deg, rgba(255, 212, 59, 0.9), rgba(255, 123, 0, 0.25));
        }

        .dashboard-hero-copy h1 {
            margin: 0;
            font-family: 'Orbitron', sans-serif;
            font-size: clamp(1.85rem, 3vw, 2.75rem);
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: #f8fafc;
            text-shadow: 0 0 18px rgba(255, 212, 59, 0.12);
        }

        .dashboard-hero-copy p {
            margin: 0;
            color: rgba(226, 232, 240, 0.82);
            line-height: 1.75;
        }

        .dashboard-hero-note {
            color: rgba(186, 230, 253, 0.9) !important;
        }

        .dashboard-hero-side {
            display: grid;
            gap: 14px;
        }

        .dashboard-section-copy {
            display: grid;
            gap: 10px;
            margin-bottom: 18px;
            max-width: 64ch;
        }

        .dashboard-section-kicker {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            color: #fde68a;
            font-size: 0.78rem;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            font-weight: 600;
        }

        .dashboard-section-kicker::before {
            content: '';
            width: 30px;
            height: 1px;
            background: linear-gradient(90deg, rgba(255, 212, 59, 0.88), rgba(255, 123, 0, 0.25));
        }

        .dashboard-section-copy h2,
        .dashboard-toolbar-copy h2 {
            margin: 0;
            font-family: 'Orbitron', sans-serif;
            font-size: clamp(1.25rem, 2vw, 1.6rem);
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: #f8fafc;
        }

        .dashboard-section-copy p,
        .dashboard-toolbar-copy p {
            margin: 0;
            color: rgba(226, 232, 240, 0.78);
            line-height: 1.7;
        }

        .dashboard-signal {
            position: relative;
            overflow: hidden;
            padding: 18px 20px;
            background: linear-gradient(180deg, rgba(14, 20, 34, 0.94), rgba(9, 13, 24, 0.9));
            border: 1px solid rgba(255, 212, 59, 0.14);
            box-shadow: inset 0 0 0 1px rgba(255,255,255,0.02), 0 18px 38px rgba(2, 6, 23, 0.22);
            display: grid;
            gap: 8px;
            clip-path: polygon(0 0, 97% 0, 100% 18%, 100% 100%, 3% 100%, 0 82%);
        }

        .dashboard-insight-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
        }

        .dashboard-insight {
            position: relative;
            overflow: hidden;
            display: grid;
            gap: 10px;
            padding: 20px 22px;
            background: linear-gradient(180deg, rgba(13, 19, 33, 0.92), rgba(8, 12, 24, 0.88));
            border: 1px solid rgba(255, 212, 59, 0.14);
            box-shadow: inset 0 0 0 1px rgba(255,255,255,0.02), 0 18px 38px rgba(2, 6, 23, 0.22);
            clip-path: polygon(0 0, 97% 0, 100% 16%, 100% 100%, 3% 100%, 0 84%);
        }

        .dashboard-insight::after {
            content: '';
            position: absolute;
            inset: 0;
            pointer-events: none;
            background: linear-gradient(135deg, rgba(255,255,255,0.03), transparent 40%, rgba(255, 212, 59, 0.08));
        }

        .dashboard-insight > * {
            position: relative;
            z-index: 1;
        }

        .dashboard-insight__label {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            color: #fde68a;
            font-size: 0.78rem;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            font-weight: 600;
        }

        .dashboard-insight__label::before {
            content: '';
            width: 24px;
            height: 1px;
            background: linear-gradient(90deg, rgba(255, 212, 59, 0.9), rgba(255, 123, 0, 0.2));
        }

        .dashboard-insight strong {
            color: #f8fafc;
            font-size: clamp(1.02rem, 1.5vw, 1.2rem);
            letter-spacing: 0.02em;
        }

        .dashboard-insight p {
            margin: 0;
            color: rgba(226, 232, 240, 0.76);
            line-height: 1.65;
            font-size: 0.92rem;
        }

        .dashboard-signal::after {
            content: '';
            position: absolute;
            inset: 0;
            pointer-events: none;
            background: linear-gradient(135deg, rgba(255,255,255,0.03), transparent 40%, rgba(255, 212, 59, 0.08));
        }

        .dashboard-signal > * {
            position: relative;
            z-index: 1;
        }

        .dashboard-signal strong {
            color: #f8fafc;
            font-size: 1rem;
        }

        .dashboard-signal span {
            color: #fde68a;
            font-size: 0.78rem;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            font-weight: 600;
        }

        .dashboard-signal p {
            margin: 0;
            color: rgba(226, 232, 240, 0.76);
            line-height: 1.65;
            font-size: 0.92rem;
        }

        .customer-dashboard .panel-header__title span {
            display: inline-flex;
            flex-direction: column;
        }

        .customer-dashboard .panel-header__title strong {
            font-size: clamp(1.4rem, 2.7vw, 1.95rem);
            font-weight: 500;
            text-shadow: 0 0 18px rgba(255, 212, 59, 0.16);
        }

        .customer-dashboard .panel-header__title small {
            color: rgba(148, 163, 184, 0.78);
            font-size: 0.92rem;
            letter-spacing: 0.06em;
        }

        .customer-dashboard .panel,
        .customer-dashboard .panel--flat {
            border-color: rgba(255, 212, 59, 0.12);
            background: linear-gradient(180deg, rgba(11, 16, 28, 0.92), rgba(8, 12, 24, 0.88));
            box-shadow: inset 0 0 0 1px rgba(255,255,255,0.02), 0 22px 44px rgba(2, 6, 23, 0.22);
        }

        .portal-summary .summary-grid {
            gap: 16px;
        }

        .portal-summary .summary-card {
            padding: 18px 20px;
            gap: 8px;
            min-height: 0;
        }

        .portal-summary .summary-card::after {
            content: '';
            position: absolute;
            inset: 0;
            pointer-events: none;
            background: radial-gradient(circle at top right, rgba(255, 212, 59, 0.16), transparent 55%);
        }

        .portal-summary .card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            width: 100%;
        }

        .portal-summary .card-header-main {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }

        .portal-summary .summary-card .label {
            color: #fde68a;
            white-space: nowrap;
        }

        .portal-summary .summary-card .value {
            font-size: 1.15rem;
            line-height: 1;
            white-space: nowrap;
        }

        .portal-summary .summary-card .trend {
            font-size: 0.84rem;
            line-height: 1.45;
        }

        .summary-card--alert {
            background: linear-gradient(180deg, rgba(127, 29, 29, 0.34), rgba(15, 23, 42, 0.92));
            border-color: rgba(248, 113, 113, 0.35);
            box-shadow: 0 0 24px rgba(248, 113, 113, 0.16);
        }

        .summary-card--success {
            background: linear-gradient(180deg, rgba(20, 83, 45, 0.3), rgba(15, 23, 42, 0.92));
            border-color: rgba(34, 197, 94, 0.35);
            box-shadow: 0 0 24px rgba(34, 197, 94, 0.14);
        }

        .summary-card--info {
            background: linear-gradient(180deg, rgba(120, 53, 15, 0.32), rgba(15, 23, 42, 0.92));
            border-color: rgba(250, 204, 21, 0.38);
            box-shadow: 0 0 24px rgba(250, 204, 21, 0.14);
        }

        .dashboard-toolbar {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 20px;
            align-items: end;
            padding-top: 4px;
        }

        .dashboard-toolbar-copy {
            display: grid;
            gap: 10px;
        }

        .status-filter-copy {
            display: grid;
            gap: 10px;
        }

        .status-filter-copy p {
            margin: 0;
            color: rgba(148, 163, 184, 0.88);
            line-height: 1.7;
        }

        .status-filter-label {
            margin: 0;
            color: #fde68a;
            font-size: 0.82rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            font-weight: 600;
            text-shadow: 0 0 6px rgba(255, 212, 59, 0.22);
        }

        .status-options {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .status-option {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 14px;
            border-radius: 12px;
            background: rgba(15, 23, 42, 0.72);
            border: 1px solid rgba(148, 163, 184, 0.22);
            transition: border-color 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
            clip-path: polygon(0 0, 95% 0, 100% 32%, 100% 100%, 5% 100%, 0 68%);
        }

        .status-option input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: #ffd43b;
        }

        .status-option span {
            font-size: 0.9rem;
        }

        .status-option[data-active="true"] {
            box-shadow: 0 0 0 3px rgba(255, 212, 59, 0.12);
        }

        .status-option[data-status="offen"][data-active="true"] {
            background: rgba(127, 29, 29, 0.42);
            border-color: rgba(248, 113, 113, 0.48);
            color: #fee2e2;
        }

        .status-option[data-status="in_bearbeitung"][data-active="true"] {
            background: rgba(120, 53, 15, 0.4);
            border-color: rgba(250, 204, 21, 0.42);
            color: #fef3c7;
        }

        .status-option[data-status="geschlossen"][data-active="true"],
        .status-option[data-status="geschlossen_kunde"][data-active="true"] {
            background: rgba(20, 83, 45, 0.38);
            border-color: rgba(74, 222, 128, 0.42);
            color: #dcfce7;
        }

        .dashboard-actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }

        .dashboard-actions .btn-primary,
        .dashboard-empty-state .btn-primary {
            white-space: nowrap;
            background: linear-gradient(135deg, rgba(255, 212, 59, 0.95), rgba(255, 123, 0, 0.94));
            color: #111827 !important;
            box-shadow: 0 18px 40px rgba(255, 183, 3, 0.2);
        }

        .dashboard-actions .btn-primary:hover,
        .dashboard-empty-state .btn-primary:hover {
            box-shadow: 0 22px 46px rgba(255, 183, 3, 0.26);
        }

        .dashboard-actions .btn-ghost {
            white-space: nowrap;
            border-color: rgba(255, 212, 59, 0.2) !important;
            background: rgba(15, 23, 42, 0.6);
            color: #f8fafc !important;
        }

        .dashboard-actions .btn-ghost:hover {
            border-color: rgba(255, 212, 59, 0.34) !important;
            background: rgba(255, 212, 59, 0.1);
        }

        .ticket-section-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 24px;
        }

        .ticket-count-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 14px;
            background: linear-gradient(180deg, rgba(255, 212, 59, 0.12), rgba(15, 23, 42, 0.72));
            border: 1px solid rgba(255, 212, 59, 0.22);
            color: #fde68a;
            font-size: 0.82rem;
            font-weight: 600;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            clip-path: polygon(0 0, 94% 0, 100% 32%, 100% 100%, 6% 100%, 0 68%);
            box-shadow: 0 12px 24px rgba(255, 183, 3, 0.08);
        }

        .customer-dashboard .portal-table-wrapper {
            border: 1px solid rgba(255, 212, 59, 0.14);
            background: linear-gradient(180deg, rgba(13, 18, 30, 0.92), rgba(9, 13, 24, 0.88));
            box-shadow: inset 0 1px 0 rgba(255,255,255,0.02);
        }

        .customer-dashboard .portal-table th {
            color: #fde68a;
            text-shadow: 0 0 6px rgba(255, 212, 59, 0.18);
        }

        .customer-ticket-table td,
        .customer-ticket-table th {
            vertical-align: top;
        }

        .customer-ticket-table {
            table-layout: fixed;
            width: 100%;
        }

        .customer-ticket-table th:nth-child(1),
        .customer-ticket-table td:nth-child(1) {
            width: 5.2rem;
            white-space: nowrap;
        }

        .customer-ticket-table th:nth-child(2),
        .customer-ticket-table td:nth-child(2) {
            width: 44%;
            max-width: 0;
        }

        .customer-ticket-table th:nth-child(3),
        .customer-ticket-table td:nth-child(3),
        .customer-ticket-table th:nth-child(4),
        .customer-ticket-table td:nth-child(4),
        .customer-ticket-table th:nth-child(5),
        .customer-ticket-table td:nth-child(5),
        .customer-ticket-table th:nth-child(6),
        .customer-ticket-table td:nth-child(6) {
            padding-left: 10px;
            padding-right: 10px;
        }

        .ticket-id {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 62px;
            padding: 8px 12px;
            background: linear-gradient(180deg, rgba(255, 212, 59, 0.12), rgba(15, 23, 42, 0.74));
            border: 1px solid rgba(255, 212, 59, 0.22);
            color: #f8fafc;
            font-weight: 600;
            white-space: nowrap;
            clip-path: polygon(0 0, 92% 0, 100% 34%, 100% 100%, 8% 100%, 0 66%);
            box-shadow: 0 10px 20px rgba(255, 183, 3, 0.08);
        }

        .ticket-problem {
            display: grid;
            gap: 8px;
            min-width: 0;
            width: 100%;
        }

        .ticket-problem__title {
            display: block;
            width: 100%;
            color: #f8fafc;
            line-height: 1.55;
            white-space: normal;
            word-break: break-word;
            overflow-wrap: anywhere;
            hyphens: auto;
        }

        .ticket-problem__meta {
            display: inline-flex;
            flex-wrap: wrap;
            gap: 8px 12px;
            color: rgba(148, 163, 184, 0.82);
            font-size: 0.86rem;
        }

        .ticket-problem__meta span {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .ticket-date {
            white-space: nowrap;
            color: rgba(226, 232, 240, 0.88);
        }

        .status-chip {
            display: inline-block;
            font-size: 0.95rem;
            font-weight: 700;
            letter-spacing: 0.02em;
            white-space: nowrap;
        }

        .priority-chip {
            display: inline-block;
            font-size: 0.92rem;
            font-weight: 700;
            letter-spacing: 0.02em;
            white-space: nowrap;
        }

        .status-chip--offen {
            color: #ff6b6b;
            text-shadow: 0 0 12px rgba(255, 107, 107, 0.9), 0 0 24px rgba(255, 107, 107, 0.45);
        }

        .status-chip--bearbeitung {
            color: #ffd84d;
            text-shadow: 0 0 12px rgba(255, 216, 77, 0.9), 0 0 24px rgba(255, 216, 77, 0.4);
        }

        .status-chip--fertig {
            color: #4ade80;
            text-shadow: 0 0 12px rgba(74, 222, 128, 0.9), 0 0 24px rgba(74, 222, 128, 0.4);
        }

        .priority-chip--hoch,
        .priority-chip--kritisch {
            color: #ff6b6b;
            text-shadow: 0 0 10px rgba(255, 107, 107, 0.85), 0 0 20px rgba(255, 107, 107, 0.4);
        }

        .priority-chip--mittel {
            color: #ffd84d;
            text-shadow: 0 0 10px rgba(255, 216, 77, 0.85), 0 0 20px rgba(255, 216, 77, 0.38);
        }

        .priority-chip--niedrig,
        .priority-chip--standard,
        .priority-chip--wartung {
            color: #4ade80;
            text-shadow: 0 0 10px rgba(74, 222, 128, 0.85), 0 0 20px rgba(74, 222, 128, 0.38);
        }

        .customer-ticket-table tbody tr[data-status="offen"] {
            background: linear-gradient(180deg, rgba(52, 17, 28, 0.34), rgba(16, 18, 28, 0.9));
            box-shadow: inset 4px 0 0 rgba(248, 113, 113, 0.92), inset 0 0 0 1px rgba(248, 113, 113, 0.14);
        }

        .customer-ticket-table tbody tr[data-status="in_bearbeitung"] {
            background: linear-gradient(180deg, rgba(73, 44, 6, 0.3), rgba(16, 18, 28, 0.9));
            box-shadow: inset 4px 0 0 rgba(250, 204, 21, 0.9), inset 0 0 0 1px rgba(250, 204, 21, 0.1);
        }

        .customer-ticket-table tbody tr[data-status="geschlossen"],
        .customer-ticket-table tbody tr[data-status="geschlossen_kunde"] {
            background: linear-gradient(180deg, rgba(18, 47, 25, 0.3), rgba(16, 18, 28, 0.9));
            box-shadow: inset 4px 0 0 rgba(74, 222, 128, 0.88), inset 0 0 0 1px rgba(74, 222, 128, 0.08);
        }

        .customer-ticket-table tbody tr:hover {
            background: linear-gradient(180deg, rgba(255, 212, 59, 0.08), rgba(18, 22, 34, 0.92));
        }

        .ticket-actions {
            display: inline-flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .ticket-action {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 42px;
            height: 42px;
            text-decoration: none;
            border: 1px solid transparent;
            transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
            background: rgba(255, 255, 255, 0.04);
            clip-path: polygon(0 0, 92% 0, 100% 34%, 100% 100%, 8% 100%, 0 66%);
        }

        .ticket-action .icon {
            width: 1rem;
            height: 1rem;
        }

        .ticket-action--details {
            color: #f8fafc;
            background: rgba(255, 255, 255, 0.05);
            border-color: rgba(255, 212, 59, 0.18);
            box-shadow: 0 0 16px rgba(255, 212, 59, 0.08);
        }

        .ticket-action--edit {
            color: #ffd84d;
            background: rgba(255, 216, 77, 0.12);
            border-color: rgba(255, 216, 77, 0.26);
            box-shadow: 0 0 16px rgba(255, 216, 77, 0.12);
        }

        .ticket-action:hover {
            transform: translateY(-1px);
        }

        .ticket-action--details:hover {
            box-shadow: 0 0 22px rgba(255, 212, 59, 0.16);
        }

        .ticket-action--edit:hover {
            box-shadow: 0 0 22px rgba(255, 216, 77, 0.24);
        }

        .dashboard-empty-state {
            display: grid;
            gap: 18px;
            justify-items: center;
            padding: 40px 28px;
            text-align: center;
            color: rgba(148, 163, 184, 0.82);
            font-size: 1rem;
            background: linear-gradient(180deg, rgba(14, 20, 34, 0.78), rgba(9, 13, 24, 0.76));
            border: 1px solid rgba(255, 212, 59, 0.12);
            clip-path: polygon(0 0, 97% 0, 100% 18%, 100% 100%, 3% 100%, 0 82%);
        }

        .dashboard-empty-state strong {
            color: #f8fafc;
            font-size: 1.15rem;
        }

        .dashboard-empty-state p {
            margin: 0;
            max-width: 52ch;
            line-height: 1.7;
        }

        .dashboard-empty-state .btn-primary {
            margin-top: 4px;
        }

        @media (max-width: 980px) {
            .dashboard-hero {
                grid-template-columns: 1fr;
            }

            .dashboard-insight-grid {
                grid-template-columns: 1fr;
            }

            .dashboard-toolbar {
                grid-template-columns: 1fr;
            }

            .dashboard-actions {
                justify-content: flex-start;
            }
        }

        @media (max-width: 760px) {
            .customer-ticket-table th:nth-child(4),
            .customer-ticket-table td:nth-child(4) {
                display: none;
            }
        }

        @media (max-width: 680px) {
            .customer-ticket-table th:nth-child(5),
            .customer-ticket-table td:nth-child(5) {
                display: none;
            }

            .status-options {
                flex-direction: column;
            }

            .status-option {
                width: 100%;
                justify-content: space-between;
            }

            .ticket-actions {
                width: 100%;
                justify-content: flex-start;
            }

            .dashboard-actions {
                width: 100%;
            }

            .dashboard-actions a {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
HTML;

require_once __DIR__ . '/inc/customer_portal_layout.php';

customer_portal_layout_start(
    'Dashboard – helsystem',
    'Kundenportal',
    [],
    $dashboardStyles,
    'customer-dashboard',
    'dashboard'
);

customer_portal_render_nav();

if ($meldung): ?>
    <section class="panel">
        <div class="admin-alert admin-alert--success"><?= htmlspecialchars($meldung, ENT_QUOTES, 'UTF-8') ?></div>
    </section>
<?php endif; ?>

<?php if ($fehler): ?>
    <section class="panel">
        <div class="admin-alert admin-alert--error"><?= htmlspecialchars($fehler, ENT_QUOTES, 'UTF-8') ?></div>
    </section>
<?php endif; ?>

<section class="panel panel--flat portal-summary">
    <div class="summary-grid">
        <?php foreach ($summaryCards as $card): ?>
            <div class="summary-card <?= htmlspecialchars($card['class'], ENT_QUOTES, 'UTF-8') ?>">
                <div class="card-header">
                    <div class="card-header-main">
                        <?= portal_icon_svg($card['icon'], 'icon card-icon') ?>
                        <span class="label"><?= htmlspecialchars($card['label'], ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <span class="value"><?= htmlspecialchars($card['value'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <span class="trend"><?= htmlspecialchars($card['trend'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="panel panel--flat">
    <form method="get" class="portal-form" data-auto-submit="true">
        <div class="dashboard-toolbar">
            <div class="status-filter-copy">
                <div class="status-options">
                    <?php foreach ($statusLabels as $statusValue => $statusLabel):
                        $isChecked = in_array($statusValue, $selectedStatuses, true);
                    ?>
                        <label class="status-option" data-status="<?= htmlspecialchars($statusValue, ENT_QUOTES, 'UTF-8') ?>" data-active="<?= $isChecked ? 'true' : 'false' ?>">
                            <input type="checkbox" name="status[]" value="<?= htmlspecialchars($statusValue, ENT_QUOTES, 'UTF-8') ?>" <?= $isChecked ? 'checked' : '' ?>>
                            <span><?= htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="dashboard-actions">
                <a href="ticket_erstellen.php" class="btn-primary">
                    <?= portal_icon_svg('ticket') ?>
                    <span>Neues Ticket</span>
                </a>
                <a href="profile.php" class="btn-ghost">
                    <?= portal_icon_svg('users') ?>
                    <span>Profil</span>
                </a>
            </div>
        </div>
    </form>
</section>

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
    });
</script>

<section class="panel">
    <div class="ticket-section-header">
        <div class="panel-header">
            <h2 class="panel-header__title">
                <?= portal_icon_svg('ticket', 'icon heading-icon') ?>
                <span>Ihre Tickets</span>
            </h2>
        </div>
        <span class="ticket-count-badge"><?= portal_icon_svg('folder') ?><span><?= htmlspecialchars((string) $ticketTotal, ENT_QUOTES, 'UTF-8') ?> Einträge</span></span>
    </div>

    <div class="portal-table-wrapper">
        <?php if (count($tickets) > 0): ?>
            <table class="portal-table customer-ticket-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Problem</th>
                        <th>Priorität</th>
                        <th>Status</th>
                        <th>Erstellt am</th>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $statusChipConfig = [
                        'offen' => ['class' => 'status-chip--offen', 'label' => 'Offen'],
                        'in_bearbeitung' => ['class' => 'status-chip--bearbeitung', 'label' => 'Bearbeitung'],
                        'geschlossen' => ['class' => 'status-chip--fertig', 'label' => 'Fertig'],
                        'geschlossen_kunde' => ['class' => 'status-chip--fertig', 'label' => 'Fertig'],
                    ];
                    ?>
                    <?php foreach ($tickets as $ticket): ?>
                        <?php
                            $priorityValue = strtolower((string) ($ticket['prioritaet'] ?? 'standard'));
                            $priorityClass = 'priority-chip--' . ($priorityValue !== '' ? $priorityValue : 'standard');
                            $priorityLabel = $priorityValue !== '' ? ucfirst($priorityValue) : 'Standard';
                            $statusValue = (string) ($ticket['status'] ?? 'geschlossen');
                            $statusMeta = $statusChipConfig[$statusValue] ?? [
                                'class' => 'status-chip--fertig',
                                'label' => $statusValue !== '' ? ucfirst(str_replace('_', ' ', $statusValue)) : 'Unbekannt',
                            ];
                            $creatorName = trim((string) ($ticket['ersteller_name'] ?? 'Unbekannt'));
                            $deviceName = trim((string) ($ticket['pc_name'] ?? 'Nicht angegeben'));
                            $problemText = trim((string) ($ticket['beschreibung'] ?? ''));
                            $problemPreview = $problemText !== '' ? $problemText : 'Keine Beschreibung hinterlegt.';
                            $createdAtDisplay = format_dashboard_datetime($ticket['created_at'] ?? null);
                        ?>
                        <tr data-status="<?= htmlspecialchars($statusValue, ENT_QUOTES, 'UTF-8') ?>">
                            <td><span class="ticket-id">#<?= htmlspecialchars((string) $ticket['id'], ENT_QUOTES, 'UTF-8') ?></span></td>
                            <td>
                                <div class="ticket-problem">
                                    <div class="ticket-problem__title"><?= htmlspecialchars($problemPreview, ENT_QUOTES, 'UTF-8') ?></div>
                                    <div class="ticket-problem__meta">
                                        <span><?= portal_icon_svg('users') ?>Ersteller: <?= htmlspecialchars($creatorName, ENT_QUOTES, 'UTF-8') ?></span>
                                        <span><?= portal_icon_svg('business') ?>Gerät: <?= htmlspecialchars($deviceName, ENT_QUOTES, 'UTF-8') ?></span>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="priority-chip <?= htmlspecialchars($priorityClass, ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($priorityLabel, ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                            <td>
                                <span class="status-chip <?= htmlspecialchars($statusMeta['class'], ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($statusMeta['label'], ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                            <td class="ticket-date"><?= htmlspecialchars($createdAtDisplay, ENT_QUOTES, 'UTF-8') ?></td>
                            <td>
                                <div class="ticket-actions">
                                    <a href="ticket_details.php?id=<?= htmlspecialchars((string) $ticket['id'], ENT_QUOTES, 'UTF-8') ?>" class="ticket-action ticket-action--details" aria-label="Ticketdetails anzeigen" title="Ticketdetails anzeigen">
                                        <?= portal_icon_svg('file-text', 'icon') ?>
                                    </a>
                                    <?php if ($statusValue === 'offen'): ?>
                                        <a href="ticket_edit.php?id=<?= htmlspecialchars((string) $ticket['id'], ENT_QUOTES, 'UTF-8') ?>" class="ticket-action ticket-action--edit" aria-label="Ticket bearbeiten" title="Ticket bearbeiten">
                                            <?= portal_icon_svg('edit', 'icon') ?>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <div class="dashboard-empty-state">
                <strong>Im Moment sind noch keine Tickets vorhanden.</strong>
                <p>Wenn gerade ein neues Thema ansteht, können Sie direkt aus dem Dashboard ein Ticket anlegen und den Verlauf anschließend hier verfolgen.</p>
                <a href="ticket_erstellen.php" class="btn-primary">
                    <?= portal_icon_svg('ticket') ?>
                    <span>Erstes Ticket erstellen</span>
                </a>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php customer_portal_layout_end();
