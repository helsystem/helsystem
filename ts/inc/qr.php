<?php
// 2FA: generate QR code PNG via API with robust fallbacks
function qrPng(string $data): string {
    // Primary external service
    $url = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=' . urlencode($data);
    $png = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $png = curl_exec($ch);
        curl_close($ch);
    }
    if ($png === '' || $png === false) {
        $png = @file_get_contents($url);
    }
    if ($png === '' || $png === false) {
        // Fallback: simple GD placeholder to avoid broken image
        if (function_exists('imagecreatetruecolor')) {
            $im = imagecreatetruecolor(200, 200);
            $bg = imagecolorallocate($im, 0, 0, 0);
            imagefilledrectangle($im, 0, 0, 200, 200, $bg);
            $fg = imagecolorallocate($im, 255, 0, 0);
            imagestring($im, 4, 30, 90, 'QR ERR', $fg);
            ob_start();
            imagepng($im);
            $png = ob_get_clean();
            imagedestroy($im);
        } else {
            $png = '';
        }
    }
    return $png;
}
?>
