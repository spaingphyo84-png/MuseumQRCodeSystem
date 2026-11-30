<?php declare(strict_types=1);
if (count(get_included_files()) === 1) {
    http_response_code(403);
    exit;
}

function visitor_session_key(): string
{
    $key = $_COOKIE['museum_vid'] ?? '';
    if (is_string($key) && preg_match('/^[a-f0-9]{32}$/', $key)) {
        return $key;
    }

    $key = bin2hex(random_bytes(16));
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    setcookie('museum_vid', $key, [
        'expires' => time() + 31536000,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    return $key;
}

function track_exhibit_view(PDO $pdo, int $exhibitId): void
{
    if ($exhibitId <= 0) {
        return;
    }

    $key = visitor_session_key();
    $stmt = $pdo->prepare(
        'INSERT INTO exhibit_views (exhibit_id, exhibit_name, exhibit_name_en, exhibit_name_mm, session_key, viewed_at)
         SELECT e.id, COALESCE(NULLIF(e.name_mm, \'\'), e.name), e.name, NULLIF(e.name_mm, \'\'), ?, NOW()
         FROM exhibits e
         WHERE e.id = ?
           AND NOT EXISTS (
               SELECT 1 FROM exhibit_views v
               WHERE v.session_key = ?
                 AND v.exhibit_id = e.id
                 AND v.viewed_at > NOW() - INTERVAL 30 MINUTE
           )'
    );
    $stmt->execute([$key, $exhibitId, $key]);
}
