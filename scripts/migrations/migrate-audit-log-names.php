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
$tableCheck->execute(['audit_log']);
if ((int)$tableCheck->fetchColumn() === 0) {
    fwrite(STDERR, "Table audit_log does not exist. Run schema.sql first.\n");
    exit(1);
}

$changed = 0;

if (!column_exists($pdo, 'audit_log', 'exhibit_name_mm')) {
    $pdo->exec('ALTER TABLE audit_log ADD COLUMN exhibit_name_mm VARCHAR(255) NULL AFTER exhibit_name');
    echo "Added audit_log.exhibit_name_mm.\n";
    $changed++;
}

if (!column_exists($pdo, 'audit_log', 'room_name_mm')) {
    $pdo->exec('ALTER TABLE audit_log ADD COLUMN room_name_mm VARCHAR(255) NULL AFTER room_name');
    echo "Added audit_log.room_name_mm.\n";
    $changed++;
}

$exhibitBackfill = (int)$pdo->exec(
    "UPDATE audit_log a
     JOIN exhibits e ON e.id = a.exhibit_id
     SET a.exhibit_name_mm = NULLIF(e.name_mm, '')
     WHERE a.exhibit_name_mm IS NULL AND a.exhibit_id IS NOT NULL"
);
if ($exhibitBackfill > 0) {
    echo "Backfilled $exhibitBackfill exhibit name snapshot(s).\n";
    $changed += $exhibitBackfill;
}

$roomBackfill = (int)$pdo->exec(
    "UPDATE audit_log a
     JOIN rooms r ON r.id = a.room_id
     SET a.room_name_mm = NULLIF(r.name_mm, '')
     WHERE a.room_name_mm IS NULL AND a.room_id IS NOT NULL"
);
if ($roomBackfill > 0) {
    echo "Backfilled $roomBackfill room name snapshot(s).\n";
    $changed += $roomBackfill;
}

echo $changed === 0
    ? "audit_log name snapshots already migrated.\n"
    : "audit_log name snapshot migration complete ($changed change(s)).\n";
