<?php
session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/inc/portal_layout.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$firma_id = $_GET['firma_id'] ?? '';
$start_date = $_GET['start_date'] ?? '';
$end_date = $_GET['end_date'] ?? '';

$bedingungen = [];
$params = [];
if ($firma_id !== '') {
    $bedingungen[] = 't.firma_id = :firma_id';
    $params[':firma_id'] = $firma_id;
}
if ($start_date !== '') {
    $bedingungen[] = 'l.zeitpunkt >= :start_date';
    $params[':start_date'] = $start_date . ' 00:00:00';
}
if ($end_date !== '') {
    $bedingungen[] = 'l.zeitpunkt <= :end_date';
    $params[':end_date'] = $end_date . ' 23:59:59';
}

$sql = "
    SELECT t.id, f.firmenname, t.beschreibung, l.kommentar, l.zeitpunkt
    FROM ticket_logs l
    JOIN tickets t ON l.ticket_id = t.id
    JOIN firmen f ON t.firma_id = f.id
    WHERE l.nach_status IN ('geschlossen','geschlossen_kunde')
      AND l.kommentar LIKE '%Bearbeitungszeit:%'
";
if ($bedingungen) {
    $sql .= ' AND ' . implode(' AND ', $bedingungen);
}
$sql .= ' ORDER BY l.zeitpunkt DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$eintraege = $stmt->fetchAll(PDO::FETCH_ASSOC);

$firmen_stmt = $pdo->query('SELECT id, firmenname FROM firmen ORDER BY firmenname');
$firmen = $firmen_stmt->fetchAll(PDO::FETCH_ASSOC);

$labels = [];
$chartData = [];
foreach ($eintraege as &$eintrag) {
    preg_match('/Bearbeitungszeit:\\s*([^\\n]+)/i', $eintrag['kommentar'], $matches);
    $zeitText = isset($matches[1]) ? trim($matches[1]) : '-';
    $eintrag['zeit_text'] = $zeitText;
    preg_match('/(\\d+)/', $zeitText, $numMatch);
    $labels[] = '#' . $eintrag['id'];
    $chartData[] = isset($numMatch[1]) ? (int) $numMatch[1] : 0;
}
unset($eintrag);

$page_title = 'Zeiterfassungs-Statistik – helsystem';

$extraHead = "<script src=\"https://cdn.jsdelivr.net/npm/chart.js\"></script>";

admin_portal_layout_start(
    $page_title,
    'helsystem Ticketsystem',
    'Auswertungen',
    [],
    $extraHead
);
?>
    <div class="portal-subnav">
        <?php include __DIR__ . '/inc/nav.php'; ?>
    </div>

    <section class="panel">
        <div class="panel-header__title">
            <?= portal_icon_svg('dashboard', 'icon heading-icon') ?>
            <span>Bearbeitungszeiten filtern</span>
        </div>
        <form method="get" class="filter-grid">
            <div>
                <label for="firma_id">Kunde</label>
                <select name="firma_id" id="firma_id">
                    <option value="">Alle</option>
                    <?php foreach ($firmen as $firma): ?>
                        <option value="<?= (int) $firma['id'] ?>" <?= ($firma_id === (string) $firma['id']) ? 'selected' : '' ?>><?= htmlspecialchars($firma['firmenname'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="start_date">Von</label>
                <input type="date" id="start_date" name="start_date" value="<?= htmlspecialchars($start_date, ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div>
                <label for="end_date">Bis</label>
                <input type="date" id="end_date" name="end_date" value="<?= htmlspecialchars($end_date, ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn-primary">
                    <?= portal_icon_svg('filter', 'icon') ?>
                    <span>Filtern</span>
                </button>
                <a href="<?= htmlspecialchars($_SERVER['PHP_SELF'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="btn-ghost">
                    <?= portal_icon_svg('x-circle', 'icon') ?>
                    <span>Zurücksetzen</span>
                </a>
            </div>
        </form>
    </section>

    <section class="panel">
        <div class="panel-header__title">
            <?= portal_icon_svg('clock', 'icon heading-icon') ?>
            <span>Auswertung</span>
        </div>
        <div class="portal-table-wrapper">
            <table class="portal-table">
                <thead>
                    <tr>
                        <th>Ticket</th>
                        <th>Firma</th>
                        <th>Beschreibung</th>
                        <th>Bearbeitungszeit</th>
                        <th>Datum</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($eintraege): ?>
                        <?php foreach ($eintraege as $eintrag): ?>
                            <tr>
                                <td>#<?= htmlspecialchars($eintrag['id'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($eintrag['firmenname'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($eintrag['beschreibung'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($eintrag['zeit_text'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($eintrag['zeitpunkt'], ENT_QUOTES, 'UTF-8') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5">Keine Einträge gefunden.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel chart-panel">
        <div class="panel-header__title">
            <?= portal_icon_svg('dashboard', 'icon heading-icon') ?>
            <span>Bearbeitungszeiten (Minuten)</span>
        </div>
        <div class="chart-container">
            <canvas id="zeitChart"></canvas>
        </div>
    </section>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const ctx = document.getElementById('zeitChart');
            if (!ctx || typeof Chart === 'undefined') {
                return;
            }

            const chart = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: <?= json_encode($labels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                    datasets: [{
                        label: 'Bearbeitungszeit (Minuten)',
                        data: <?= json_encode($chartData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                        backgroundColor: 'rgba(56, 189, 248, 0.45)',
                        borderColor: 'rgba(56, 189, 248, 0.9)',
                        borderWidth: 1.5,
                        borderRadius: 6,
                    }],
                },
                options: {
                    plugins: {
                        legend: {
                            labels: {
                                color: '#e2e8f0',
                                font: {
                                    family: 'Ubuntu, sans-serif',
                                },
                            },
                        },
                    },
                    scales: {
                        x: {
                            ticks: {
                                color: '#94a3b8',
                                font: {
                                    family: 'Ubuntu, sans-serif',
                                },
                            },
                            grid: {
                                color: 'rgba(148, 163, 184, 0.15)',
                            },
                        },
                        y: {
                            beginAtZero: true,
                            ticks: {
                                color: '#94a3b8',
                                font: {
                                    family: 'Ubuntu, sans-serif',
                                },
                            },
                            grid: {
                                color: 'rgba(148, 163, 184, 0.12)',
                            },
                        },
                    },
                },
            });

            document.addEventListener('portal:theme-change', () => {
                chart.update();
            });
        });
    </script>

<?php admin_portal_layout_end(); ?>
