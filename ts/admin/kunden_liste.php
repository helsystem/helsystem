<?php
session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/inc/portal_layout.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$meldung = $_GET['meldung'] ?? '';
$fehler = $_GET['fehler'] ?? '';

function ensureCustomerContractColumns(PDO $pdo): void
{
    $columns = [
        'hat_vertrag' => "ALTER TABLE firmen ADD COLUMN hat_vertrag TINYINT(1) NOT NULL DEFAULT 0 AFTER passwort",
        'vertrag_name' => "ALTER TABLE firmen ADD COLUMN vertrag_name VARCHAR(100) NULL AFTER hat_vertrag",
        'mtl_netto' => "ALTER TABLE firmen ADD COLUMN mtl_netto DECIMAL(10,2) NULL AFTER vertrag_name",
    ];

    foreach ($columns as $column => $sql) {
        $stmt = $pdo->prepare('SHOW COLUMNS FROM firmen LIKE :column');
        $stmt->execute(['column' => $column]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            $pdo->exec($sql);
        }
    }
}

ensureCustomerContractColumns($pdo);

$stmt = $pdo->query('SELECT id, firmenname, login, email, hat_vertrag, mtl_netto FROM firmen ORDER BY firmenname ASC');
$firmen = $stmt->fetchAll();

$page_title = 'Kunden verwalten – helsystem';

$listStyles = <<<'CSS'
<style>
    .contract-status {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 44px;
        font-size: 0.92rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: lowercase;
        padding: 2px 8px;
        border-radius: 4px;
    }

    .contract-status--active {
        color: #86efac;
        text-shadow: 0 0 8px #86efac, 0 0 16px #22c55e;
        background: rgba(134, 239, 172, 0.1);
    }

    .contract-status--inactive {
        color: #fca5a5;
        text-shadow: 0 0 8px #fca5a5, 0 0 16px #ef4444;
        background: rgba(252, 165, 165, 0.1);
    }

    .actions {
        display: inline-flex;
        gap: 4px;
    }

    .table-action {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        border-radius: 6px;
        transition: all 0.2s ease;
    }

    .table-action span {
        display: none;
    }

    .table-action--primary {
        color: #60a5fa;
        text-shadow: 0 0 8px #60a5fa;
    }

    .table-action--primary:hover {
        background: rgba(96, 165, 250, 0.2);
        text-shadow: 0 0 12px #60a5fa, 0 0 20px #3b82f6;
    }

    .table-action--danger {
        color: #f87171;
        text-shadow: 0 0 8px #f87171;
    }

    .table-action--danger:hover {
        background: rgba(248, 113, 113, 0.2);
        text-shadow: 0 0 12px #f87171, 0 0 20px #dc2626;
    }
</style>
CSS;

admin_portal_layout_start(
    $page_title,
    'helsystem Ticketsystem',
    'Kundenverwaltung',
    [],
    $listStyles
);
?>
    <div class="portal-subnav">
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

    <section class="panel">
        <div class="customer-actions">
            <h1 class="panel-header__title">
                <?= portal_icon_svg('users', 'icon heading-icon') ?>
                <span>Kundenübersicht</span>
            </h1>
            <a class="btn-primary" href="kunde_neu.php">
                <?= portal_icon_svg('user-plus', 'icon') ?>
                <span>Kunde anlegen</span>
            </a>
        </div>

        <div class="portal-table-wrapper">
            <table class="portal-table">
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Firmenname</th>
                        <th scope="col">Login</th>
                        <th scope="col">E-Mail</th>
                        <th scope="col">Wartungsvertrag</th>
                        <th scope="col">mtl. netto</th>
                        <th scope="col">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($firmen): ?>
                    <?php foreach ($firmen as $firma): ?>
                        <tr>
                            <td>#<?= htmlspecialchars($firma['id'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($firma['firmenname'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($firma['login'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($firma['email'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td>
                                <?php $hasContract = ((int) ($firma['hat_vertrag'] ?? 0) === 1); ?>
                                <span class="contract-status <?= $hasContract ? 'contract-status--active' : 'contract-status--inactive' ?>">
                                    <?= $hasContract ? 'ja' : 'nein' ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($firma['mtl_netto'])): ?>
                                    <span style="color: #86efac; text-shadow: 0 0 6px #22c55e;">
                                        <?= number_format((float) $firma['mtl_netto'], 2, ',', '.') ?> €
                                    </span>
                                <?php else: ?>
                                    <span style="color: #6b7280;">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="actions">
                                <a class="table-action table-action--primary" href="kunde_bearbeiten.php?id=<?= (int) $firma['id'] ?>" title="Bearbeiten">
                                    <?= portal_icon_svg('edit', 'icon') ?>
                                </a>
                                <a class="table-action table-action--danger" href="kunde_loeschen.php?id=<?= (int) $firma['id'] ?>" onclick="return confirm('Sicher? Alle Tickets dieses Kunden werden ebenfalls gelöscht!');" title="Löschen">
                                    <?= portal_icon_svg('trash', 'icon') ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6">Keine Kunden gefunden.</td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

<?php admin_portal_layout_end(); ?>
