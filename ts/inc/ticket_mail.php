<?php

if (!function_exists('sendTicketSystemEmail')) {
    /**
     * Direkter Versand einer Ticketsystem-Mail (für Queue-Worker).
     */
    function sendTicketSystemEmail(string $to, string $name, string $subject, string $htmlBody, string $textBody = ''): bool
    {
        $to = trim($to);
        if ($to === '' || trim($subject) === '' || trim($htmlBody) === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            error_log('Ticket-Mail ungültige Parameter (leer): Empfänger/Betreff/HTML fehlen.');
            return false;
        }
        if (!function_exists('sendEmail')) {
            error_log('Ticket-Mail Versand fehlgeschlagen: Basisfunktion sendEmail() nicht verfügbar.');
            return false;
        }

        $noticeHtml = '<p style="margin-top:18px;font-size:13px;line-height:1.5;color:#475569;">Hinweis: Bitte antworten Sie nicht direkt auf diese E-Mail. Nutzen Sie für Rückmeldungen ausschließlich das Ticketsystem.</p>';
        $noticeText = "\n\nHinweis: Bitte antworten Sie nicht direkt auf diese E-Mail. Nutzen Sie für Rückmeldungen ausschließlich das Ticketsystem.\n";

        $finalHtmlBody = $htmlBody . $noticeHtml;
        $finalTextBody = trim($textBody) !== ''
            ? $textBody . $noticeText
            : trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $htmlBody))) . $noticeText;

        $prevSocketTimeout = ini_get('default_socket_timeout');
        if ($prevSocketTimeout === false || $prevSocketTimeout === '') {
            $prevSocketTimeout = '60';
        }

        @ini_set('default_socket_timeout', '20');
        @set_time_limit(30);

        try {
            $result = (bool) sendEmail($to, $name, $subject, $finalHtmlBody, $finalTextBody);
            if (!$result) {
                error_log('Ticket-Mail Versand fehlgeschlagen (sendEmail=false) an ' . $to . ' | Betreff: ' . $subject);
            }
            return $result;
        } catch (Throwable $e) {
            error_log('Ticket-Mail Exception an ' . $to . ' | Betreff: ' . $subject . ' | Fehler: ' . $e->getMessage());
            return false;
        } finally {
            @ini_set('default_socket_timeout', (string) $prevSocketTimeout);
        }
    }
}
