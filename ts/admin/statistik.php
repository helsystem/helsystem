<?php

declare(strict_types=1);

session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/inc/portal_layout.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$stmt = $pdo->query(
    'SELECT t.id, f.firmenname, t.ersteller_name, t.status, t.created_at, t.updated_at, t.bearbeitungszeit_min
     FROM tickets t
     JOIN firmen f ON t.firma_id = f.id
     WHERE t.bearbeitungszeit_min IS NOT NULL
     ORDER BY t.updated_at DESC'
);
$tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalTickets = count($tickets);
$totalMinutes = 0;
$lastUpdated = null;
foreach ($tickets as $ticket) {
    $totalMinutes += (int) ($ticket['bearbeitungszeit_min'] ?? 0);
    $updatedAt = trim((string) ($ticket['updated_at'] ?? ''));
    if ($updatedAt !== '' && ($lastUpdated === null || strtotime($updatedAt) > strtotime($lastUpdated))) {
        $lastUpdated = $updatedAt;
    }
}
$averageMinutes = $totalTickets > 0 ? (int) round($totalMinutes / $totalTickets) : 0;
$totalHours = number_format($totalMinutes / 60, 1, ',', '.');

$extraHead = <<<'HTML'
<style>
    .stats-page .empty-state {
        padding: 32px 24px;
        text-align: center;
        color: rgba(226, 232, 240, 0.82);
    }

    .stats-page .ticket-status {
        display: inline-flex;
        align-items: center;
        padding: 6px 12px;
        border-radius: 999px;
        border: 1px solid rgba(56, 189, 248, 0.24);
        background: rgba(56, 189, 248, 0.12);
        color: #dbeafe;
        font-size: 0.82rem;
    }
</style>
HTML;

admin_portal_layout_start(
    'Statistik – helsystem',
    'helsystem Ticketsystem',
    'Administrationsbereich',
    [],
    $extraHead,
    'stats-page',
    'activity',
    'helsystem IT Support · Interner Administrationsbereich.'
);
?>
<div class="portal-subnav">
    <?php include __DIR__ . '/inc/nav.php'; ?>
</div>

<section class="panel panel--flat portal-summary">
    <div class="panel-header panel-header--stacked">
        <h1 class="panel-header__title">
            <?= portal_icon_svg('activity', 'icon heading-icon') ?>
            <span>
                <strong>Ticket-Zeiterfassung</strong>
                <small>Erledigte Tickets mit Bearbeitungszeit</small>
            </span>
        </h1>
        <p>Die Statistik ist jetzt visuell auf derselben Preview-2-Schiene wie Dashboard, Kunden- und Ticketflächen.</p>
    </div>

    <div class="summary-grid">
        <article class="summary-card summary-card--highlight">
            <div class="card-header"><?= portal_icon_svg('ticket', 'icon card-icon') ?><span class="label">Tickets</span></div>
            <span class="value"><?= $totalTickets ?></span>
            <span class="trend">Mit erfasster Bearbeitungszeit</span>
        </article>
        <article class="summary-card">
            <div class="card-header"><?= portal_icon_svg('clock', 'icon card-icon') ?><span class="label">Gesamtzeit</span></div>
            <span class="value"><?= $totalHours ?> h</span>
            <span class="trend"><?= $totalMinutes ?> Minuten kumuliert</span>
        </article>
        <article class="summary-card">
            <div class="card-header"><?= portal_icon_svg('activity', 'icon card-icon') ?><span class="label">Ø pro Ticket</span></div>
            <span class="value"><?= $averageMinutes ?> min</span>
            <span class="trend"><?= $lastUpdated ? 'Zuletzt aktualisiert: ' . date('d.m.Y H:i', strtotime($lastUpdated)) : 'Noch keine Zeitdaten' ?></span>
        </article>
    </div>
</section>

<section class="panel">
    <div class="panel-header panel-header--stacked">
        <h2 class="panel-header__title">
            <?= portal_icon_svg('quota', 'icon heading-icon') ?>
            <span>
                <strong>Einzelübersicht</strong>
                <small>Alle Tickets mit Zeitdaten</small>
            </span>
        </h2>
        <p>Inhaltlich unverändert, nur nicht mehr im alten Tabellenmief.</p>
    </div>

    <?php if ($totalTickets > 0): ?>
        <div class="portal-table-wrapper">
            <table class="portal-table">
                <thead>
                    <tr>
                        <th>Ticket</th>
                        <th>Firma</th>
                        <th>Ersteller</th>
                        <th>Status</th>
                        <th>Erstellt</th>
                        <th>Erledigt am</th>
                        <th>Bearbeitungszeit</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tickets as $ticket): ?>
                        <tr>
                            <td>#<?= (int) ($ticket['id'] ?? 0) ?></td>
                            <td><?= htmlspecialchars((string) ($ticket['firmenname'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) ($ticket['ersteller_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><span class="ticket-status"><?= htmlspecialchars((string) ($ticket['status'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span></td>
                            <td><?= !empty($ticket['created_at']) ? htmlspecialchars(date('d.m.Y H:i', strtotime((string) $ticket['created_at'])), ENT_QUOTES, 'UTF-8') : '—' ?></td>
                            <td><?= !empty($ticket['updated_at']) ? htmlspecialchars(date('d.m.Y H:i', strtotime((string) $ticket['updated_at'])), ENT_QUOTES, 'UTF-8') : '—' ?></td>
                            <td><?= (int) ($ticket['bearbeitungszeit_min'] ?? 0) ?> Minuten</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty-state">Es sind noch keine erledigten Tickets mit Zeitangabe vorhanden.</div>
    <?php endif; ?>
</section>

<?php admin_portal_layout_end();
