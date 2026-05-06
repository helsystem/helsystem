<?php
if (!defined('AUTH_FLOW_MAX_ATTEMPTS')) {
    define('AUTH_FLOW_MAX_ATTEMPTS', 5);
}

if (!defined('AUTH_FLOW_CODE_TTL')) {
    define('AUTH_FLOW_CODE_TTL', 300);
}

function auth_flow_require_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
}

function auth_flow_issue(string $context, callable $sender, array $data = []): bool
{
    auth_flow_require_session();

    try {
        $code = (string) random_int(100000, 999999);
    } catch (Throwable $e) {
        $code = str_pad((string) mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    $sent = $sender($code, $data);

    if (!$sent) {
        return false;
    }

    if (!isset($_SESSION['auth_flow']) || !is_array($_SESSION['auth_flow'])) {
        $_SESSION['auth_flow'] = [];
    }

    $_SESSION['auth_flow'][$context] = [
        'code_hash' => password_hash($code, PASSWORD_DEFAULT),
        'expires'   => time() + AUTH_FLOW_CODE_TTL,
        'attempts'  => 0,
        'data'      => $data,
    ];

    return true;
}

function auth_flow_get_pending(string $context): ?array
{
    auth_flow_require_session();

    $pending = $_SESSION['auth_flow'][$context] ?? null;

    if (!is_array($pending)) {
        return null;
    }

    if (($pending['expires'] ?? 0) < time()) {
        unset($_SESSION['auth_flow'][$context]);
        return null;
    }

    return $pending;
}

function auth_flow_clear(string $context): void
{
    auth_flow_require_session();
    if (isset($_SESSION['auth_flow'][$context])) {
        unset($_SESSION['auth_flow'][$context]);
    }
}

function auth_flow_verify(string $context, string $codeInput): array
{
    auth_flow_require_session();

    $pending = auth_flow_get_pending($context);

    if (!$pending) {
        return ['status' => 'missing'];
    }

    $code = preg_replace('/\D+/', '', $codeInput);

    if (strlen($code) !== 6) {
        return ['status' => 'length'];
    }

    if (!password_verify($code, (string) ($pending['code_hash'] ?? ''))) {
        $attempts = (int) ($pending['attempts'] ?? 0) + 1;

        if ($attempts >= AUTH_FLOW_MAX_ATTEMPTS) {
            auth_flow_clear($context);
            return ['status' => 'locked'];
        }

        $_SESSION['auth_flow'][$context]['attempts'] = $attempts;

        return ['status' => 'mismatch', 'attempts' => $attempts];
    }

    auth_flow_clear($context);

    return ['status' => 'success', 'data' => $pending['data'] ?? []];
}

function auth_flow_mask_email(string $email): string
{
    if ($email === '' || strpos($email, '@') === false) {
        return $email;
    }

    [$local, $domain] = explode('@', $email, 2);
    $localLength = strlen($local);

    if ($localLength <= 2) {
        $maskedLocal = substr($local, 0, 1) . '*';
    } else {
        $maskedLocal = substr($local, 0, 1)
            . str_repeat('*', max(1, $localLength - 2))
            . substr($local, -1);
    }

    return $maskedLocal . '@' . $domain;
}

function auth_flow_icon_svg(string $name, string $class = 'icon'): string
{
    static $icons = [
        'login'         => '<path d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4"></path><path d="M10 17l5-5-5-5"></path><path d="M15 12H3"></path>',
        'lock'          => '<rect x="5" y="11" width="14" height="10" rx="2"></rect><path d="M7 11V7a5 5 0 0110 0v4"></path><path d="M12 16v2"></path>',
        'mail'          => '<rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="M3 7l9 6 9-6"></path>',
        'receipt'       => '<path d="M7 3h10l2 2v14l-2 2H7l-2-2V5z"></path><path d="M9 7h6"></path><path d="M9 11h6"></path><path d="M9 15h4"></path>',
        'ticket'        => '<path d="M4 7h16v4a2 2 0 010 4v4H4v-4a2 2 0 010-4z"></path><path d="M9 9h6"></path><path d="M9 15h4"></path>',
        'shield'        => '<path d="M12 3l8 4v5c0 5-3.5 9-8 9s-8-4-8-9V7z"></path><path d="M9.5 12.5l2.5 2.5 4-5"></path>',
        'check'         => '<path d="M5 12l4 4L19 6"></path>',
        'error'         => '<circle cx="12" cy="12" r="10"></circle><path d="M12 8v4"></path><path d="M12 16h.01"></path>',
        'info'          => '<circle cx="12" cy="12" r="10"></circle><path d="M12 8h.01"></path><path d="M11 12h1v4h1"></path>',
        'key'           => '<path d="M21 2l-2 2"></path><path d="M15 8l-2 2"></path><path d="M9 14l-2 2"></path><path d="M4 20l-2-2"></path><circle cx="17" cy="7" r="3"></circle>',
        'back'          => '<path d="M15 18l-6-6 6-6"></path><path d="M21 12H9"></path>',
    ];

    if (!isset($icons[$name])) {
        $name = 'login';
    }

    $classAttr = htmlspecialchars($class, ENT_QUOTES, 'UTF-8');

    return '<svg class="' . $classAttr . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $icons[$name] . '</svg>';
}
