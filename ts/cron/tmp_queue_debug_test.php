<?php
@set_time_limit(40);
define('HEL_SECURE_CONFIG_LOADER', true);
require dirname(__DIR__, 2) . '/ts/inc/config.php';
require dirname(__DIR__, 2) . '/ts/inc/functions.php';
function sendEmailDebug(string $toEmail, string $toName, string $subject, string $bodyHtml, string $bodyText = ''): bool {
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Timeout = 20;
        $mail->SMTPKeepAlive = false;
        $mail->SMTPDebug = 2;
        $mail->Debugoutput = function($str, $level) { echo "DBG[$level] $str\n"; };
        $smtpHost = (string) SMTP_HOST;
        echo 'HOST=' . $smtpHost . PHP_EOL;
        echo 'PORT=' . SMTP_PORT . PHP_EOL;
        echo 'ENC=' . SMTP_ENCRYPTION . PHP_EOL;
        $mail->Host = $smtpHost;
        $mail->SMTPAuth = true;
        $mail->Username = (string) SMTP_USERNAME;
        $mail->Password = (string) SMTP_PASSWORD;
        $mail->Port = (int) SMTP_PORT;
        $mail->CharSet = 'UTF-8';
        $enc = strtolower((string) SMTP_ENCRYPTION);
        if ($enc === 'ssl' || $enc === 'smtps') {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($enc === 'tls' || $enc === 'starttls') {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        }
        $mail->setFrom((string) MAIL_FROM_EMAIL, (string) MAIL_FROM_NAME);
        $mail->addAddress($toEmail, $toName);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $bodyHtml;
        $mail->AltBody = $bodyText;
        $ok = $mail->send();
        echo 'RESULT=' . ($ok ? 'OK' : 'FAIL') . PHP_EOL;
        return $ok;
    } catch (Throwable $e) {
        echo 'EXCEPTION=' . $e->getMessage() . PHP_EOL;
        return false;
    }
}
sendEmailDebug('info@helsystem.de', 'Test', 'Queue Debug Test ' . date('c'), '<p>Queue Debug Test</p>', 'Queue Debug Test');
