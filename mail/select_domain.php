<?php
session_start();

require_once __DIR__ . '/config.php';

if (empty($_SESSION['mail_admin_id'])) {
    header('Location: /mail/index.php');
    exit;
}

$domains = $_SESSION['mail_admin_domains'] ?? [];
if (!is_array($domains)) {
    $domains = [];
}
$domains = array_values(array_unique(array_map('strval', $domains)));

if (isset($_GET['reset'])) {
    unset($_SESSION['mail_selected_domain']);
}

if (empty($domains)) {
    header('Location: /mail/index.php');
    exit;
}

if (count($domains) === 1) {
    $_SESSION['mail_selected_domain'] = $domains[0];
    header('Location: /mail/index.php');
    exit;
}

$error = '';
$selected = (string)($_SESSION['mail_selected_domain'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $choice = trim((string)($_POST['mail_domain'] ?? ''));
    if ($choice !== '' && in_array($choice, $domains, true)) {
        $_SESSION['mail_selected_domain'] = $choice;
        header('Location: /mail/index.php');
        exit;
    }
    $error = 'Bitte eine gültige Domain auswählen.';
}

$page_title       = 'Domain auswählen – helsystem';
$page_path_prefix = '/ts/';
$body_class       = ['admin-login-page', 'mail-portal-page'];
$suppress_nav     = true;
$hide_logo        = true;
$additional_css   = ['/design-preview2.css?v=1', '/auth-preview2.css?v=1'];

require_once __DIR__ . '/../ts/inc/header.php';
?>
    <style>
        .mail-portal-page .admin-login__card {
            margin-bottom: 0;
        }

        .mail-portal-page select {
            width: 100%;
            background: rgba(12, 14, 26, 0.88);
            border: 1px solid rgba(255, 215, 120, 0.28);
            border-radius: 14px;
            color: #f6f0ff;
            padding: 12px 16px;
            font-size: 1rem;
            appearance: none;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .mail-portal-page select:focus {
            outline: none;
            border-color: rgba(255, 213, 102, 0.65);
            box-shadow: 0 0 0 2px rgba(255, 213, 102, 0.25);
        }

        .mail-portal-page .mail-domain-actions {
            display: flex;
            flex-direction: column;
            gap: 18px;
        }

        .mail-portal-page .mail-domain-actions button {
            align-self: stretch;
        }
    </style>

    <div class="admin-dashboard admin-login-screen mail-domain-screen">
        <h1 class="admin-heading admin-heading--login">
            <span class="material-symbols-outlined" aria-hidden="true">dns</span>
            Domain wählen
        </h1>

        <div class="admin-login__card">
            <p class="admin-login__intro">
                Wähle die Domain aus, für die du Postfächer und Einstellungen im Mail-Portal bearbeiten möchtest.
            </p>

            <?php if ($error): ?>
                <div class="form-message form-message--error" role="alert">
                    <span class="material-symbols-outlined" aria-hidden="true">error</span>
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <form method="post" class="admin-login__form mail-domain-actions">
                <label for="mail_domain">Verfügbare Domains</label>
                <select name="mail_domain" id="mail_domain" required>
                    <option value="" disabled <?= $selected === '' ? 'selected' : '' ?>>Bitte Domain auswählen</option>
                    <?php foreach ($domains as $domain): ?>
                        <option value="<?= htmlspecialchars($domain, ENT_QUOTES, 'UTF-8') ?>" <?= $selected === $domain ? 'selected' : '' ?>>
                            <?= htmlspecialchars($domain, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="btn admin-login__submit">
                    <span class="material-symbols-outlined" aria-hidden="true">check_circle</span>
                    Fortfahren
                </button>
            </form>
        </div>
    </div>

<?php require_once __DIR__ . '/../ts/inc/footer.php'; ?>
