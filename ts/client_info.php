<?php
// client_info.php - empfängt Clientdaten per POST

$data = $_POST;
$logfile = __DIR__ . "/client_info.log";

// in Datei schreiben (später kannst du es in DB speichern)
file_put_contents($logfile, date("Y-m-d H:i:s") . " - " . json_encode($data) . PHP_EOL, FILE_APPEND);

echo "OK";