<?php
/**
 * Fetch unread ticket reply emails via IMAP and store them as comments.
 *
 * @param PDO $pdo Database connection
 * @return array{checked:int,processed:int,errors:array<int,string>} Summary of the run
 */
function ingestTicketEmails(PDO $pdo): array {
    require_once __DIR__ . '/functions.php';

    $logFile = __DIR__ . '/../cron/email_ingest_debug.log';
    $result = ['checked' => 0, 'processed' => 0, 'errors' => []];

    $logPrefix = date('[Y-m-d H:i:s] ');

    if (!function_exists('imap_open')) {
        $msg = 'IMAP extension not loaded';
        file_put_contents($logFile, $logPrefix . $msg . PHP_EOL, FILE_APPEND);
        $result['errors'][] = $msg;
        return $result;
    }

    $mailbox = sprintf('{%s:%d/imap/%s/novalidate-cert}%s', IMAP_HOST, IMAP_PORT, IMAP_ENCRYPTION, IMAP_FOLDER);
    $inbox = @imap_open($mailbox, IMAP_USERNAME, IMAP_PASSWORD);
    if (!$inbox) {
        $msg = 'IMAP connection failed: ' . imap_last_error();
        file_put_contents($logFile, $logPrefix . $msg . PHP_EOL, FILE_APPEND);
        $result['errors'][] = $msg;
        return $result;
    }

    $emails = imap_search($inbox, 'UNSEEN') ?: [];
    $result['checked'] = count($emails);
    $emails = array_slice($emails, 0, (int)IMAP_MAX_PER_RUN);

    foreach ($emails as $msgno) {
        $status = processMessage($pdo, $inbox, $msgno, $logFile);
        if ($status === true) {
            $result['processed']++;
        } else {
            $result['errors'][] = $status;
        }
    }

    imap_close($inbox);
    file_put_contents($logFile, $logPrefix . json_encode($result) . PHP_EOL, FILE_APPEND);
    return $result;
}

/**
 * Process single IMAP message.
 *
 * @param PDO    $pdo
 * @param resource $inbox
 * @param int    $msgno
 * @param string $logFile
 * @return true|string True on success, otherwise error message
 */
function processMessage(PDO $pdo, $inbox, int $msgno, string $logFile) {
    $header = imap_headerinfo($inbox, $msgno);
    $subject = imap_utf8($header->subject ?? '');
    $rawHeaders = imap_fetchheader($inbox, $msgno);
    $parsedHeaders = imap_rfc822_parse_headers($rawHeaders);

    $ticketId = null;
    if (preg_match('/Ticket\s*#\s*(\d{1,10})/i', $subject, $m)) {
        $ticketId = (int)$m[1];
    } elseif (!empty($parsedHeaders->in_reply_to) && preg_match('/Ticket\s*#\s*(\d{1,10})/i', $parsedHeaders->in_reply_to, $m)) {
        $ticketId = (int)$m[1];
    } elseif (!empty($parsedHeaders->references) && preg_match('/Ticket\s*#\s*(\d{1,10})/i', $parsedHeaders->references, $m)) {
        $ticketId = (int)$m[1];
    }

    if (!$ticketId) {
        imap_setflag_full($inbox, (string)$msgno, "\\Seen");
        return 'Ticket-ID not found in message ' . $msgno;
    }

    $from = $header->from[0] ?? null;
    $fromEmail = $from ? strtolower($from->mailbox . '@' . $from->host) : '';
    $fromName = $from ? imap_utf8($from->personal ?? $fromEmail) : '';

    $structure = imap_fetchstructure($inbox, $msgno);
    $body = fetchBody($inbox, $msgno, $structure);
    if ($body === '') {
        imap_setflag_full($inbox, (string)$msgno, "\\Seen");
        return 'Body empty for message ' . $msgno;
    }

    $body = cleanMailBody($body);
    if ($body === '') {
        imap_setflag_full($inbox, (string)$msgno, "\\Seen");
        return 'No new text in message ' . $msgno;
    }

    $stmtTicket = $pdo->prepare("SELECT beschreibung, ersteller_email, ersteller_name FROM tickets WHERE id = :id LIMIT 1");
    $stmtTicket->execute(['id' => $ticketId]);
    $ticket = $stmtTicket->fetch(PDO::FETCH_ASSOC);
    if (!$ticket) {
        imap_setflag_full($inbox, (string)$msgno, "\\Seen");
        return 'Ticket not found: ' . $ticketId;
    }

    $stmt = $pdo->prepare("INSERT INTO ticket_kommentare (ticket_id, autor, kommentar, erstellt_am) VALUES (:t, :a, :c, NOW())");
    $stmt->execute([
        't' => $ticketId,
        'a' => $fromName,
        'c' => $body
    ]);

    notifyCommentChange(
        $ticketId,
        $ticket['beschreibung'],
        $fromName,
        $body,
        $ticket['ersteller_email'],
        $ticket['ersteller_name'],
        $fromEmail
    );

    if (IMAP_PROCESSED_FOLDER) {
        @imap_mail_move($inbox, (string)$msgno, IMAP_PROCESSED_FOLDER);
        imap_expunge($inbox);
    } else {
        imap_setflag_full($inbox, (string)$msgno, "\\Seen");
    }

    file_put_contents($logFile, date('[Y-m-d H:i:s] ') . "Processed message {$msgno} for ticket {$ticketId}" . PHP_EOL, FILE_APPEND);
    return true;
}

/**
 * Remove quoted text, signatures and excess blank lines from an email body.
 */
function cleanMailBody(string $body): string {
    // Normalize line breaks
    $body = str_replace(["\r\n", "\r"], "\n", $body);

    // Cut at common reply markers
    $markers = [
        "/\nOn .*wrote:/i",
        "/\nAm .*schrieb .*:/i",
        "/\n-----Original Message-----/i",
        "/\nVon:.*$/i",
    ];
    foreach ($markers as $pattern) {
        if (preg_match($pattern, $body, $m, PREG_OFFSET_CAPTURE)) {
            $body = substr($body, 0, $m[0][1]);
        }
    }

    // Signature separator
    $sigPos = strpos($body, "\n-- ");
    if ($sigPos === false) {
        $sigPos = strpos($body, "\n--\n");
    }
    if ($sigPos !== false) {
        $body = substr($body, 0, $sigPos);
    }

    // Reduce multiple blank lines
    $body = preg_replace("/\n{2,}/", "\n", $body);

    $body = trim($body);
    return mb_substr($body, 0, 5000);
}

/**
 * Recursively fetch preferred body part (plain text preferred, HTML stripped as fallback)
 */
function fetchBody($inbox, int $msgno, $structure, string $partNo = ''): string {
    if ($structure->type == 1 && isset($structure->parts)) {
        $index = 1;
        foreach ($structure->parts as $part) {
            $sub = $partNo === '' ? (string)$index : $partNo . '.' . $index;
            $data = fetchBody($inbox, $msgno, $part, $sub);
            if ($data !== '') {
                return $data;
            }
            $index++;
        }
        return '';
    }

    $part = $partNo === '' ? '1' : $partNo;
    $data = imap_fetchbody($inbox, $msgno, $part);
    switch ($structure->encoding) {
        case 3: $data = base64_decode($data); break; // BASE64
        case 4: $data = quoted_printable_decode($data); break; // QUOTED-PRINTABLE
    }

    $charset = 'UTF-8';
    if (!empty($structure->parameters)) {
        foreach ($structure->parameters as $param) {
            if (strtolower($param->attribute) === 'charset') {
                $charset = $param->value;
                break;
            }
        }
    }
    $data = mb_convert_encoding($data, 'UTF-8', $charset);

    if ($structure->type == 0) { // text
        if (strtolower($structure->subtype) === 'plain') {
            return trim($data);
        }
        if (strtolower($structure->subtype) === 'html') {
            return trim(strip_tags($data));
        }
    }
    return '';
}
