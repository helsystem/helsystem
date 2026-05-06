<?php
declare(strict_types=1);

// ---------------------------------------------------------
// imap_test.php - Test für IMAP-Verbindung auf Strato
// ---------------------------------------------------------

echo "<pre>";

// 1. Prüfen, ob IMAP-Extension geladen ist
if (!function_exists('imap_open')) {
    echo "❌ PHP-IMAP Erweiterung ist NICHT installiert/aktiv!\n";
    echo "Bitte in Strato-PHP-Einstellungen aktivieren.\n";
    exit;
}
echo "✅ PHP-IMAP Erweiterung ist vorhanden.\n\n";

// 2. Zugangsdaten – bitte anpassen, falls nötig
require_once __DIR__ . '/../login/credentials.php';

$host = CRED_IMAP_HOST;
$port = CRED_IMAP_PORT;
$encryption = CRED_IMAP_ENCRYPTION; // 'ssl' oder 'tls'
$username = CRED_IMAP_USERNAME;
$password = CRED_IMAP_PASSWORD;

$mailbox = "{{$host}:{$port}/imap/{$encryption}/novalidate-cert}INBOX";

echo "Versuche Verbindung zu: $mailbox\n\n";

// 3. Verbindung versuchen
$inbox = @imap_open($mailbox, $username, $password);

if ($inbox === false) {
    echo "❌ Verbindung fehlgeschlagen:\n";
    echo imap_last_error() . "\n";
    exit;
}

echo "✅ Verbindung erfolgreich!\n";

// 4. Anzahl ungelesene Mails prüfen
$emails = imap_search($inbox, 'UNSEEN');
$count = $emails ? count($emails) : 0;

echo "Ungelesene Mails in INBOX: {$count}\n";

// 5. Beispiel: ersten Betreff anzeigen
if ($emails) {
    $first = reset($emails);
    $overview = imap_fetch_overview($inbox, $first, 0);
    echo "Beispiel erster ungelesener Betreff: " . $overview[0]->subject . "\n";
}

imap_close($inbox);

echo "\nTest abgeschlossen.\n";
echo "</pre>";
