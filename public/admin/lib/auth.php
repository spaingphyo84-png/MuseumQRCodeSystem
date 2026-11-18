<?php declare(strict_types=1);
if (count(get_included_files()) === 1) { http_response_code(403); exit; }

require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/i18n.php';

const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_LOCK_SECONDS = 900;

if (PHP_SAPI !== 'cli') {
    if (session_status() === PHP_SESSION_NONE) {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

function no_store(): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}

function csrf_token(): string
{
    return (string)($_SESSION['csrf_token'] ?? '');
}

function csrf_check(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(400);
        exit('Invalid CSRF token.');
    }
}

function require_login(?string $role = null): void
{
    no_store();

    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }

    if ($role !== null && ($_SESSION['role'] ?? '') !== $role) {
        http_response_code(403);
        exit('Forbidden.');
    }
}

function logout(): void
{
    $_SESSION = [];

    if (PHP_SAPI !== 'cli' && ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function login_throttle_key(string $username): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
    return sys_get_temp_dir()
        . '/qrscan-login-'
        . hash('sha256', strtolower($username) . '|' . $ip);
}

function login_throttle_read(string $username): array
{
    $file = login_throttle_key($username);
    if (!is_file($file)) {
        return [];
    }
    $data = json_decode((string)@file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

function login_throttle_remaining(string $username): int
{
    $data = login_throttle_read($username);
    return max(0, (int)($data['locked_until'] ?? 0) - time());
}

function login_throttle_fail(string $username): void
{
    $file = login_throttle_key($username);
    $data = login_throttle_read($username);
    $data['failures'] = (int)($data['failures'] ?? 0) + 1;

    if ($data['failures'] >= LOGIN_MAX_ATTEMPTS) {
        $data['failures'] = 0;
        $data['locked_until'] = time() + LOGIN_LOCK_SECONDS;
    }

    @file_put_contents($file, json_encode($data), LOCK_EX);
}

function login_throttle_clear(string $username): void
{
    @unlink(login_throttle_key($username));
}

