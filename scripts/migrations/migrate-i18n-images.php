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

function table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);
    return (int)$stmt->fetchColumn() > 0;
}

if (!table_exists($pdo, 'exhibits')) {
    fwrite(STDERR, "Table exhibits does not exist. Run schema.sql first.\n");
    exit(1);
}

$changed = 0;

if (!column_exists($pdo, 'exhibits', 'name_mm')) {
    $pdo->exec('ALTER TABLE exhibits ADD COLUMN name_mm VARCHAR(255) NULL AFTER name');
    echo "Added exhibits.name_mm.\n";
    $changed++;
}

if (!column_exists($pdo, 'exhibits', 'description_mm')) {
    $pdo->exec('ALTER TABLE exhibits ADD COLUMN description_mm TEXT NULL AFTER description');
    echo "Added exhibits.description_mm.\n";
    $changed++;
}

if (!table_exists($pdo, 'exhibit_images')) {
    $pdo->exec(
        'CREATE TABLE exhibit_images (
            id INT AUTO_INCREMENT PRIMARY KEY,
            exhibit_id INT NOT NULL,
            path VARCHAR(255) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (exhibit_id) REFERENCES exhibits(id) ON DELETE CASCADE,
            INDEX idx_exhibit_images_exhibit (exhibit_id, sort_order)
        )'
    );
    echo "Created exhibit_images table.\n";
    $changed++;
}

$rows = $pdo->query(
    "SELECT id, image_path FROM exhibits
     WHERE image_path IS NOT NULL AND image_path <> ''
       AND id NOT IN (SELECT DISTINCT exhibit_id FROM exhibit_images)"
)->fetchAll(PDO::FETCH_ASSOC);

$insert = $pdo->prepare('INSERT INTO exhibit_images (exhibit_id, path, sort_order) VALUES (?, ?, 0)');
$backfilled = 0;
foreach ($rows as $row) {
    $insert->execute([(int)$row['id'], basename((string)$row['image_path'])]);
    $backfilled++;
}
if ($backfilled > 0) {
    echo "Backfilled $backfilled image(s) from exhibits.image_path.\n";
    $changed++;
}

echo $changed === 0
    ? "i18n/image schema already migrated.\n"
    : "i18n/image migration complete ($changed change(s)).\n";
