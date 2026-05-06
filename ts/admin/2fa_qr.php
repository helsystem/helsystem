<?php
session_start();
if (empty($_SESSION['otpauth_uri'])) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../inc/qr.php';
header('Content-Type: image/png');
header('Cache-Control: no-store');
echo qrPng($_SESSION['otpauth_uri']);
?>
