<?php
session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/lexware.php';
require_once __DIR__ . '/inc/portal_layout.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$customerNumber = trim((string) ($_GET['customer_number'] ?? ''));
$searchTerm = trim((string) ($_GET['search_term'] ?? ''));
$mode = $_GET['mode'] ?? 'customerNumber';
$mode = in_array($mode, ['customerNumber', 'searchTerm'], true) ? $mode : 'customerNumber';

$response = null;
$requestPath = '';
$error = '';

if (!lexware_is_configured()) {
    $error = 'Lexware Office ist nicht konfiguriert.';
} elseif ($customerNumber !== '' || $searchTerm !== '') {
    if ($mode === 'searchTerm') {
        $requestPath = 'contacts?searchTerm=' . rawurlencode($searchTerm);
    } else {
        $requestPath = 'contacts?customerNumber=' . rawurlencode($customerNumber);
    }

    $response = lexware_request('GET', $requestPath);
}

admin_portal_layout_start(
    'Lexware Debug',
    'helsystem',
    'API-Check',
    [
        [
            'href' => 'kunden_liste.php',
            'label' => 'Zur Kundenliste',
            'icon' => 'arrow-left',
        ],
    ]
);
?>

<section class="panel">
    <div class="panel-header">
        <div>
            <h1>Lexware API Debug</h1>
            <p>Testabfrage für Kundennummer oder Suchbegriff. Für eine reine JSON-Antwort nutze <code>lexware_raw.php?path=...&amp;with_meta=1</code>.</p>
        </div>
    </div>

    <?php if ($error !== ''): ?>
        <div class="notice notice--error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <form class="form" method="get">
        <div class="form-row">
            <label for="customer_number">Kundennummer</label>
            <input type="text" name="customer_number" id="customer_number" value="<?php echo htmlspecialchars($customerNumber, ENT_QUOTES, 'UTF-8'); ?>" />
        </div>
        <div class="form-row">
            <label for="search_term">Suchbegriff (optional)</label>
            <input type="text" name="search_term" id="search_term" value="<?php echo htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8'); ?>" />
        </div>
        <div class="form-row">
            <label for="mode">Modus</label>
            <select name="mode" id="mode">
                <option value="customerNumber" <?php echo $mode === 'customerNumber' ? 'selected' : ''; ?>>customerNumber</option>
                <option value="searchTerm" <?php echo $mode === 'searchTerm' ? 'selected' : ''; ?>>searchTerm</option>
            </select>
        </div>
        <button type="submit" class="btn">API-Request senden</button>
    </form>

    <?php if ($requestPath !== ''): ?>
        <div class="notice">
            <strong>Request:</strong>
            <code><?php echo htmlspecialchars($requestPath, ENT_QUOTES, 'UTF-8'); ?></code>
        </div>
    <?php endif; ?>

    <?php if (is_array($response)): ?>
        <div class="panel panel--flat">
            <h2>Antwort</h2>
            <p>Status: <strong><?php echo (int) ($response['status'] ?? 0); ?></strong></p>
            <pre><?php echo htmlspecialchars(json_encode($response['decoded'] ?? $response['body'] ?? null, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?></pre>
        </div>
    <?php endif; ?>
</section>

<?php admin_portal_layout_end(); ?>
