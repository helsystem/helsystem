<?php
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

session_start();

require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/functions.php';
require_once __DIR__ . '/inc/customer_portal_layout.php';

if (!isset($_SESSION['firma_id']) && isset($_GET['login'])) {
    $login = urlencode($_GET['login']);
    header("Location: index.php?login={$login}");
    exit;
}

if (!isset($_SESSION['firma_id']) || empty($_SESSION['firma_id'])) {
    $_SESSION['error'] = 'Sie müssen eingeloggt sein, um Tickets einzusehen.';
    header('Location: index.php');
    exit;
}

$ticket_id = (int)($_GET['id'] ?? 0);
if ($ticket_id <= 0) {
    $_SESSION['error'] = 'Ungültige Ticket-ID.';
    header('Location: dashboard.php');
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT t.*, f.firmenname FROM tickets t JOIN firmen f ON t.firma_id = f.id WHERE t.id = :id AND t.firma_id = :firma_id LIMIT 1");
    $stmt->execute(['id' => $ticket_id, 'firma_id' => $_SESSION['firma_id']]);
    $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$ticket) {
        $_SESSION['error'] = 'Ticket nicht gefunden oder keine Berechtigung, dieses Ticket einzusehen.';
        header('Location: dashboard.php');
        exit;
    }

    $comments_stmt = $pdo->prepare('SELECT * FROM ticket_kommentare WHERE ticket_id = :ticket_id ORDER BY erstellt_am ASC');
    $comments_stmt->execute(['ticket_id' => $ticket_id]);
    $comments = $comments_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Fehler beim Laden des Tickets/Kommentare in ticket_details.php: ' . $e->getMessage());
    $_SESSION['error'] = 'Ein Datenbankfehler ist aufgetreten. Bitte versuchen Sie es später erneut.';
    header('Location: dashboard.php');
    exit;
}

$meldung = $_SESSION['message'] ?? '';
$fehler = $_SESSION['error'] ?? '';
unset($_SESSION['message'], $_SESSION['error']);

$detailStyles = <<<'HTML'
<style>
    .ticket-details-page .detail-grid {
        display: grid;
        gap: 18px;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    }

    .ticket-details-page .detail-item {
        display: grid;
        gap: 6px;
        padding: 18px;
        border: 1px solid rgba(148, 163, 184, 0.16);
        background: rgba(15, 23, 42, 0.42);
    }

    .ticket-details-page .detail-item strong,
    .ticket-details-page .comments-section h2,
    .ticket-details-page .comments-section h3 {
        font-family: 'Orbitron', sans-serif;
        letter-spacing: .05em;
        text-transform: uppercase;
    }

    .ticket-details-page .detail-item span,
    .ticket-details-page .description-copy,
    .ticket-details-page .comment-item,
    .ticket-details-page .comments-section label {
        color: rgba(226, 232, 240, 0.9);
    }

    .ticket-details-page .description-card,
    .ticket-details-page .comments-section,
    .ticket-details-page .comment-item {
        display: grid;
        gap: 14px;
    }

    .ticket-details-page .comment-item {
        padding: 18px;
        border: 1px solid rgba(148, 163, 184, 0.16);
        background: rgba(15, 23, 42, 0.42);
    }

    .ticket-details-page .comment-meta,
    .ticket-details-page .attachment-note {
        color: var(--portal-muted);
        font-size: 0.92rem;
    }

    .ticket-details-page .ticket-actions,
    .ticket-details-page .comment-form-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
    }

    .ticket-details-page .ticket-form textarea {
        min-height: 180px;
    }

    .ticket-details-page .status-chip,
    .ticket-details-page .priority-chip {
        display: inline-block;
        font-size: 0.92rem;
        font-weight: 700;
        letter-spacing: 0.02em;
        white-space: nowrap;
    }

    .ticket-details-page .status-chip--offen { color: #ff6b6b; text-shadow: 0 0 10px rgba(255, 107, 107, 0.85), 0 0 20px rgba(255, 107, 107, 0.4); }
    .ticket-details-page .status-chip--in_bearbeitung { color: #ffd84d; text-shadow: 0 0 10px rgba(255, 216, 77, 0.85), 0 0 20px rgba(255, 216, 77, 0.38); }
    .ticket-details-page .status-chip--geschlossen,
    .ticket-details-page .status-chip--geschlossen_kunde,
    .ticket-details-page .status-chip--erledigt { color: #4ade80; text-shadow: 0 0 10px rgba(74, 222, 128, 0.85), 0 0 20px rgba(74, 222, 128, 0.38); }

    .ticket-details-page .priority-chip--hoch,
    .ticket-details-page .priority-chip--kritisch { color: #ff6b6b; text-shadow: 0 0 10px rgba(255, 107, 107, 0.85), 0 0 20px rgba(255, 107, 107, 0.4); }
    .ticket-details-page .priority-chip--mittel { color: #ffd84d; text-shadow: 0 0 10px rgba(255, 216, 77, 0.85), 0 0 20px rgba(255, 216, 77, 0.38); }
    .ticket-details-page .priority-chip--niedrig,
    .ticket-details-page .priority-chip--standard { color: #4ade80; text-shadow: 0 0 10px rgba(74, 222, 128, 0.85), 0 0 20px rgba(74, 222, 128, 0.38); }
</style>
HTML;

customer_portal_layout_start(
    'Ticketdetails – helsystem',
    'Kundenportal',
    [],
    $detailStyles,
    'ticket-details-page',
    'file-text'
);

customer_portal_render_nav();

if ($meldung !== '') {
    echo '<section class="panel"><div class="admin-alert admin-alert--success">' . htmlspecialchars($meldung, ENT_QUOTES, 'UTF-8') . '</div></section>';
}

if ($fehler !== '') {
    echo '<section class="panel"><div class="admin-alert admin-alert--error">' . htmlspecialchars($fehler, ENT_QUOTES, 'UTF-8') . '</div></section>';
}

$statusValue = (string)($ticket['status'] ?? 'geschlossen');
$statusLabel = ucfirst(str_replace('_', ' ', $statusValue));
$priorityValue = strtolower((string)($ticket['prioritaet'] ?? 'standard'));
$priorityLabel = (string)($ticket['prioritaet'] ?? 'Standard');
$ticketHeadline = trim((string)($ticket['kategorie'] ?? ''));
if ($ticketHeadline === '') {
    $ticketHeadline = 'Support-Anfrage';
}
$ticketSubline = trim((string)($ticket['beschreibung'] ?? ''));
if ($ticketSubline !== '') {
    if (function_exists('mb_substr')) {
        $ticketSubline = mb_substr($ticketSubline, 0, 140);
    } else {
        $ticketSubline = substr($ticketSubline, 0, 140);
    }
}
?>
<section class="panel">
    <div class="panel-header">
        <h1 class="panel-header__title">
            <?= portal_icon_svg('ticket', 'icon heading-icon') ?>
            <span>Ticket #<?= htmlspecialchars((string)$ticket['id'], ENT_QUOTES, 'UTF-8') ?></span>
        </h1>
        <p><strong><?= htmlspecialchars($ticketHeadline, ENT_QUOTES, 'UTF-8') ?></strong><?= $ticketSubline !== '' ? ' · ' . htmlspecialchars($ticketSubline, ENT_QUOTES, 'UTF-8') : '' ?></p>
    </div>

    <div class="detail-grid">
        <div class="detail-item">
            <strong>Status</strong>
            <span class="status-chip status-chip--<?= htmlspecialchars($statusValue, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <div class="detail-item">
            <strong>Priorität</strong>
            <span class="priority-chip priority-chip--<?= htmlspecialchars($priorityValue, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($priorityLabel, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <div class="detail-item">
            <strong>Erstellt am</strong>
            <span><?= htmlspecialchars(date('d.m.Y H:i', strtotime((string)$ticket['created_at'])), ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <div class="detail-item">
            <strong>Zuletzt aktualisiert</strong>
            <span><?= htmlspecialchars(date('d.m.Y H:i', strtotime((string)$ticket['updated_at'])), ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <div class="detail-item">
            <strong>Ersteller</strong>
            <span><?= htmlspecialchars((string)$ticket['ersteller_name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string)$ticket['ersteller_email'], ENT_QUOTES, 'UTF-8') ?>)</span>
        </div>
        <div class="detail-item">
            <strong>Telefon</strong>
            <span><?= htmlspecialchars((string)$ticket['telefon'], ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <div class="detail-item">
            <strong>Raum</strong>
            <span><?= htmlspecialchars((string)$ticket['raum'], ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <div class="detail-item">
            <strong>Gerät</strong>
            <span><?= htmlspecialchars((string)($ticket['pc_name'] ?: 'Nicht angegeben'), ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <div class="detail-item">
            <strong>Kategorie</strong>
            <span><?= htmlspecialchars((string)$ticket['kategorie'], ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <div class="detail-item">
            <strong>Firma</strong>
            <span><?= htmlspecialchars((string)$ticket['firmenname'], ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    </div>
</section>

<section class="panel description-card">
    <div class="panel-header">
        <h2 class="panel-header__title"><?= portal_icon_svg('file-text', 'icon heading-icon') ?><span>Beschreibung</span></h2>
    </div>
    <div class="description-copy"><?= nl2br(htmlspecialchars((string)$ticket['beschreibung'], ENT_QUOTES, 'UTF-8')) ?></div>
    <?php if (!empty($ticket['dateianhang'])): ?>
        <div class="attachment-note">
            <strong>Dateianhang:</strong>
            <a class="btn-outline" href="uploads/<?= urlencode((string)$ticket['dateianhang']) ?>" target="_blank" rel="noopener"><?= portal_icon_svg('download') ?><span><?= htmlspecialchars((string)$ticket['dateianhang'], ENT_QUOTES, 'UTF-8') ?></span></a>
        </div>
    <?php endif; ?>
    <div class="ticket-actions">
        <?php if ($ticket['status'] === 'offen' || $ticket['status'] === 'in_bearbeitung'): ?>
            <a href="ticket_edit.php?id=<?= htmlspecialchars((string)$ticket['id'], ENT_QUOTES, 'UTF-8') ?>" class="btn-primary"><?= portal_icon_svg('edit') ?><span>Ticket bearbeiten</span></a>
        <?php endif; ?>
        <a href="dashboard.php" class="btn-ghost"><?= portal_icon_svg('arrow-left') ?><span>Zurück zum Dashboard</span></a>
    </div>
</section>

<?php if ($ticket['status'] !== 'geschlossen' && $ticket['status'] !== 'erledigt' && $ticket['status'] !== 'geschlossen_kunde'): ?>
<section class="panel">
    <div class="panel-header">
        <h2 class="panel-header__title"><?= portal_icon_svg('check', 'icon heading-icon') ?><span>Ticket abschließen</span></h2>
        <p>Wenn das Problem gelöst ist, können Sie den Vorgang hier selbst schließen.</p>
    </div>
    <form action="close_ticket_kunde.php" method="post" onsubmit="return confirm('Möchten Sie dieses Ticket wirklich als gelöst schließen? Diese Aktion kann nicht rückgängig gemacht werden.');">
        <input type="hidden" name="ticket_id" value="<?= htmlspecialchars((string)$ticket['id'], ENT_QUOTES, 'UTF-8') ?>">
        <button type="submit" class="btn-primary"><?= portal_icon_svg('check') ?><span>Problem gelöst / Ticket schließen</span></button>
    </form>
</section>
<?php endif; ?>

<section class="panel comments-section">
    <div class="panel-header">
        <h2 class="panel-header__title"><?= portal_icon_svg('mail', 'icon heading-icon') ?><span>Kommentare</span></h2>
        <p>Bleiben Sie direkt im Ticketverlauf mit uns im Austausch.</p>
    </div>

    <?php if (empty($comments)): ?>
        <div class="detail-item"><span>Es gibt noch keine Kommentare zu diesem Ticket.</span></div>
    <?php else: ?>
        <?php foreach ($comments as $comment): ?>
            <?php
                $authorRaw = trim((string)($comment['autor'] ?? ''));
                $isAdminComment = (($comment['user_type'] ?? '') === 'admin') || stripos($authorRaw, 'admin') !== false;
                $authorLabel = $authorRaw !== '' ? $authorRaw : ($isAdminComment ? 'Admin' : 'Kunde');
                $authorType = $isAdminComment ? 'Admin' : 'Kunde';
            ?>
            <div class="comment-item">
                <strong><?= htmlspecialchars($authorLabel, ENT_QUOTES, 'UTF-8') ?></strong>
                <div><?= nl2br(htmlspecialchars((string)$comment['kommentar'], ENT_QUOTES, 'UTF-8')) ?></div>
                <div class="comment-meta"><?= htmlspecialchars($authorType, ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars(date('d.m.Y H:i', strtotime((string)$comment['erstellt_am'])), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <form action="add_comment.php" method="post" class="ticket-form">
        <input type="hidden" name="ticket_id" value="<?= htmlspecialchars((string)$ticket['id'], ENT_QUOTES, 'UTF-8') ?>">
        <label for="comment_text">Ihr Kommentar</label>
        <textarea name="comment_text" id="comment_text" rows="5" required></textarea>
        <div class="comment-form-actions">
            <button type="submit" class="btn-primary"><?= portal_icon_svg('send') ?><span>Kommentar hinzufügen</span></button>
        </div>
    </form>
</section>
<?php
customer_portal_layout_end();
