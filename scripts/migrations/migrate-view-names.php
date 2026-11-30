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
$tableCheck->execute(['exhibit_views']);
if ((int)$tableCheck->fetchColumn() === 0) {
    fwrite(STDERR, "Table exhibit_views does not exist. Run schema.sql first.\n");
    exit(1);
}

$changed = 0;

if (!column_exists($pdo, 'exhibit_views', 'exhibit_name_en')) {
    $pdo->exec('ALTER TABLE exhibit_views ADD COLUMN exhibit_name_en VARCHAR(255) NULL AFTER exhibit_name');
    echo "Added exhibit_views.exhibit_name_en.\n";
    $changed++;
}

if (!column_exists($pdo, 'exhibit_views', 'exhibit_name_mm')) {
    $pdo->exec('ALTER TABLE exhibit_views ADD COLUMN exhibit_name_mm VARCHAR(255) NULL AFTER exhibit_name_en');
    echo "Added exhibit_views.exhibit_name_mm.\n";
    $changed++;
}

$linkedBackfill = (int)$pdo->exec(
    "UPDATE exhibit_views v
     JOIN exhibits e ON e.id = v.exhibit_id
     SET v.exhibit_name_en = e.name,
         v.exhibit_name_mm = NULLIF(e.name_mm, '')
     WHERE v.exhibit_name_en IS NULL AND v.exhibit_name_mm IS NULL"
);
if ($linkedBackfill > 0) {
    echo "Backfilled $linkedBackfill linked view snapshot(s).\n";
    $changed += $linkedBackfill;
}

$legacyBackfill = (int)$pdo->exec(
    "UPDATE exhibit_views
     SET exhibit_name_mm = exhibit_name
     WHERE exhibit_name IS NOT NULL
       AND exhibit_name_en IS NULL
       AND exhibit_name_mm IS NULL"
);
if ($legacyBackfill > 0) {
    echo "Backfilled $legacyBackfill legacy view snapshot(s).\n";
    $changed += $legacyBackfill;
}

echo $changed === 0
    ? "exhibit_views name snapshots already migrated.\n"
    : "exhibit_views name snapshot migration complete ($changed change(s)).\n";
