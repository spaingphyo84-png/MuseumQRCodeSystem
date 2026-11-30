<?php declare(strict_types=1);

require_once __DIR__ . '/../../config/config.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be run from the command line.\n");
}

$pdo = new PDO(
    "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER,
    $DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

function column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute([$table, $column]);
    return (int)$stmt->fetchColumn() > 0;
}

$tableCheck = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
);
$tableCheck->execute(['rooms']);
if ((int)$tableCheck->fetchColumn() === 0) {
    fwrite(STDERR, "Table rooms does not exist. Run schema.sql first.\n");
    exit(1);
}

$changed = 0;

if (!column_exists($pdo, 'rooms', 'description')) {
    $pdo->exec('ALTER TABLE rooms ADD COLUMN description TEXT NULL AFTER name_mm');
    echo "Added rooms.description.\n";
    $changed++;
}

if (!column_exists($pdo, 'rooms', 'description_mm')) {
    $pdo->exec('ALTER TABLE rooms ADD COLUMN description_mm TEXT NULL AFTER description');
    echo "Added rooms.description_mm.\n";
    $changed++;
}

echo $changed === 0
    ? "rooms descriptions already migrated.\n"
    : "rooms description migration complete ($changed change(s)).\n";
