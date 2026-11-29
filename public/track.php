<?php declare(strict_types=1);

require __DIR__ . '/../config/config.php';
require __DIR__ . '/lib/tracking.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? '') === '443')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

$origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
if ($origin !== '') {
    $originHost = parse_url($origin, PHP_URL_HOST);
    $expectedHost = parse_url(
        ($https ? 'https' : 'http') . '://' . (string)($_SERVER['HTTP_HOST'] ?? ''),
        PHP_URL_HOST
    );
    if (!is_string($originHost) || $originHost !== $expectedHost) {
        http_response_code(403);
        exit('Forbidden.');
    }
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id <= 0) {
    http_response_code(400);
    exit('Invalid exhibit ID.');
}

$pdo = new PDO(
    "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER,
    $DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+06:30'"]
);

track_exhibit_view($pdo, (int)$id);
http_response_code(204);
