<?php
session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/lexware.php';
require_once __DIR__ . '/inc/portal_layout.php';

ensureLexwareCustomerColumn($pdo);

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$meldung = $_GET['meldung'] ?? '';
$fehler = $_GET['fehler'] ?? '';

$page_title = 'Neuen Kunden anlegen – helsystem';

$formStyles = <<<'CSS'
    .panel-header__title {
        display: inline-flex;
        align-items: center;
        gap: 12px;
    }

    .panel-header__title .heading-icon {
        width: 1.8rem;
        height: 1.8rem;
        color: #38bdf8;
    }

    .customer-form {
        display: grid;
        gap: 18px;
    }

    .customer-form label {
        display: block;
        font-size: 0.85rem;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: rgba(148, 163, 184, 0.75);
        margin-bottom: 6px;
    }

    .customer-form input[type="text"],
    .customer-form input[type="email"],
    .customer-form input[type="password"] {
        width: 100%;
        padding: 12px 14px;
        border-radius: 12px;
        border: 1px solid rgba(148, 163, 184, 0.22);
        background: rgba(15, 23, 42, 0.55);
        color: #e2e8f0;
    }

    .customer-form .checkbox-label {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        margin-top: 6px;
        color: #e2e8f0;
        font-size: 0.92rem;
        text-transform: none;
        letter-spacing: 0;
    }

    .customer-form .checkbox-label input {
        width: 18px;
        height: 18px;
        accent-color: #38bdf8;
    }

    .customer-form input:focus {
        border-color: rgba(56, 189, 248, 0.65);
        outline: none;
    }

    .form-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        margin-top: 12px;
    }

    .btn-primary,
    .btn-ghost {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        padding: 10px 18px;
        border-radius: 14px;
        text-decoration: none;
        font-weight: 600;
        transition: background 0.2s ease, color 0.2s ease, transform 0.2s ease;
    }

    .btn-primary {
        background: linear-gradient(135deg, rgba(56, 189, 248, 0.95), rgba(14, 165, 233, 0.95));
        color: #02111f;
    }

    .btn-primary:hover {
        transform: translateY(-1px);
    }

    .btn-ghost {
        background: rgba(15, 23, 42, 0.6);
        border: 1px solid rgba(148, 163, 184, 0.24);
        color: rgba(226, 232, 240, 0.85);
    }

    .btn-ghost:hover {
        color: #f8fafc;
        border-color: rgba(148, 163, 184, 0.4);
    }
CSS;

admin_portal_layout_start(
    $page_title,
    'helsystem Ticketsystem',
    'Kundenverwaltung',
    [],
    $formStyles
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
        <div class="panel-header__title">
            <?= portal_icon_svg('user-plus', 'icon heading-icon') ?>
            <span>Neuen Kunden anlegen</span>
        </div>

        <form method="post" action="kunde_speichern.php" class="customer-form">
            <div>
                <label for="firmenname">Firmenname</label>
                <input type="text" id="firmenname" name="firmenname" required>
            </div>
            <div>
                <label for="login">Login</label>
                <input type="text" id="login" name="login" required>
            </div>
            <div>
                <label for="lexware_customer_number">Lexware-Kundennummer</label>
                <input type="text" id="lexware_customer_number" name="lexware_customer_number" placeholder="Optionale Kundennummer aus Lexware">
            </div>
            <div>
                <label for="email">E-Mail</label>
                <input type="email" id="email" name="email" required>
            </div>
            <div>
                <label for="passwort">Passwort</label>
                <input type="password" id="passwort" name="passwort" required autocomplete="new-password">
            </div>
            <div>
                <label class="checkbox-label" for="hat_vertrag">
                    <input type="checkbox" id="hat_vertrag" name="hat_vertrag" value="1">
                    Wartungsvertrag aktiv
                </label>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn-primary">
                    <?= portal_icon_svg('save', 'icon') ?>
                    <span>Kunde anlegen</span>
                </button>
                <a class="btn-ghost" href="kunden_liste.php">
                    <?= portal_icon_svg('arrow-left', 'icon') ?>
                    <span>Zurück zur Übersicht</span>
                </a>
            </div>
        </form>
    </section>

<?php admin_portal_layout_end(); ?>
