<?php
@set_time_limit(20);
define('HEL_SECURE_CONFIG_LOADER', true);
require dirname(__DIR__, 2) . '/login/credentials.php';
$tests = [
    ['port' => 465, 'mode' => 'ssl'],
    ['port' => 587, 'mode' => 'tls'],
    ['port' => 25, 'mode' => 'tls'],
    ['port' => 25, 'mode' => 'none'],
];
foreach ($tests as $test) {
    $host = CRED_SMTP_HOST;
    $port = (int) $test['port'];
    $mode = $test['mode'];
    $remote = ($mode === 'ssl' ? 'ssl://' : '') . $host;
    $errno = 0;
    $errstr = '';
    $start = microtime(true);
    $fp = @fsockopen($remote, $port, $errno, $errstr, 8);
    $elapsed = round((microtime(true) - $start) * 1000);
    echo "TEST port={$port} mode={$mode} connect=" . ($fp ? 'ok' : 'fail') . " errno={$errno} err=" . trim($errstr) . " time_ms={$elapsed}\n";
    if (!$fp) {
        continue;
    }
    stream_set_timeout($fp, 8);
    $banner = fgets($fp, 512);
    echo 'BANNER ' . trim((string) $banner) . "\n";
    fwrite($fp, "EHLO helsystem.de\r\n");
    while (($line = fgets($fp, 512)) !== false) {
        echo 'EHLO ' . trim($line) . "\n";
        if (preg_match('/^250 /', $line)) {
            break;
        }
    }
    if ($mode === 'tls' && $port !== 465) {
        fwrite($fp, "STARTTLS\r\n");
        $tls = fgets($fp, 512);
        echo 'STARTTLS ' . trim((string) $tls) . "\n";
    }
    fwrite($fp, "QUIT\r\n");
    fclose($fp);
}
