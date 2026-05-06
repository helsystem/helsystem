<?php
// 2FA utilities

// 2FA: Base32 encode
function base32_encode(string $data): string {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $binary = '';
    foreach (str_split($data) as $char) {
        $binary .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
    }
    $encoded = '';
    $fiveBits = str_split($binary, 5);
    foreach ($fiveBits as $bits) {
        if (strlen($bits) < 5) {
            $bits = str_pad($bits, 5, '0', STR_PAD_RIGHT);
        }
        $encoded .= $alphabet[bindec($bits)];
    }
    return $encoded;
}

// 2FA: Base32 decode
function base32_decode(string $b32): string {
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

// 2FA: generate TOTP secret
function totpGenerateSecret(): string {
    return base32_encode(random_bytes(20));
}

// 2FA: verify TOTP code
function totpVerify(string $base32Secret, string $code, int $window = 1): bool {
    $time = floor(time() / 30);
    $secret = base32_decode($base32Secret);
    for ($i = -$window; $i <= $window; $i++) {
        $binaryTime = pack('N*', 0) . pack('N*', $time + $i);
        $hash = hash_hmac('sha1', $binaryTime, $secret, true);
        $offset = ord(substr($hash, -1)) & 0x0F;
        $truncated = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;
        $otp = str_pad((string)($truncated % 1000000), 6, '0', STR_PAD_LEFT);
        if (hash_equals($otp, str_pad($code, 6, '0', STR_PAD_LEFT))) {
            return true;
        }
    }
    return false;
}

// 2FA: build otpauth URI
function totpBuildOtpAuthUri(string $issuer, string $account, string $secret): string {
    return sprintf('otpauth://totp/%s:%s?secret=%s&issuer=%s', rawurlencode($issuer), rawurlencode($account), $secret, rawurlencode($issuer));
}

// 2FA: recovery codes
function generateRecoveryCodes(int $n = 8): array {
    $codes = [];
    for ($i = 0; $i < $n; $i++) {
        $codes[] = strtoupper(substr(bin2hex(random_bytes(6)), 0, 12));
    }
    return $codes;
}

// 2FA: verify and consume recovery code
function verifyAndConsumeRecoveryCode(PDO $db, int $adminId, string $code): bool {
    $stmt = $db->prepare('SELECT totp_recovery_codes FROM admins WHERE id = :id');
    $stmt->execute(['id' => $adminId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return false;
    $codes = json_decode($row['totp_recovery_codes'] ?? '[]', true);
    foreach ($codes as $idx => $hash) {
        if (password_verify($code, $hash)) {
            unset($codes[$idx]);
            $upd = $db->prepare('UPDATE admins SET totp_recovery_codes = :codes WHERE id = :id');
            $upd->execute(['codes' => json_encode(array_values($codes)), 'id' => $adminId]);
            return true;
        }
    }
    return false;
}

// 2FA: issue email fallback code
function issueEmailCode(PDO $db, int $adminId): void {
    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $hash = password_hash($code, PASSWORD_DEFAULT);
    $upd = $db->prepare('UPDATE admins SET email_code = :code, email_code_expires = DATE_ADD(NOW(), INTERVAL 10 MINUTE) WHERE id = :id');
    $upd->execute(['code' => $hash, 'id' => $adminId]);
    $stmt = $db->prepare('SELECT nutzer FROM admins WHERE id = :id');
    $stmt->execute(['id' => $adminId]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);
    $to = filter_var($admin['nutzer'], FILTER_VALIDATE_EMAIL) ? $admin['nutzer'] : (defined('ADMIN_FALLBACK_MAIL') ? ADMIN_FALLBACK_MAIL : '');
    if ($to) {
        sendMail($to, 'Ihr Sicherheitscode', 'Ihr Sicherheitscode lautet: ' . $code);
    }
}

// 2FA: consume email code
function consumeEmailCode(PDO $db, int $adminId, string $code): bool {
    $stmt = $db->prepare('SELECT email_code, email_code_expires FROM admins WHERE id = :id');
    $stmt->execute(['id' => $adminId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || !$row['email_code']) return false;
    if (strtotime($row['email_code_expires']) < time()) return false;
    if (password_verify($code, $row['email_code'])) {
        $upd = $db->prepare('UPDATE admins SET email_code = NULL, email_code_expires = NULL WHERE id = :id');
        $upd->execute(['id' => $adminId]);
        return true;
    }
    return false;
}

// 2FA: simple rate limiting
function rateLimit(string $key, int $maxPerMinute): bool {
    $file = sys_get_temp_dir() . '/rl_' . md5($key);
    $data = ['time' => time(), 'count' => 0];
    if (file_exists($file)) {
        $data = json_decode(file_get_contents($file), true) ?: $data;
        if ($data['time'] + 60 < time()) {
            $data = ['time' => time(), 'count' => 0];
        }
    }
    if ($data['count'] >= $maxPerMinute) {
        return false;
    }
    $data['count']++;
    file_put_contents($file, json_encode($data));
    return true;
}
?>
