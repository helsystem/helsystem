<?php
session_start();

require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/invoices_fs.php';

$page_title = 'Rechnungsübersicht – helsystem';
$page_path_prefix = '../';
$suppress_nav = true;
$body_class = 'mail-auth-page invoices-view';
$hide_logo = true;
$additional_css = ['/mail/assets/app.css?v=1'];
$additional_head_html = '<style>
    body.mail-auth-page {
        font-family: "Ubuntu", sans-serif;
        background: radial-gradient(circle at 20% 20%, rgba(14, 165, 233, 0.12), transparent 35%),
                    radial-gradient(circle at 80% 10%, rgba(56, 189, 248, 0.14), transparent 45%),
                    linear-gradient(160deg, #020617 0%, #0b1120 100%);
        color: #e2e8f0;
    }

    body.mail-auth-page .logo-container {
        display: none;
    }

    body.mail-auth-page .container {
        width: 100%;
        max-width: none;
        padding: 0;
        margin: 0;
        background: transparent;
    }

    .secure-check {
        min-height: 100vh;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 56px 24px 64px;
    }

    .secure-check__panel {
        width: min(440px, 100%);
        background: rgba(15, 23, 42, 0.92);
        border-radius: 18px;
        border: 1px solid rgba(148, 163, 184, 0.12);
        box-shadow: 0 30px 60px -40px rgba(15, 118, 110, 0.6);
        padding: 36px;
        display: grid;
        gap: 20px;
        text-align: left;
    }

    .secure-check__title {
        margin: 0;
        font-size: 1.6rem;
        font-weight: 600;
        color: #fff;
    }

    .secure-check__intro {
        margin: 0;
        color: #94a3b8;
        font-size: 0.95rem;
    }

    .secure-check__message {
        padding: 0;
        border: none;
        background: transparent;
        font-size: 0.92rem;
    }

    .secure-check__message--error {
        color: #fca5a5;
    }

    .secure-check__message--success {
        color: #a7f3d0;
    }

    .secure-form {
        display: grid;
        gap: 16px;
    }

    .secure-check__label {
        font-weight: 500;
        color: rgba(226, 232, 240, 0.9);
    }

    .secure-form__actions {
        display: flex;
        gap: 12px;
        flex-wrap: wrap;
    }

    .secure-form__actions button {
        flex: 1 1 160px;
        justify-content: center;
        background: rgba(15, 23, 42, 0.6);
        color: #e2e8f0;
        border: 1px solid rgba(148, 163, 184, 0.18);
        border-radius: 12px;
        padding: 10px 18px;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        cursor: pointer;
        transition: background 0.2s ease, transform 0.2s ease;
    }

    .secure-form__actions button:hover {
        background: rgba(30, 41, 59, 0.92);
        transform: translateY(-1px);
    }

    .secure-check__back-link {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        justify-content: center;
        text-decoration: none;
        background: rgba(15, 23, 42, 0.6);
        color: #e2e8f0;
        border: 1px solid rgba(148, 163, 184, 0.18);
        border-radius: 12px;
        padding: 10px 18px;
        transition: background 0.2s ease, transform 0.2s ease;
    }

    .secure-check__back-link:hover {
        background: rgba(30, 41, 59, 0.92);
        transform: translateY(-1px);
    }

    .secure-check__hint {
        color: #94a3b8;
        font-size: 0.85rem;
    }

    .invoices-wrapper {
        width: min(1200px, calc(100% - 48px));
        margin: 42px auto 64px;
        display: grid;
        gap: 28px;
    }

    .invoices-wrapper .panel {
        background: rgba(15, 23, 42, 0.92);
        border-radius: 18px;
        border: 1px solid rgba(148, 163, 184, 0.12);
        box-shadow: 0 30px 60px -40px rgba(15, 118, 110, 0.6);
    }

    .invoices-wrapper .btn-link {
        background: rgba(56, 189, 248, 0.12);
    }

    .invoices-wrapper .btn-link:hover {
        background: rgba(56, 189, 248, 0.22);
    }

    .invoice-empty {
        padding: 24px;
        border-radius: 12px;
        background: rgba(30, 41, 59, 0.72);
        border: 1px dashed rgba(148, 163, 184, 0.24);
        text-align: center;
        color: #94a3b8;
    }

    @media (max-width: 720px) {
        .invoices-wrapper {
            width: calc(100% - 32px);
            margin-top: 28px;
        }

        .secure-check {
            padding: 32px 16px 48px;
        }

        .secure-check__panel {
            padding: 28px 24px;
        }
    }
</style>';

if (!function_exists('icon_svg')) {
    function icon_svg(string $name, string $class = 'icon'): string
    {
        static $icons = [
            'billing'  => '<path d="M8 2h8a2 2 0 0 1 2 2v16l-6-3-6 3V4a2 2 0 0 1 2-2z"></path><path d="M9 8h6"></path><path d="M9 12h6"></path>',
            'back'     => '<path d="M15 18l-6-6 6-6"></path><path d="M9 12h12"></path>',
            'download' => '<path d="M12 3v12"></path><path d="M12 15l4-4"></path><path d="M12 15l-4-4"></path><path d="M5 19h14"></path>',
            'cloud'    => '<path d="M7.5 18a4.5 4.5 0 0 1 0-9 5.5 5.5 0 0 1 10.1-1.9A4 4 0 0 1 20 10a4 4 0 0 1-.5 8H7.5z"></path>',
        ];

        if (!isset($icons[$name])) {
            $name = 'billing';
        }

        $classAttr = htmlspecialchars($class, ENT_QUOTES, 'UTF-8');

        return '<svg class="' . $classAttr . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $icons[$name] . '</svg>';
    }
}

$secure_area = 'invoices';

require_once __DIR__ . '/../inc/header.php';
require_once __DIR__ . '/../inc/secure_check.php';

$access = $_SESSION['invoice_access'] ?? [];
if (!empty($access)) {
    $_SESSION['invoice_access']['expires'] = time() + 3600;
}

$kundeId = (int)($access['kunde_id'] ?? 0);
$invoiceEmail = $access['email'] ?? '';
$accessRole = $access['role'] ?? '';
$kundennummer = '';
$firmenname = '';

if ($kundeId > 0) {
    try {
        $stmt = $pdo->prepare('SELECT login, firmenname FROM firmen WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $kundeId]);
        $firma = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($firma) {
            $kundennummer = trim((string)($firma['login'] ?? ''));
            $firmenname = trim((string)($firma['firmenname'] ?? ''));
        }
    } catch (PDOException $e) {
        $kundennummer = '';
    }
}

if ($kundennummer !== '') {
    $_SESSION['invoice_access']['login'] = $kundennummer;
}

$invoiceFiles = [];
$totalSize = 0;
$latestTimestamp = null;

if ($kundennummer !== '') {
    $invoiceFiles = listPdfFiles($kundennummer);
    $baseDir = safeCustomerFolder($kundennummer);

    foreach ($invoiceFiles as &$file) {
        $filePath = $baseDir . $file['name'];
        $size = is_file($filePath) ? (int) filesize($filePath) : 0;
        $file['size'] = $size;
        $totalSize += $size;

        $created = (int)($file['created'] ?? 0);
        if ($created > 0) {
            $latestTimestamp = $latestTimestamp ? max($latestTimestamp, $created) : $created;
        }
    }
    unset($file);
}

$invoiceCount = count($invoiceFiles);

$formatBytes = static function (int $bytes): string {
    if ($bytes <= 0) {
        return '0 B';
    }

    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $power = min((int) floor(log($bytes, 1024)), count($units) - 1);
    $value = $bytes / pow(1024, $power);

    return sprintf('%.2f %s', $value, $units[$power]);
};

$latestLabel = $latestTimestamp ? date('d.m.Y H:i', $latestTimestamp) : 'Keine Dokumente';
$totalSizeLabel = $invoiceCount > 0 ? $formatBytes($totalSize) : '0 B';

?>

<nav class="navbar">
    <div class="nav-brand"><?= icon_svg('billing', 'icon brand-icon') ?><span>helsystem Rechnungen</span></div>
    <div class="nav-actions">
        <?php if ($invoiceEmail !== ''): ?>
            <span><?= htmlspecialchars($invoiceEmail, ENT_QUOTES, 'UTF-8') ?></span>
        <?php endif; ?>
        <a class="btn-link" href="/login.php"><?= icon_svg('back') ?><span>Zurück</span></a>
    </div>
</nav>

<main class="invoices-wrapper">
    <section class="panel">
        <div class="panel-header">
            <h1 class="with-icon"><?= icon_svg('billing', 'icon heading-icon') ?><span>Rechnungsübersicht</span></h1>
            <p>
                <?php if ($firmenname !== ''): ?>Firma: <strong><?= htmlspecialchars($firmenname, ENT_QUOTES, 'UTF-8') ?></strong><?php endif; ?>
                <?php if ($kundennummer !== ''): ?>&nbsp;·&nbsp;Kundennummer: <strong><?= htmlspecialchars($kundennummer, ENT_QUOTES, 'UTF-8') ?></strong><?php endif; ?>
                <?php if ($accessRole !== ''): ?>&nbsp;·&nbsp;Rolle: <strong><?= htmlspecialchars($accessRole, ENT_QUOTES, 'UTF-8') ?></strong><?php endif; ?>
            </p>
        </div>
        <div class="summary-grid">
            <div class="summary-card">
                <span class="label">Dokumente</span>
                <span class="value"><?= $invoiceCount ?></span>
                <span class="trend">Verfügbare Rechnungs-PDFs</span>
            </div>
            <div class="summary-card">
                <span class="label">Letztes Dokument</span>
                <span class="value"><?= htmlspecialchars($latestLabel, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="trend">Aktualisiert</span>
            </div>
            <div class="summary-card">
                <span class="label">Gesamtgröße</span>
                <span class="value"><?= htmlspecialchars($totalSizeLabel, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="trend">Summe aller Dateien</span>
            </div>
            <div class="summary-card">
                <span class="label">Cloud-Status</span>
                <span class="value"><?= icon_svg('cloud', 'icon heading-icon') ?></span>
                <span class="trend">Download per HTTPS</span>
            </div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-header">
            <h2 class="with-icon"><?= icon_svg('download', 'icon heading-icon') ?><span>Rechnungsdokumente</span></h2>
            <p>Laden Sie Rechnungen sicher als PDF-Dateien herunter.</p>
        </div>
        <?php if (!$invoiceFiles): ?>
            <div class="invoice-empty">Aktuell sind keine Rechnungen verfügbar.</div>
        <?php else: ?>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Rechnung</th>
                            <th>Erstellt am</th>
                            <th>Größe</th>
                            <th>Aktion</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($invoiceFiles as $file): ?>
                            <tr>
                                <td data-label="Rechnung"><strong><?= htmlspecialchars($file['name'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                <td data-label="Erstellt am"><?= !empty($file['created']) ? htmlspecialchars(date('d.m.Y H:i', (int) $file['created']), ENT_QUOTES, 'UTF-8') : '–' ?></td>
                                <td data-label="Größe"><?= htmlspecialchars($formatBytes((int)($file['size'] ?? 0)), ENT_QUOTES, 'UTF-8') ?></td>
                                <td data-label="Aktion">
                                    <a class="btn-link" href="/ts/invoices/download.php?file=<?= rawurlencode($file['name']) ?>">
                                        <?= icon_svg('download') ?><span>Download</span>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>

<?php require_once __DIR__ . '/../inc/footer.php'; ?>
