<?php
/**
 * Einfache TOTP-Validierung für die Zwei-Faktor-Authentifizierung.
 * Diese Implementierung ist bewusst leichtgewichtig und benötigt
 * keine externen Abhängigkeiten.
 */

/**
 * Dekodiert einen Base32-String in binäre Daten.
 *
 * @param string $b32 Der Base32-codierte String.
 * @return string Binärdaten.
 */
function base32_decode($b32) {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $b32 = strtoupper($b32);
    $buffer = 0;
    $bitsLeft = 0;
    $result = '';
    $len = strlen($b32);
    for ($i = 0; $i < $len; $i++) {
        $val = strpos($alphabet, $b32[$i]);
        if ($val === false) {
            continue;
        }
        $buffer = ($buffer << 5) | $val;
        $bitsLeft += 5;
        if ($bitsLeft >= 8) {
            $bitsLeft -= 8;
            $result .= chr(($buffer >> $bitsLeft) & 0xFF);
        }
    }
    return $result;
}

/**
 * Prüft, ob der übergebene Code zum gegebenen TOTP-Secret passt.
 *
 * @param string $secret  Base32-codiertes TOTP-Secret.
 * @param string $code    6-stelliger Code aus der Authenticator-App.
 * @param int    $window  Zeitfenster, das geprüft werden soll (Standard: +/- 30 Sekunden).
 * @return bool
 */
function verify_totp($secret, $code, $window = 1) {
    $time = floor(time() / 30);
    $secret = base32_decode($secret);
    for ($i = -$window; $i <= $window; $i++) {
        $binaryTime = pack('N*', 0) . pack('N*', $time + $i);
        $hash = hash_hmac('sha1', $binaryTime, $secret, true);
        $offset = ord(substr($hash, -1)) & 0x0F;
        $truncated = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;
        $otp = $truncated % 1000000;
        if (hash_equals(str_pad($otp, 6, '0', STR_PAD_LEFT), str_pad($code, 6, '0', STR_PAD_LEFT))) {
            return true;
        }
    }
    return false;
}
