<?php
// 2FA: guard to ensure second factor
if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}
$stmt = $pdo->prepare('SELECT totp_enabled FROM admins WHERE id=:id');
$stmt->execute(['id'=>$_SESSION['admin_id']]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
if ($row && $row['totp_enabled'] && empty($_SESSION['admin_2fa_ok'])) {
    header('Location: 2fa_verify.php');
    exit;
}
?>
