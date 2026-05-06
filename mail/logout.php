<?php
session_start();

require_once __DIR__ . '/config.php';

unset($_SESSION['mail_admin_id']);
unset($_SESSION['mail_admin_username']);
unset($_SESSION['mail_admin_domains']);
unset($_SESSION['mail_selected_domain']);
unset($_SESSION['mail_csrf_token']);
unset($_SESSION['mail_flash']);
unset($_SESSION['mail_selected_mailbox']);

header('Location: /mail/index.php');
exit;
