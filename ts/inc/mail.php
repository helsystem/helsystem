<?php
require_once __DIR__ . '/functions.php';
// 2FA: simple mail wrapper
function sendMail(string $to, string $subject, string $body): bool {
    return sendEmail($to, '', $subject, $body, strip_tags($body));
}
?>
