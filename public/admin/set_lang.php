<?php declare(strict_types=1);
require __DIR__ . '/lib/auth.php';

$lang = (string)($_GET['lang'] ?? ADMIN_DEFAULT_LANG);
if (!in_array($lang, ADMIN_LANGS, true)) {
    $lang = ADMIN_DEFAULT_LANG;
}

setcookie(ADMIN_LANG_COOKIE, $lang, [
    'expires' => time() + 60 * 60 * 24 * 365,
    'path' => '/admin/',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'httponly' => true,
    'samesite' => 'Lax',
]);

$target = 'index.php';
$referer = (string)($_SERVER['HTTP_REFERER'] ?? '');
if ($referer !== '') {
    $parts = parse_url($referer);
    $host = strtolower((string)($parts['host'] ?? ''));
    $reqHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $reqHost = preg_replace('/:\d+$/', '', $reqHost) ?? $reqHost;
    if ($host === '' || $host === $reqHost) {
        $path = (string)($parts['path'] ?? '');
        if (str_starts_with($path, '/admin/')) {
            $target = $path;
            if (!empty($parts['query'])) {
                $target .= '?' . $parts['query'];
            }
        }
    }
}

header('Location: ' . $target);
exit;
