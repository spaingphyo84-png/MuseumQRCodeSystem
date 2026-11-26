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

function table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);
    return (int)$stmt->fetchColumn() > 0;
}

function column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute([$table, $column]);
    return (int)$stmt->fetchColumn() > 0;
}

function fk_exists(PDO $pdo, string $table, string $column, string $referencedTable): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = ?
           AND COLUMN_NAME = ?
           AND REFERENCED_TABLE_NAME = ?'
    );
    $stmt->execute([$table, $column, $referencedTable]);
    return (int)$stmt->fetchColumn() > 0;
}

function index_exists(PDO $pdo, string $table, string $index): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?'
    );
    $stmt->execute([$table, $index]);
    return (int)$stmt->fetchColumn() > 0;
}

$changed = 0;

if (!table_exists($pdo, 'rooms')) {
    $pdo->exec(
        'CREATE TABLE rooms (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255) NOT NULL,
            name_mm VARCHAR(255),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    echo "Created rooms table.\n";
    $changed++;
}

if (table_exists($pdo, 'exhibits') && !column_exists($pdo, 'exhibits', 'room_id')) {
    $pdo->exec('ALTER TABLE exhibits ADD COLUMN room_id INT NULL AFTER image_path');
    echo "Added exhibits.room_id.\n";
    $changed++;
}

if (table_exists($pdo, 'exhibits') && column_exists($pdo, 'exhibits', 'room_id') && !index_exists($pdo, 'exhibits', 'idx_exhibits_room')) {
    $pdo->exec('ALTER TABLE exhibits ADD INDEX idx_exhibits_room (room_id)');
    echo "Added exhibits.idx_exhibits_room.\n";
    $changed++;
}

if (table_exists($pdo, 'exhibits') && column_exists($pdo, 'exhibits', 'room_id') && !fk_exists($pdo, 'exhibits', 'room_id', 'rooms')) {
    $pdo->exec('ALTER TABLE exhibits ADD CONSTRAINT fk_exhibits_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE SET NULL');
    echo "Added exhibits.room_id foreign key.\n";
    $changed++;
}

if (table_exists($pdo, 'audit_log') && !column_exists($pdo, 'audit_log', 'room_id')) {
    $pdo->exec('ALTER TABLE audit_log ADD COLUMN room_id INT NULL AFTER exhibit_name');
    echo "Added audit_log.room_id.\n";
    $changed++;
}

if (table_exists($pdo, 'audit_log') && !column_exists($pdo, 'audit_log', 'room_name')) {
    $pdo->exec('ALTER TABLE audit_log ADD COLUMN room_name VARCHAR(255) NULL AFTER room_id');
    echo "Added audit_log.room_name.\n";
    $changed++;
}

if (table_exists($pdo, 'audit_log') && column_exists($pdo, 'audit_log', 'room_id') && !fk_exists($pdo, 'audit_log', 'room_id', 'rooms')) {
    $pdo->exec('ALTER TABLE audit_log ADD CONSTRAINT fk_audit_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE SET NULL');
    echo "Added audit_log.room_id foreign key.\n";
    $changed++;
}

echo $changed === 0
    ? "Rooms schema already migrated.\n"
    : "Rooms migration complete ($changed change(s)).\n";
