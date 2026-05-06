<?php
require __DIR__ . '/ts/inc/db.php';
require __DIR__ . '/ts/inc/config.php';
require __DIR__ . '/ts/inc/functions.php';

$customerEmail = 'jarvis@helbig.me';
$customerName = 'Jarvis';
$ticketTitle = 'Testticket Jarvis Mailprüfung';
$ticketDescription = 'Dies ist ein Testticket zur Prüfung der Benachrichtigungen an Kunde und Admin.';

$stmt = $pdo->prepare("INSERT INTO tickets (firma_id, ersteller_name, ersteller_email, telefon, raum, pc_name, kategorie, prioritaet, datei, beschreibung, status, created_at, updated_at) VALUES (:firma_id, :ersteller_name, :ersteller_email, :telefon, :raum, :pc_name, :kategorie, :prioritaet, :datei, :beschreibung, 'offen', NOW(), NOW())");
$stmt->execute([
    'firma_id' => 17,
    'ersteller_name' => $customerName,
    'ersteller_email' => $customerEmail,
    'telefon' => '',
    'raum' => 'Jarvis-Test',
    'pc_name' => 'JARVIS-TEST',
    'kategorie' => $ticketTitle,
    'prioritaet' => 'mittel',
    'datei' => null,
    'beschreibung' => $ticketDescription,
]);

$ticketId = (int) $pdo->lastInsertId();
$ticketLink = rtrim((string) SITE_URL, '/') . '/ts/ticket_details.php?id=' . $ticketId;
$adminTicketLink = rtrim((string) SITE_URL, '/') . '/ts/admin/ticket_manage.php?id=' . $ticketId;
$details = [
    'Firma: Demo (#17)',
    'Ersteller: ' . $customerName . ' <' . $customerEmail . '>',
    'Kategorie: ' . $ticketTitle,
    'Priorität: mittel',
    'Raum: Jarvis-Test',
    'PC-Name: JARVIS-TEST',
];
$detailsHtml = '<ul>' . implode('', array_map(static function (string $detail): string {
    return '<li>' . htmlspecialchars($detail, ENT_QUOTES, 'UTF-8') . '</li>';
}, $details)) . '</ul>';
$detailsText = implode("\n", $details);

$adminEmail = (string) ADMIN_EMAIL;
$adminName = 'Administrator';
$subjectAdmin = 'Ticket #' . $ticketId . ': Ticket erstellt';
$subjectCustomer = 'Ticket-Update zu Ihrem Ticket #' . $ticketId;

$customerOk = sendEmail($customerEmail, $customerName, $subjectCustomer, '<p>Kundentest für Ticket #' . $ticketId . '</p>' . $detailsHtml, 'Kundentest für Ticket #' . $ticketId . "\n" . $detailsText);
$adminOk = sendEmail($adminEmail, $adminName, $subjectAdmin, '<p>Admintest für Ticket #' . $ticketId . '</p>' . $detailsHtml, 'Admintest für Ticket #' . $ticketId . "\n" . $detailsText);

echo json_encode(['ok' => true, 'ticketId' => $ticketId, 'customerEmail' => $customerEmail, 'adminEmail' => $adminEmail, 'customerOk' => $customerOk, 'adminOk' => $adminOk], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
