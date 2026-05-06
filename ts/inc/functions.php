<?php

declare(strict_types=1);

require_once __DIR__ . '/config.php';

$phpMailerManualFiles = [
    __DIR__ . '/phpmailer/src/Exception.php',
    __DIR__ . '/phpmailer/src/PHPMailer.php',
    __DIR__ . '/phpmailer/src/SMTP.php',
];

$phpMailerAutoloadCandidates = [
    __DIR__ . '/../../../vendor/autoload.php',
    __DIR__ . '/../../vendor/autoload.php',
    __DIR__ . '/../../mail/vendor/autoload.php',
];

foreach ($phpMailerAutoloadCandidates as $candidate) {
    if (is_file($candidate)) {
        require_once $candidate;
        if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
            break;
        }
    }
}

if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
    foreach ($phpMailerManualFiles as $candidate) {
        if (!is_file($candidate)) {
            continue;
        }
        require_once $candidate;
    }
}

if (!function_exists('sendEmail')) {
    function sendEmail(string $toEmail, string $toName, string $subject, string $bodyHtml, string $bodyText = ''): bool
    {
        if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
            error_log('E-Mail-Versandfehler: PHPMailer nicht gefunden.');
            return false;
        }

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Timeout = 8;
            $mail->SMTPKeepAlive = false;
            $mail->SMTPDebug = 0;

            $smtpHost = (string) SMTP_HOST;
            $mail->Host = $smtpHost;
            $mail->SMTPAuth = true;
            $mail->Username = (string) SMTP_USERNAME;
            $mail->Password = (string) SMTP_PASSWORD;
            $mail->Port = (int) SMTP_PORT;
            $mail->CharSet = 'UTF-8';
            $mail->Encoding = 'base64';

            $encryption = strtolower((string) SMTP_ENCRYPTION);
            if ($encryption === 'ssl' || $encryption === 'smtps') {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($encryption === 'tls' || $encryption === 'starttls') {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            } else {
                $mail->SMTPSecure = false;
                $mail->SMTPAutoTLS = false;
            }

            $mail->setFrom((string) MAIL_FROM_EMAIL, (string) MAIL_FROM_NAME);
            $mail->addAddress(trim($toEmail), trim($toName) !== '' ? trim($toName) : trim($toEmail));
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $bodyHtml;
            $mail->AltBody = $bodyText !== ''
                ? $bodyText
                : trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $bodyHtml)));

            $mail->send();
            return true;
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            error_log('E-Mail-Versandfehler: ' . $mail->ErrorInfo . ' | Exception: ' . $e->getMessage());
            return false;
        } catch (Throwable $e) {
            error_log('E-Mail-Versandfehler (Throwable): ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('sendSecurityCode')) {
    function sendSecurityCode(PDO $pdo, string $email, string $area): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $code = (string) random_int(100000, 999999);

        if (!isset($_SESSION['pending_code'])) {
            $_SESSION['pending_code'] = [];
        }

        $_SESSION['pending_code'][$area] = [
            'code' => $code,
            'expires' => time() + 300,
            'attempts' => 0,
        ];

        $subject = "Ihr Sicherheitscode für {$area}";
        $bodyHtml = '<p>Ihr Sicherheitscode lautet: <strong>' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</strong></p><p>Dieser Code ist 5 Minuten gültig.</p>';
        $bodyText = "Ihr Sicherheitscode lautet: {$code}\n\nDieser Code ist 5 Minuten gültig.";

        return sendEmail($email, $email, $subject, $bodyHtml, $bodyText);
    }
}

if (!function_exists('notifyCommentChange')) {
    function notifyCommentChange(int $ticketId, string $ticketDescription, string $autor, string $commentText, string $erstellerEmail, string $erstellerName, string $commenterEmail = ''): void
    {
        $adminEmail = (string) ADMIN_EMAIL;
        $adminName = 'Administrator';

        $ticketUrl = rtrim((string) SITE_URL, '/') . '/ts/ticket_details.php?id=' . $ticketId;
        $ticketTitle = trim($ticketDescription) !== '' ? trim($ticketDescription) : 'Support-Anfrage';
        $statusLabel = 'Neuer Kommentar';
        $actorLabel = trim($autor) !== '' ? trim($autor) : 'Unbekannt';
        $safeDescription = nl2br(htmlspecialchars($ticketDescription, ENT_QUOTES, 'UTF-8'));
        $safeComment = nl2br(htmlspecialchars($commentText, ENT_QUOTES, 'UTF-8'));

        $detailsHtml = '<p><strong>Neuer Kommentar:</strong></p><p>' . $safeComment . '</p>';
        $detailsText = "Neuer Kommentar:\n" . trim($commentText);

        $subject = 'Neuer Kommentar zu Ticket #' . $ticketId;

        if ($adminEmail !== '') {
            $bodyAdminHtml = buildTicketMailHtml(
                'Neuer Kommentar zu Ticket #' . $ticketId,
                'Es wurde ein neuer Kommentar im Ticketsystem erfasst. Alle Kerninfos finden Sie direkt oben, die Kommentar-Details darunter.',
                [
                    ['icon' => '🎫', 'label' => 'Ticket', 'value' => '#' . $ticketId],
                    ['icon' => '🏷️', 'label' => 'Betreff', 'value' => $ticketTitle],
                    ['icon' => '🚦', 'label' => 'Status', 'value' => $statusLabel],
                    ['icon' => '👤', 'label' => 'Autor', 'value' => $actorLabel],
                ],
                $safeDescription,
                $detailsHtml,
                $ticketUrl,
                'Ticket öffnen',
                'Admin-Benachrichtigung',
                $statusLabel,
                'Bitte antworten Sie nicht direkt auf diese E-Mail. Nutzen Sie dafür ausschließlich das Ticketsystem.',
                'Kommentar-Details'
            );
            $bodyAdminText = 'Neuer Kommentar zu Ticket #' . $ticketId . "\n\n"
                . 'Ticket-ID: #' . $ticketId . "\n"
                . 'Betreff: ' . $ticketTitle . "\n"
                . 'Status: ' . $statusLabel . "\n"
                . 'Autor: ' . $actorLabel . "\n\n"
                . 'Beschreibung:' . "\n" . $ticketDescription . "\n\n"
                . $detailsText . "\n\n"
                . 'Ticket-Link: ' . $ticketUrl . "\n\n"
                . 'Bitte antworten Sie nicht direkt auf diese E-Mail. Nutzen Sie dafür ausschließlich das Ticketsystem.' . "\n\n"
                . 'Mit freundlichen Grüßen' . "\n" . SITE_NAME;

            sendEmail($adminEmail, $adminName, $subject, $bodyAdminHtml, $bodyAdminText);
        }

        if ($erstellerEmail !== '') {
            $bodyUserHtml = buildTicketMailHtml(
                'Neuer Kommentar zu Ihrem Ticket #' . $ticketId,
                'Zu Ihrem Ticket wurde ein neuer Kommentar hinzugefügt. Die wichtigsten Informationen finden Sie direkt oben, Details darunter.',
                [
                    ['icon' => '🎫', 'label' => 'Ticket', 'value' => '#' . $ticketId],
                    ['icon' => '🏷️', 'label' => 'Betreff', 'value' => $ticketTitle],
                    ['icon' => '🚦', 'label' => 'Status', 'value' => $statusLabel],
                    ['icon' => '👤', 'label' => 'Autor', 'value' => $actorLabel],
                ],
                $safeDescription,
                $detailsHtml,
                $ticketUrl,
                'Ticket im Kundenportal öffnen',
                'Kundenportal',
                $statusLabel,
                'Bitte antworten Sie nicht direkt auf diese E-Mail. Nutzen Sie dafür ausschließlich das Ticketsystem.',
                'Kommentar-Details'
            );
            $bodyUserText = 'Neuer Kommentar zu Ihrem Ticket #' . $ticketId . "\n\n"
                . 'Ticket-ID: #' . $ticketId . "\n"
                . 'Betreff: ' . $ticketTitle . "\n"
                . 'Status: ' . $statusLabel . "\n"
                . 'Autor: ' . $actorLabel . "\n\n"
                . 'Beschreibung:' . "\n" . $ticketDescription . "\n\n"
                . $detailsText . "\n\n"
                . 'Ticket-Link: ' . $ticketUrl . "\n\n"
                . 'Bitte antworten Sie nicht direkt auf diese E-Mail. Nutzen Sie dafür ausschließlich das Ticketsystem.' . "\n\n"
                . 'Mit freundlichen Grüßen' . "\n" . SITE_NAME;

            sendEmail($erstellerEmail, $erstellerName, $subject, $bodyUserHtml, $bodyUserText);
        }
    }
}

if (!function_exists('buildTicketActorLabel')) {
    function buildTicketActorLabel(string $actorName, string $actorRole = ''): string
    {
        $actorName = trim($actorName);
        $actorRole = trim($actorRole);

        if ($actorName === '') {
            return $actorRole !== '' ? $actorRole : 'Unbekannt';
        }

        return $actorRole !== '' ? $actorName . ' (' . $actorRole . ')' : $actorName;
    }
}

if (!function_exists('buildTicketMailPalette')) {
    function buildTicketMailPalette(string $statusLabel = '', string $contextLabel = ''): array
    {
        $haystack = strtolower(trim($statusLabel . ' ' . $contextLabel));

        if ($haystack !== '' && (str_contains($haystack, 'geschlossen') || str_contains($haystack, 'fertig') || str_contains($haystack, 'erledigt'))) {
            return [
                'accent' => '#10b981',
                'accentSoft' => '#d1fae5',
                'accentDark' => '#065f46',
                'badgeBg' => '#064e3b',
                'badgeText' => '#d1fae5',
                'button' => 'linear-gradient(135deg,#10b981 0%,#059669 100%)',
                'buttonText' => '#ecfdf5',
            ];
        }

        if ($haystack !== '' && (str_contains($haystack, 'bearbeitung') || str_contains($haystack, 'kommentar'))) {
            return [
                'accent' => '#f59e0b',
                'accentSoft' => '#fef3c7',
                'accentDark' => '#92400e',
                'badgeBg' => '#78350f',
                'badgeText' => '#fef3c7',
                'button' => 'linear-gradient(135deg,#f59e0b 0%,#d97706 100%)',
                'buttonText' => '#fffbeb',
            ];
        }

        return [
            'accent' => '#7c3aed',
            'accentSoft' => '#ede9fe',
            'accentDark' => '#4c1d95',
            'badgeBg' => '#5b21b6',
            'badgeText' => '#f5f3ff',
            'button' => 'linear-gradient(135deg,#7c3aed 0%,#2563eb 55%,#06b6d4 100%)',
            'buttonText' => '#f8fafc',
        ];
    }
}

if (!function_exists('styleTicketMailBodyHtml')) {
    function styleTicketMailBodyHtml(string $html, bool $compact = false): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        $listPadding = $compact ? '14px' : '16px';
        $itemMargin = $compact ? '0 0 4px' : '0 0 6px';
        $paragraphMargin = $compact ? '0 0 6px' : '0 0 8px';

        return str_replace(
            ['<ul>', '<ol>', '<li>', '<p>'],
            [
                '<ul style="margin:0;padding:0 0 0 ' . $listPadding . ';">',
                '<ol style="margin:0;padding:0 0 0 ' . $listPadding . ';">',
                '<li style="margin:' . $itemMargin . ';">',
                '<p style="margin:' . $paragraphMargin . ';">',
            ],
            $html
        );
    }
}

if (!function_exists('buildTicketMailHtml')) {
    function buildTicketMailHtml(
        string $heading,
        string $intro,
        array $heroFacts,
        string $descriptionHtml,
        string $detailsHtml = '',
        string $actionUrl = '',
        string $actionLabel = '',
        string $eyebrow = 'helsystem Ticketsystem',
        string $statusLabel = '',
        string $footerNote = '',
        string $detailsHeading = 'Weitere Details'
    ): string {
        $palette = buildTicketMailPalette($statusLabel, $heading . ' ' . $eyebrow);
        $safeHeading = htmlspecialchars($heading, ENT_QUOTES, 'UTF-8');
        $safeIntro = nl2br(htmlspecialchars($intro, ENT_QUOTES, 'UTF-8'));
        $safeEyebrow = htmlspecialchars($eyebrow, ENT_QUOTES, 'UTF-8');
        $safeStatus = htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8');
        $safeActionUrl = htmlspecialchars($actionUrl, ENT_QUOTES, 'UTF-8');
        $safeActionLabel = htmlspecialchars($actionLabel, ENT_QUOTES, 'UTF-8');
        $safeFooterNote = htmlspecialchars($footerNote, ENT_QUOTES, 'UTF-8');
        $safeDetailsHeading = htmlspecialchars($detailsHeading, ENT_QUOTES, 'UTF-8');
        $logoUrl = rtrim((string) SITE_URL, '/') . '/helsystem_logo.png';
        $safeLogoUrl = htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8');
        $logoDiskPath = dirname(__DIR__, 2) . '/helsystem_logo.png';
        $logoExists = is_file($logoDiskPath);
        $logoHtml = $logoExists
            ? '<img src="' . $safeLogoUrl . '" alt="helsystem" style="display:block;height:28px;width:auto;">'
            : '<div style="font-size:15px;font-weight:900;color:#1e293b;letter-spacing:-0.02em;">helsystem</div>';

        $descriptionHtml = styleTicketMailBodyHtml($descriptionHtml, false);
        $detailsHtml = styleTicketMailBodyHtml($detailsHtml, true);

        $statusDotColor = $palette['accent'];
        $statusBadgeHtml = $safeStatus !== ''
            ? '<span style="display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:999px;background:' . $palette['badgeBg'] . ';color:' . $palette['badgeText'] . ';font-size:11px;font-weight:700;letter-spacing:0.02em;">'
              . '<span style="width:6px;height:6px;border-radius:50%;background:' . $statusDotColor . ';display:inline-block;"></span>'
              . htmlspecialchars($safeStatus, ENT_QUOTES, 'UTF-8')
              . '</span>'
            : '';

        $actionButtonHtml = ($safeActionUrl !== '' && $safeActionLabel !== '')
            ? '<a href="' . $safeActionUrl . '" style="display:inline-flex;align-items:center;gap:6px;padding:11px 20px;border-radius:8px;background:' . $palette['accent'] . ';color:#ffffff;text-decoration:none;font-size:14px;font-weight:700;letter-spacing:0.01em;">'
              . htmlspecialchars($safeActionLabel, ENT_QUOTES, 'UTF-8') . ' →'
              . '</a>'
            : '';

        $footerNoteHtml = $safeFooterNote !== ''
            ? '<p style="margin:8px 0 0;font-size:11px;line-height:1.55;color:#94a3b8;">' . $safeFooterNote . '</p>'
            : '';

        $detailsSectionHtml = $detailsHtml !== ''
            ? '<div style="margin-top:16px;padding:14px 16px;border-radius:10px;background:#f8fafc;border:1px solid #e2e8f0;">'
                . '<div style="font-size:11px;font-weight:800;color:#64748b;letter-spacing:0.07em;text-transform:uppercase;margin-bottom:8px;">' . $safeDetailsHeading . '</div>'
                . '<div style="font-size:13px;line-height:1.6;color:#475569;">' . $detailsHtml . '</div>'
                . '</div>'
            : '';

        $items = [];
        foreach ($heroFacts as $fact) {
            $value = trim((string)($fact['value'] ?? ''));
            if ($value === '') continue;
            $items[] = [
                'icon' => (string)($fact['icon'] ?? '•'),
                'label' => (string)($fact['label'] ?? ''),
                'value' => $value,
            ];
        }
        $factsRowsHtml = '';
        foreach ($items as $i => $fact) {
            $borderTop = $i === 0 ? 'border-top:1px solid #f1f5f9;' : 'border-top:1px solid #f1f5f9;';
            $factsRowsHtml .= '<tr>' . PHP_EOL
                . '<td style="padding:10px 0;' . $borderTop . 'width:30%;">' . PHP_EOL
                . '<span style="font-size:11px;font-weight:700;color:#94a3b8;letter-spacing:0.04em;text-transform:uppercase;">' . htmlspecialchars($fact['icon'], ENT_QUOTES, 'UTF-8') . ' ' . htmlspecialchars($fact['label'], ENT_QUOTES, 'UTF-8') . '</span>' . PHP_EOL
                . '</td>' . PHP_EOL
                . '<td style="padding:10px 0;' . $borderTop . '">' . PHP_EOL
                . '<span style="font-size:13px;font-weight:600;color:#1e293b;">' . nl2br(htmlspecialchars($fact['value'], ENT_QUOTES, 'UTF-8')) . '</span>' . PHP_EOL
                . '</td>' . PHP_EOL
                . '</tr>' . PHP_EOL;
        }
        $factsTableHtml = $factsRowsHtml !== ''
            ? '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">' . PHP_EOL . $factsRowsHtml . '</table>' . PHP_EOL
            : '';

        return '<!DOCTYPE html>' . PHP_EOL
            . '<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
            . '<body style="margin:0;padding:0;background:#f1f5f9;font-family:\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;color:#1e293b;">' . PHP_EOL
            . '<div style="display:none;max-height:0;overflow:hidden;">' . $safeHeading . '</div>' . PHP_EOL
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f1f5f9;">' . PHP_EOL
            . '<tr><td align="center" style="padding:32px 16px;">' . PHP_EOL
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:620px;">' . PHP_EOL

            . '<!-- Header Bar -->' . PHP_EOL
            . '<tr><td style="background:#ffffff;border-radius:12px 12px 0 0;padding:0;overflow:hidden;">' . PHP_EOL
            . '<table width="100%" cellpadding="0" cellspacing="0" border="0"><tr>' . PHP_EOL
            . '<td style="padding:16px 20px;width:50%;">' . PHP_EOL
            . $logoHtml . PHP_EOL
            . '</td>' . PHP_EOL
            . '<td style="padding:16px 20px;width:50%;text-align:right;vertical-align:middle;">' . PHP_EOL
            . ($safeStatus !== '' ? $statusBadgeHtml : '') . PHP_EOL
            . '</td></tr></table>' . PHP_EOL
            . '</td></tr>' . PHP_EOL

            . '<!-- Color Accent Line -->' . PHP_EOL
            . '<tr><td style="background:' . $palette['accent'] . ';padding:0;"><div style="height:4px;"></div></td></tr>' . PHP_EOL

            . '<!-- Main Content Card -->' . PHP_EOL
            . '<tr><td style="background:#ffffff;padding:28px 28px 24px;border-left:1px solid #e2e8f0;border-right:1px solid #e2e8f0;">' . PHP_EOL

            . '<table width="100%" cellpadding="0" cellspacing="0" border="0"><tr>' . PHP_EOL

            . '<!-- Left: Main Text -->' . PHP_EOL
            . '<td style="vertical-align:top;padding-right:24px;width:65%;">' . PHP_EOL
            . '<h1 style="margin:0 0 8px;font-size:22px;font-weight:800;line-height:1.25;color:#0f172a;letter-spacing:-0.02em;">' . $safeHeading . '</h1>' . PHP_EOL
            . '<p style="margin:0 0 20px;font-size:14px;line-height:1.6;color:#64748b;">' . $safeIntro . '</p>' . PHP_EOL

            . '<!-- Facts Table -->' . PHP_EOL
            . $factsTableHtml . PHP_EOL
            . '</td>' . PHP_EOL

            . '<!-- Right: Description Card -->' . PHP_EOL
            . '<td style="vertical-align:top;width:35%;">' . PHP_EOL
            . '<div style="background:#f8fafc;border-radius:10px;border:1px solid #e2e8f0;padding:14px 16px;">' . PHP_EOL
            . '<div style="font-size:10px;font-weight:800;color:#94a3b8;letter-spacing:0.08em;text-transform:uppercase;margin-bottom:8px;">Beschreibung</div>' . PHP_EOL
            . '<div style="font-size:13px;line-height:1.65;color:#334155;">' . $descriptionHtml . '</div>' . PHP_EOL
            . '</div>' . PHP_EOL
            . '</td></tr></table>' . PHP_EOL

            . '</td></tr>' . PHP_EOL

            . '<!-- Action + Details Row -->' . PHP_EOL
            . '<tr><td style="background:#ffffff;padding:0 28px 24px;border-left:1px solid #e2e8f0;border-right:1px solid #e2e8f0;">' . PHP_EOL
            . ($actionButtonHtml !== '' ? '<div style="margin-bottom:12px;">' . $actionButtonHtml . '</div>' : '') . PHP_EOL
            . $detailsSectionHtml . PHP_EOL
            . '</td></tr>' . PHP_EOL

            . '<!-- Footer Card -->' . PHP_EOL
            . '<tr><td style="background:#ffffff;border-radius:0 0 12px 12px;border-left:1px solid #e2e8f0;border-right:1px solid #e2e8f0;padding:0 28px 24px;">' . PHP_EOL
            . '<div style="border-top:1px solid #f1f5f9;padding-top:16px;">' . PHP_EOL
            . '<p style="margin:0;font-size:13px;color:#64748b;line-height:1.5;">Mit freundlichen Grüßen<br><strong style="color:#334155;">' . htmlspecialchars((string) SITE_NAME, ENT_QUOTES, 'UTF-8') . '</strong></p>' . PHP_EOL
            . $footerNoteHtml . PHP_EOL
            . '</div>' . PHP_EOL
            . '</td></tr>' . PHP_EOL

            . '<!-- Bottom Spacer -->' . PHP_EOL
            . '<tr><td style="padding:8px;"></td></tr>' . PHP_EOL

            . '</table>' . PHP_EOL
            . '</td></tr></table>' . PHP_EOL
            . '</body></html>';
    }
}

if (!function_exists('notifyTicketStakeholders')) {
    function notifyTicketStakeholders(
        int $ticketId,
        string $eventLabel,
        string $ticketTitle,
        string $ticketDescription,
        string $statusLabel,
        string $actorName,
        string $actorRole,
        string $customerEmail,
        string $customerName,
        string $customerTicketUrl,
        string $adminTicketUrl,
        string $detailsHtml = '',
        string $detailsText = '',
        bool $notifyCustomer = true,
        bool $notifyAdmin = true
    ): void {
        $adminEmail = (string) ADMIN_EMAIL;
        $adminName = 'Administrator';
        $safeDescription = nl2br(htmlspecialchars($ticketDescription, ENT_QUOTES, 'UTF-8'));
        $actorLabel = buildTicketActorLabel($actorName, $actorRole);
        $safeDetailsHtml = $detailsHtml !== '' ? $detailsHtml : '<p>Keine zusätzlichen Details vorhanden.</p>';
        $detailsText = trim($detailsText) !== '' ? trim($detailsText) : 'Keine zusätzlichen Details vorhanden.';
        $eventLabel = trim($eventLabel);
        $footerNote = 'Bitte antworten Sie nicht direkt auf diese E-Mail. Nutzen Sie dafür ausschließlich das Ticketsystem.';

        global $pdo;
        if (isset($pdo) && $pdo instanceof PDO && $ticketId > 0) {
            try {
                $stmtTicketMail = $pdo->prepare('SELECT ersteller_email, ersteller_name FROM tickets WHERE id = :id LIMIT 1');
                $stmtTicketMail->execute(['id' => $ticketId]);
                $ticketContact = $stmtTicketMail->fetch(PDO::FETCH_ASSOC);
                if (is_array($ticketContact)) {
                    $dbEmail = trim((string)($ticketContact['ersteller_email'] ?? ''));
                    $dbName = trim((string)($ticketContact['ersteller_name'] ?? ''));
                    if ($dbEmail !== '') {
                        $customerEmail = $dbEmail;
                    }
                    if ($dbName !== '') {
                        $customerName = $dbName;
                    }
                }
            } catch (Throwable $e) {
                error_log('notifyTicketStakeholders: Ticket-Kontakt konnte nicht geladen werden: ' . $e->getMessage());
            }
        }

        if ($notifyAdmin && $adminEmail !== '') {
            $subjectAdmin = 'Ticket #' . $ticketId . ': ' . $eventLabel;
            $bodyAdminHtml = buildTicketMailHtml(
                $eventLabel,
                'Die wichtigsten Informationen zum Ticket finden Sie direkt hier oben. Weitere Details stehen weiter unten kompakt bereit.',
                [
                    ['icon' => '🎫', 'label' => 'Ticket', 'value' => '#' . $ticketId],
                    ['icon' => '🏷️', 'label' => 'Betreff', 'value' => $ticketTitle],
                    ['icon' => '🚦', 'label' => 'Status', 'value' => $statusLabel],
                    ['icon' => '👤', 'label' => 'Aktion durch', 'value' => $actorLabel],
                ],
                $safeDescription,
                $safeDetailsHtml,
                $adminTicketUrl,
                'Ticket im Adminbereich öffnen',
                'Admin-Benachrichtigung',
                $statusLabel,
                $footerNote
            );
            $bodyAdminText = $eventLabel . "\n\n"
                . 'Ticket-ID: #' . $ticketId . "\n"
                . 'Betreff: ' . $ticketTitle . "\n"
                . 'Status: ' . $statusLabel . "\n"
                . 'Aktion durch: ' . $actorLabel . "\n\n"
                . 'Beschreibung:' . "\n" . $ticketDescription . "\n\n"
                . $detailsText . "\n\n"
                . 'Admin-Link: ' . $adminTicketUrl . "\n\n"
                . 'Bitte antworten Sie nicht direkt auf diese E-Mail. Nutzen Sie dafür ausschließlich das Ticketsystem.' . "\n\n"
                . 'Mit freundlichen Grüßen' . "\n" . SITE_NAME;
            sendEmail($adminEmail, $adminName, $subjectAdmin, $bodyAdminHtml, $bodyAdminText);
        }

        if ($notifyCustomer && $customerEmail !== '') {
            $subjectCustomer = 'Ticket-Update zu Ihrem Ticket #' . $ticketId;
            $bodyCustomerHtml = buildTicketMailHtml(
                'Update zu Ihrem Ticket #' . $ticketId,
                'Die wichtigsten Änderungen sehen Sie direkt oben. Weitere Angaben und Zusatzinfos finden Sie weiter unten kompakt zusammengefasst.',
                [
                    ['icon' => '🎫', 'label' => 'Ticket', 'value' => '#' . $ticketId],
                    ['icon' => '🏷️', 'label' => 'Betreff', 'value' => $ticketTitle],
                    ['icon' => '🚦', 'label' => 'Status', 'value' => $statusLabel],
                    ['icon' => '👤', 'label' => 'Aktion durch', 'value' => $actorLabel],
                ],
                $safeDescription,
                $safeDetailsHtml,
                $customerTicketUrl,
                'Ticket im Kundenportal öffnen',
                'Kundenportal',
                $statusLabel,
                $footerNote
            );
            $bodyCustomerText = 'Update zu Ihrem Ticket #' . $ticketId . "\n\n"
                . 'Ereignis: ' . $eventLabel . "\n"
                . 'Betreff: ' . $ticketTitle . "\n"
                . 'Status: ' . $statusLabel . "\n"
                . 'Aktion durch: ' . $actorLabel . "\n\n"
                . 'Beschreibung:' . "\n" . $ticketDescription . "\n\n"
                . $detailsText . "\n\n"
                . 'Ticket-Link: ' . $customerTicketUrl . "\n\n"
                . 'Bitte antworten Sie nicht direkt auf diese E-Mail. Nutzen Sie dafür ausschließlich das Ticketsystem.' . "\n\n"
                . 'Mit freundlichen Grüßen' . "\n" . SITE_NAME;
            sendEmail($customerEmail, $customerName, $subjectCustomer, $bodyCustomerHtml, $bodyCustomerText);
        }
    }
}
