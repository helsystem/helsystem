<?php
// Rechnungszugriff Verwaltung
session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/functions.php';
require_once __DIR__ . '/../inc/invoices_fs.php';
require_once __DIR__ . '/inc/portal_layout.php';

if (empty($_SESSION['lexware_sync_token'])) {
    $_SESSION['lexware_sync_token'] = bin2hex(random_bytes(32));
}

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}
require_once __DIR__ . '/_auth_2fa_guard.php';

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Kundenliste für Dropdown
try {
    $kunden_stmt = $pdo->query("SELECT id, login, firmenname FROM firmen ORDER BY firmenname");
    $kunden = $kunden_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $kunden = [];
}

$kunde_id = isset($_GET['kunde_id']) ? (int)$_GET['kunde_id'] : 0;
$selected_kunde = null;
$kundennummer = '';
$folder_dir = '';
$folder_display = '';

if ($kunde_id) {
    $stmt = $pdo->prepare('SELECT id, login, firmenname FROM firmen WHERE id = :id');
    $stmt->execute(['id' => $kunde_id]);
    $selected_kunde = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($selected_kunde) {
        $kundennummer = $selected_kunde['login'];
        $folder_info = ensureInvoiceFolder($kundennummer);
        $folder_dir = $folder_info['dir'];
        $folder_display = $folder_dir;
        $docRoot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');
        if ($docRoot !== '' && strpos($folder_display, $docRoot) === 0) {
            $folder_display = substr($folder_display, strlen($docRoot));
            $folder_display = '/' . ltrim($folder_display, '/');
        }
        $tsPos = strpos($folder_display, '/ts/');
        if ($tsPos !== false) {
            $folder_display = substr($folder_display, $tsPos);
        }
    }
}

$meldung = '';
$fehler = '';
$lexware_sync_status = $_SESSION['lexware_sync_status'] ?? null;
unset($_SESSION['lexware_sync_status']);

function sendMailSimple($to, $subject, $message) {
    if (function_exists('sendEmail')) {
        // Rechnungszugriff: Absender auf ticket@helsystem.com setzen
        return sendEmail($to, '', $subject, nl2br($message), $message);
    }
    $headers = 'From: ' . (defined('MAIL_FROM_EMAIL') ? MAIL_FROM_EMAIL : 'ticket@helsystem.com') . "\r\n";
    @mail($to, $subject, $message, $headers);
    return true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $kunde_id && hash_equals($csrf_token, $_POST['csrf'] ?? '')) {
    $action = $_POST['action'] ?? '';
    switch ($action) {
        case 'add_email':
            $email = trim($_POST['email'] ?? '');
            $role = $_POST['role'] ?? 'view';
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $fehler = 'Ungültige E-Mail';
                break;
            }
            if (!in_array($role, ['admin','buchhaltung','view'], true)) {
                $fehler = 'Ungültige Rolle';
                break;
            }
            try {
                $existing = $pdo->prepare('SELECT id, access_type FROM invoice_access_emails WHERE kunde_id = :kid AND email = :email LIMIT 1');
                $existing->execute(['kid' => $kunde_id, 'email' => $email]);
                $existingRow = $existing->fetch(PDO::FETCH_ASSOC);
                if ($existingRow && $existingRow['access_type'] !== 'rechnung') {
                    $fehler = 'Diese E-Mail ist für einen anderen Zugriffstyp reserviert.';
                    break;
                }
                $ins = $pdo->prepare(
                    "INSERT INTO invoice_access_emails (kunde_id, email, role, is_active, access_type)
                     VALUES (:kid, :email, :role, 1, 'rechnung')
                     ON DUPLICATE KEY UPDATE role = VALUES(role), is_active = VALUES(is_active)"
                );
                $ins->execute(['kid' => $kunde_id, 'email' => $email, 'role' => $role]);
                $meldung = $ins->rowCount() > 1 ? 'E-Mail aktualisiert' : 'E-Mail hinzugefügt';
            } catch (PDOException $e) {
                $fehler = 'E-Mail konnte nicht gespeichert werden';
            }
            break;
        case 'update_email':
            $id = (int)($_POST['id'] ?? 0);
            $role = $_POST['role'] ?? 'view';
            $is_active = isset($_POST['is_active']) ? 1 : 0;
            if (!in_array($role, ['admin','buchhaltung','view'], true)) {
                $fehler = 'Ungültige Rolle';
                break;
            }
            $upd = $pdo->prepare("UPDATE invoice_access_emails SET role = :role, is_active = :act WHERE id = :id AND kunde_id = :kid AND access_type = 'rechnung'");
            $upd->execute(['role' => $role, 'act' => $is_active, 'id' => $id, 'kid' => $kunde_id]);
            $meldung = 'E-Mail aktualisiert';
            break;
        case 'delete_email':
            $id = (int)($_POST['id'] ?? 0);
            $email = $_POST['email'] ?? '';
            $otp = $pdo->prepare('SELECT COUNT(*) FROM invoice_otp WHERE kunde_id = :kid AND email = :email AND used_at IS NULL');
            $otp->execute(['kid' => $kunde_id, 'email' => $email]);
            if ($otp->fetchColumn() > 0) {
                $fehler = 'Offene OTP vorhanden';
                break;
            }
            $del = $pdo->prepare('DELETE FROM invoice_access_emails WHERE id = :id AND kunde_id = :kid');
            $del->execute(['id' => $id, 'kid' => $kunde_id]);
            $meldung = 'E-Mail gelöscht';
            break;
        case 'test_mail':
            $email = $_POST['test_email'] ?? '';
            if ($email) {
                sendMailSimple($email, 'Rechnungszugriff – Test', 'Wenn diese E-Mail berechtigt ist, erhalten Sie zukünftig einen Sicherheitscode.');
                $meldung = 'Test-Mail gesendet';
            }
            break;
        case 'upload_pdf':
            if (isset($_FILES['pdf']) && is_uploaded_file($_FILES['pdf']['tmp_name'])) {
                if ($_FILES['pdf']['size'] > 20 * 1024 * 1024) {
                    $fehler = 'Datei zu groß';
                    break;
                }
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = finfo_file($finfo, $_FILES['pdf']['tmp_name']);
                finfo_close($finfo);
                $ext = strtolower(pathinfo($_FILES['pdf']['name'], PATHINFO_EXTENSION));
                if ($mime !== 'application/pdf' || $ext !== 'pdf') {
                    $fehler = 'Nur PDF erlaubt';
                    break;
                }
                $name = preg_replace('/[^a-z0-9_\-\.]/i', '_', $_FILES['pdf']['name']);
                $target = safeCustomerFolder($kundennummer) . $name;
                if (move_uploaded_file($_FILES['pdf']['tmp_name'], $target)) {
                    $meldung = 'PDF hochgeladen';
                } else {
                    $fehler = 'Upload fehlgeschlagen';
                }
            }
            break;
        case 'delete_pdf':
            $name = basename($_POST['file'] ?? '');
            if ($name) {
                $dir = safeCustomerFolder($kundennummer);
                $src = $dir . $name;
                $trash = $dir . 'trash/' . $name;
                if (is_file($src)) {
                    rename($src, $trash);
                    $meldung = 'PDF verschoben';
                }
            }
            break;
        case 'disable_2fa':
            $id = (int)($_POST['id'] ?? 0);
            if ($id) {
                $upd = $pdo->prepare('UPDATE invoice_access_emails SET twofa_enabled=0, twofa_method=NULL, twofa_secret=NULL, twofa_confirmed_at=NULL, twofa_last_used_at=NULL WHERE id=:id AND kunde_id=:kid');
                $upd->execute(['id' => $id, 'kid' => $kunde_id]);
                $meldung = '2FA deaktiviert';
            }
            break;
        case 'check_folder':
            ensureInvoiceFolder($kundennummer);
            $meldung = 'Ordner geprüft';
            break;
    }
}

// E-Mails laden
$email_list = [];
if ($kunde_id) {
    $stmt = $pdo->prepare("SELECT * FROM invoice_access_emails WHERE kunde_id = :kid AND access_type = 'rechnung' ORDER BY email");
    $stmt->execute(['kid' => $kunde_id]);
    $email_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// PDFs laden
$pdf_files = $kunde_id ? listPdfFiles($kundennummer) : [];
$per_page = 100;
$page = isset($_GET['p']) ? max(1, (int)$_GET['p']) : 1;
$total_files = count($pdf_files);
$pdf_files = array_slice($pdf_files, ($page-1)*$per_page, $per_page);

$page_title = 'Rechnungszugriff – helsystem';
$page_path_prefix = '../';
$headExtras = <<<'HTML'
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    <style>
        .portal-subnav {
            margin-bottom: 12px;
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

        .filter-field select,
        .filter-field input {
            width: 100%;
            border-radius: 12px;
            background: rgba(15, 23, 42, 0.72);
            border: 1px solid rgba(148, 163, 184, 0.28);
            color: #e2e8f0;
            padding: 10px 14px;
        }

        .filter-field select:focus,
        .filter-field input:focus,
        .invoice-inline-form select:focus,
        .invoice-inline-form input:focus,
        .invoice-test-mail select:focus {
            outline: none;
            border-color: rgba(255, 212, 59, 0.48);
            box-shadow: 0 0 0 3px rgba(255, 212, 59, 0.16);
        }

        .filter-action {
            display: flex;
            justify-content: center;
        }

        .filter-submit {
            background: linear-gradient(135deg, rgba(255, 212, 59, 0.95), rgba(255, 123, 0, 0.94));
            color: #111827;
            border: none;
            border-radius: 14px;
            padding: 12px 20px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            box-shadow: 0 18px 40px rgba(255, 183, 3, 0.2);
            transition: transform 0.2s ease;
        }

        .filter-submit:hover {
            transform: translateY(-1px);
        }

        .filter-submit .icon {
            width: 1.2rem;
            height: 1.2rem;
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

        .sync-form {
            margin-top: 12px;
        }

        .sync-form button {
            display: inline-flex;
            align-items: center;
            gap: 10px;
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

        .invoice-meta {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 18px;
        }

        .invoice-meta__item {
            background: rgba(15, 23, 42, 0.75);
            border: 1px solid rgba(148, 163, 184, 0.18);
            border-radius: 16px;
            padding: 18px 20px;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .invoice-meta__item .label {
            font-size: 0.75rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: rgba(148, 163, 184, 0.75);
        }

        .invoice-meta__item .value {
            font-size: 1.15rem;
            font-weight: 600;
            color: #f8fafc;
            word-break: break-word;
        }

        .invoice-actions {
            margin-top: 20px;
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }

        .invoice-inline-form {
            margin-top: 18px;
        }

        .invoice-inline-form .form-row {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            align-items: flex-end;
        }

        .invoice-inline-form .form-field {
            flex: 1 1 220px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .invoice-inline-form .form-field--actions {
            flex: 0 0 auto;
        }

        .invoice-inline-form input,
        .invoice-inline-form select,
        .invoice-test-mail select,
        .invoice-upload input[type="file"] {
            background: rgba(15, 23, 42, 0.72);
            border: 1px solid rgba(148, 163, 184, 0.28);
            border-radius: 12px;
            padding: 10px 14px;
            color: #e2e8f0;
        }

        .invoice-inline-form label,
        .invoice-test-mail label {
            font-size: 0.78rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: rgba(148, 163, 184, 0.78);
        }

        .invoice-email-table select {
            width: 100%;
            background: rgba(15, 23, 42, 0.72);
            border: 1px solid rgba(148, 163, 184, 0.28);
            border-radius: 12px;
            padding: 8px 12px;
            color: #e2e8f0;
        }

        .invoice-email-table .toggle {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.85rem;
            color: rgba(148, 163, 184, 0.85);
        }

        .invoice-email-table .toggle input {
            accent-color: #f59e0b;
        }

        .invoice-email-table .badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.75rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            background: rgba(255, 212, 59, 0.16);
            color: #fde68a;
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

        .status-pill--success {
            background: rgba(34, 197, 94, 0.18);
            color: #bbf7d0;
        }

        .status-pill--muted {
            background: rgba(148, 163, 184, 0.18);
            color: rgba(148, 163, 184, 0.85);
        }

        .invoice-test-mail {
            margin-top: 28px;
            padding-top: 24px;
            border-top: 1px solid rgba(148, 163, 184, 0.12);
        }

        .invoice-test-mail form {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            align-items: flex-end;
        }

        .invoice-upload {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            align-items: flex-end;
            margin-bottom: 24px;
        }

        .file-input {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 10px 16px;
            border-radius: 14px;
            border: 1px dashed rgba(148, 163, 184, 0.28);
            background: rgba(15, 23, 42, 0.6);
            color: rgba(148, 163, 184, 0.9);
            cursor: pointer;
        }

        .file-input input[type="file"] {
            display: none;
        }

        .pagination {
            margin-top: 20px;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }

        .pagination__item {
            display: inline-flex;
            width: 36px;
            height: 36px;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            border: 1px solid rgba(148, 163, 184, 0.24);
            color: #e2e8f0;
            text-decoration: none;
            transition: background 0.2s ease, color 0.2s ease;
        }

        .pagination__item:hover {
            background: rgba(255, 212, 59, 0.14);
        }

        .pagination__item.is-active {
            background: rgba(255, 212, 59, 0.92);
            border-color: transparent;
            color: #111827;
        }

        .select2-container--default .select2-selection--single {
            background: rgba(15, 23, 42, 0.72);
            border: 1px solid rgba(148, 163, 184, 0.28);
            border-radius: 12px;
            height: 44px;
            display: flex;
            align-items: center;
            padding: 0 12px;
            color: #e2e8f0;
        }

        .select2-container--default .select2-selection--single .select2-selection__arrow b {
            border-color: rgba(148, 163, 184, 0.7) transparent transparent transparent;
        }

        .select2-dropdown {
            background: rgba(15, 23, 42, 0.95);
            border: 1px solid rgba(148, 163, 184, 0.28);
        }

        .select2-results__option {
            color: #e2e8f0;
        }

        @media (max-width: 720px) {
            .filter-grid {
                grid-template-columns: 1fr;
            }

            .filter-action {
                justify-content: flex-start;
            }

            .invoice-inline-form .form-row {
                flex-direction: column;
                align-items: stretch;
            }
        }
    </style>
    <script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js" defer></script>
    <script defer>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.jQuery && window.jQuery.fn.select2) {
                window.jQuery('#kunde_id').select2({
                    width: '100%',
                    placeholder: '-- wählen --'
                });
            }
        });
    </script>
HTML;

admin_portal_layout_start(
    $page_title,
    'helsystem Ticketsystem',
    'Rechnungsverwaltung',
    [],
    $headExtras,
    '',
    'check-shield'
);
?>
    <div class="portal-subnav">
        <?php include __DIR__ . '/inc/nav.php'; ?>
    </div>

    <?php if ($fehler): ?>
        <section class="panel">
            <div class="admin-alert admin-alert--error"><?= htmlspecialchars($fehler, ENT_QUOTES, 'UTF-8') ?></div>
        </section>
    <?php endif; ?>

    <?php if ($meldung): ?>
        <section class="panel">
            <div class="admin-alert admin-alert--success"><?= htmlspecialchars($meldung, ENT_QUOTES, 'UTF-8') ?></div>
        </section>
    <?php endif; ?>

    <?php if ($lexware_sync_status): ?>
        <section class="panel">
            <div class="admin-alert <?= $lexware_sync_status['status'] === 'ok' ? 'admin-alert--success' : 'admin-alert--warning' ?>">
                <?= htmlspecialchars($lexware_sync_status['message'], ENT_QUOTES, 'UTF-8') ?>
                <?php if (!empty($lexware_sync_status['details'])): ?>
                    <ul>
                        <?php foreach ($lexware_sync_status['details'] as $line): ?>
                            <li><?= htmlspecialchars($line, ENT_QUOTES, 'UTF-8') ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="panel">
        <div class="panel-header">
            <h1 class="with-icon">
                <?= portal_icon_svg('check-shield', 'icon heading-icon') ?>
                <span>Rechnungszugriff verwalten</span>
            </h1>
        </div>
        <form method="get" class="portal-form invoice-filter">
            <div class="filter-grid">
                <div class="filter-field">
                    <label for="kunde_id">Kunde</label>
                    <select name="kunde_id" id="kunde_id">
                        <option value="">-- wählen --</option>
                        <?php foreach ($kunden as $k): ?>
                            <option value="<?= (int) $k['id'] ?>" <?= $kunde_id === (int) $k['id'] ? 'selected' : '' ?>>
                                #<?= (int) $k['id'] ?> – <?= htmlspecialchars($k['login'], ENT_QUOTES, 'UTF-8') ?> – <?= htmlspecialchars($k['firmenname'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-action">
                    <button type="submit" class="filter-submit">
                        <?= portal_icon_svg('filter', 'icon') ?>
                        <span>Laden</span>
                    </button>
                </div>
                <?php if ($selected_kunde): ?>
                    <div class="filter-field">
                        <label for="kunde_login">Kundennummer</label>
                        <input type="text" id="kunde_login" value="<?= htmlspecialchars($selected_kunde['login'], ENT_QUOTES, 'UTF-8') ?>" readonly>
                    </div>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <?php if ($selected_kunde): ?>
        <section class="panel">
            <div class="panel-header">
                <h2 class="with-icon">
                    <?= portal_icon_svg('business', 'icon heading-icon') ?>
                    <span>Kundenübersicht</span>
                </h2>
            </div>
            <div class="invoice-meta">
                <div class="invoice-meta__item">
                    <span class="label">Firma</span>
                    <span class="value"><?= htmlspecialchars($selected_kunde['firmenname'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="invoice-meta__item">
                    <span class="label">Kundennummer</span>
                    <span class="value"><?= htmlspecialchars($kundennummer, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="invoice-meta__item">
                    <span class="label">Ordnerpfad</span>
                    <span class="value"><?= htmlspecialchars($folder_display ?: $folder_dir, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            </div>
            <div class="invoice-actions">
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="check_folder">
                    <button type="submit" class="btn-secondary">
                        <?= portal_icon_svg('folder', 'icon') ?>
                        <span>Ordner anlegen/prüfen</span>
                    </button>
                </form>
            </div>
        </section>

        <section class="panel sync-panel">
            <div class="panel-header">
                <h2 class="with-icon">
                    <?= portal_icon_svg('sync', 'icon heading-icon') ?>
                    <span>Lexware-Rechnungen importieren</span>
                </h2>
                <p>Ruft neue Rechnungen direkt aus Lexware ab und legt sie im Kundenordner ab.</p>
            </div>
            <form method="post" action="rechnungen_sync_run.php" class="sync-form">
                <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['lexware_sync_token'], ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="return_to" value="<?= htmlspecialchars($_SERVER['REQUEST_URI'] ?? '/ts/admin/kunden_rechnungszugriff.php', ENT_QUOTES, 'UTF-8') ?>">
                <button class="btn-primary" type="submit">
                    <?= portal_icon_svg('sync', 'icon') ?>
                    <span>Lexware-Rechnungen jetzt abrufen</span>
                </button>
            </form>
        </section>

        <section class="panel">
            <div class="panel-header">
                <h2 class="with-icon">
                    <?= portal_icon_svg('mail-lock', 'icon heading-icon') ?>
                    <span>Berechtigte E-Mails</span>
                </h2>
            </div>
            <form method="post" class="invoice-inline-form">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="add_email">
                <div class="form-row">
                    <div class="form-field">
                        <label for="email_add">E-Mail-Adresse</label>
                        <input type="email" id="email_add" name="email" required placeholder="buchhaltung@example.de">
                    </div>
                    <div class="form-field">
                        <label for="role_add">Rolle</label>
                        <select name="role" id="role_add">
                            <option value="view">view</option>
                            <option value="buchhaltung">buchhaltung</option>
                            <option value="admin">admin</option>
                        </select>
                    </div>
                    <div class="form-field form-field--actions">
                        <button type="submit" class="btn-primary">
                            <?= portal_icon_svg('user-plus', 'icon') ?>
                            <span>Hinzufügen</span>
                        </button>
                    </div>
                </div>
            </form>

            <?php if ($email_list): ?>
                <div class="portal-table-wrapper">
                    <table class="portal-table invoice-email-table">
                        <thead>
                            <tr>
                                <th>E-Mail</th>
                                <th>Einstellungen</th>
                                <th>2FA</th>
                                <th>Aktionen</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($email_list as $row): ?>
                            <tr>
                                <td data-label="E-Mail">
                                    <span class="badge"><?= htmlspecialchars($row['role'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <div><?= htmlspecialchars($row['email'], ENT_QUOTES, 'UTF-8') ?></div>
                                </td>
                                <td data-label="Einstellungen">
                                    <form method="post" class="invoice-inline-form">
                                        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="action" value="update_email">
                                        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                        <div class="form-row">
                                            <div class="form-field">
                                                <label for="role_<?= (int) $row['id'] ?>">Rolle</label>
                                                <select name="role" id="role_<?= (int) $row['id'] ?>">
                                                    <option value="view" <?= $row['role'] === 'view' ? 'selected' : '' ?>>view</option>
                                                    <option value="buchhaltung" <?= $row['role'] === 'buchhaltung' ? 'selected' : '' ?>>buchhaltung</option>
                                                    <option value="admin" <?= $row['role'] === 'admin' ? 'selected' : '' ?>>admin</option>
                                                </select>
                                            </div>
                                            <div class="form-field">
                                                <label class="toggle">
                                                    <input type="checkbox" name="is_active" value="1" <?= $row['is_active'] ? 'checked' : '' ?>>
                                                    <span>Aktiv</span>
                                                </label>
                                            </div>
                                            <div class="form-field form-field--actions">
                                                <button type="submit" class="btn-secondary">
                                                    <?= portal_icon_svg('save', 'icon') ?>
                                                    <span>Speichern</span>
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </td>
                                <td data-label="2FA">
                                    <span class="status-pill <?= ($row['twofa_enabled'] && $row['twofa_secret']) ? 'status-pill--success' : 'status-pill--muted' ?>">
                                        <?= ($row['twofa_enabled'] && $row['twofa_secret']) ? 'aktiv' : 'inaktiv' ?>
                                    </span>
                                </td>
                                <td data-label="Aktionen">
                                    <div class="table-actions">
                                        <?php if ($row['twofa_enabled'] && $row['twofa_secret']): ?>
                                            <a class="btn-secondary" href="user_2fa.php?id=<?= (int) $row['id'] ?>&reset=1">
                                                <?= portal_icon_svg('send', 'icon') ?>
                                                <span>2FA-Reset</span>
                                            </a>
                                            <form method="post" onsubmit="return confirm('2FA deaktivieren?')">
                                                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="action" value="disable_2fa">
                                                <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                                <button type="submit" class="btn-secondary">
                                                    <?= portal_icon_svg('unlock', 'icon') ?>
                                                    <span>2FA aus</span>
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <a class="btn-secondary" href="user_2fa.php?id=<?= (int) $row['id'] ?>">
                                                <?= portal_icon_svg('check-shield', 'icon') ?>
                                                <span>2FA aktivieren</span>
                                            </a>
                                        <?php endif; ?>
                                        <form method="post" onsubmit="return confirm('E-Mail löschen?')">
                                            <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="delete_email">
                                            <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                            <input type="hidden" name="email" value="<?= htmlspecialchars($row['email'], ENT_QUOTES, 'UTF-8') ?>">
                                            <button type="submit" class="btn-danger">
                                                <?= portal_icon_svg('trash', 'icon') ?>
                                                <span>Entfernen</span>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="invoice-test-mail">
                    <h3 class="with-icon">
                        <?= portal_icon_svg('send', 'icon heading-icon') ?>
                        <span>Test-Mail</span>
                    </h3>
                    <form method="post">
                        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="test_mail">
                        <div class="form-row">
                            <div class="form-field">
                                <label for="test_email">Zieladresse</label>
                                <select name="test_email" id="test_email">
                                    <?php foreach ($email_list as $row): if (!$row['is_active']) continue; ?>
                                        <option value="<?= htmlspecialchars($row['email'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($row['email'], ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-field form-field--actions">
                                <button type="submit" class="btn-secondary">
                                    <?= portal_icon_svg('send', 'icon') ?>
                                    <span>Test-Code senden</span>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            <?php else: ?>
                <p class="empty-state">Keine berechtigten E-Mails vorhanden.</p>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-header">
                <h2 class="with-icon">
                    <?= portal_icon_svg('file', 'icon heading-icon') ?>
                    <span>Rechnungsdateien</span>
                </h2>
            </div>
            <form method="post" enctype="multipart/form-data" class="invoice-upload">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="upload_pdf">
                <label class="file-input">
                    <?= portal_icon_svg('upload', 'icon') ?>
                    <span>PDF auswählen (max. 20 MB)</span>
                    <input type="file" name="pdf" accept="application/pdf">
                </label>
                <button type="submit" class="btn-primary">
                    <?= portal_icon_svg('upload', 'icon') ?>
                    <span>Upload starten</span>
                </button>
            </form>

            <?php if ($pdf_files): ?>
                <div class="portal-table-wrapper">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th>Datei</th>
                                <th>Erstellt am</th>
                                <th>Aktionen</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($pdf_files as $pdf): ?>
                            <tr>
                                <td data-label="Datei">
                                    <a href="../invoices/download.php?kunde_id=<?= $kunde_id ?>&file=<?= urlencode($pdf['name']) ?>" class="btn-secondary">
                                        <?= portal_icon_svg('download', 'icon') ?>
                                        <span><?= htmlspecialchars($pdf['name'], ENT_QUOTES, 'UTF-8') ?></span>
                                    </a>
                                </td>
                                <td data-label="Erstellt am"><?= date('d.m.Y H:i', (int) $pdf['created']) ?></td>
                                <td data-label="Aktionen">
                                    <form method="post" onsubmit="return confirm('Datei löschen?')">
                                        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="action" value="delete_pdf">
                                        <input type="hidden" name="file" value="<?= htmlspecialchars($pdf['name'], ENT_QUOTES, 'UTF-8') ?>">
                                        <button type="submit" class="btn-danger">
                                            <?= portal_icon_svg('trash', 'icon') ?>
                                            <span>Entfernen</span>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($total_files > $per_page): ?>
                    <?php $pages = (int) ceil($total_files / $per_page); ?>
                    <nav class="pagination" aria-label="Rechnungsdateien">
                        <?php for ($i = 1; $i <= $pages; $i++): ?>
                            <a class="pagination__item<?= $i === $page ? ' is-active' : '' ?>" href="?kunde_id=<?= $kunde_id ?>&p=<?= $i ?>">
                                <?= $i ?>
                            </a>
                        <?php endfor; ?>
                    </nav>
                <?php endif; ?>
            <?php else: ?>
                <p class="empty-state">Keine Rechnungs-PDFs vorhanden.</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

<?php admin_portal_layout_end(); ?>

