<?php
@set_time_limit(30);
define('HEL_SECURE_CONFIG_LOADER', true);
require dirname(__DIR__, 2) . '/ts/inc/config.php';
require dirname(__DIR__, 2) . '/ts/inc/functions.php';
$mail = new \PHPMailer\PHPMailer\PHPMailer(true);
try {
    $mail->isSMTP();
    $mail->Timeout = 10;
    $mail->SMTPKeepAlive = false;
    $mail->SMTPDebug = 2;
    $mail->Debugoutput = function($str, $level) { echo "DBG[$level] $str\n"; };
    $mail->Host = SMTP_HOST;
    $mail->SMTPAuth = true;
    $mail->Username = SMTP_USERNAME;
    $mail->Password = SMTP_PASSWORD;
    $mail->Port = (int) SMTP_PORT;
    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
    $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
    $mail->addAddress('info@helsystem.de', 'Test');
    $mail->Subject = 'SMTP Auth Test ' . date('c');
    $mail->Body = 'SMTP Auth Test';
    $mail->AltBody = 'SMTP Auth Test';
    $ok = $mail->send();
    echo "RESULT=" . ($ok ? 'OK' : 'FAIL') . "\n";
} catch (Throwable $e) {
    echo 'EXCEPTION=' . $e->getMessage() . "\n";
}
