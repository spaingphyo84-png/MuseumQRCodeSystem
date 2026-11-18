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

function column_nullable(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT IS_NULLABLE FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute([$table, $column]);
    return $stmt->fetchColumn() === 'YES';
}

function exhibit_fk(PDO $pdo): ?array
{
    $stmt = $pdo->query(
        "SELECT k.CONSTRAINT_NAME, r.DELETE_RULE
         FROM information_schema.KEY_COLUMN_USAGE k
         JOIN information_schema.REFERENTIAL_CONSTRAINTS r
           ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
          AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
         WHERE k.TABLE_SCHEMA = DATABASE()
           AND k.TABLE_NAME = 'audit_log'
           AND k.COLUMN_NAME = 'exhibit_id'
           AND k.REFERENCED_TABLE_NAME = 'exhibits'
         LIMIT 1"
    );
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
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
$fk = exhibit_fk($pdo);

if ($fk !== null && $fk['DELETE_RULE'] !== 'SET NULL') {
    $name = str_replace('`', '``', (string)$fk['CONSTRAINT_NAME']);
    $pdo->exec("ALTER TABLE audit_log DROP FOREIGN KEY `$name`");
    echo "Dropped old exhibit foreign key ({$fk['CONSTRAINT_NAME']}, {$fk['DELETE_RULE']}).\n";
    $fk = null;
    $changed++;
}

if (!column_exists($pdo, 'audit_log', 'exhibit_name')) {
    $pdo->exec('ALTER TABLE audit_log ADD COLUMN exhibit_name VARCHAR(255) NULL AFTER exhibit_id');
    echo "Added audit_log.exhibit_name.\n";
    $changed++;
}

if (!column_nullable($pdo, 'audit_log', 'exhibit_id')) {
    $pdo->exec('ALTER TABLE audit_log MODIFY exhibit_id INT NULL');
    echo "Made audit_log.exhibit_id nullable.\n";
    $changed++;
}

$fk = exhibit_fk($pdo);
if ($fk === null) {
    $pdo->exec(
        'ALTER TABLE audit_log
         ADD CONSTRAINT fk_audit_exhibit
         FOREIGN KEY (exhibit_id) REFERENCES exhibits(id) ON DELETE SET NULL'
    );
    echo "Added fk_audit_exhibit (ON DELETE SET NULL).\n";
    $changed++;
}

echo $changed === 0
    ? "audit_log already migrated.\n"
    : "audit_log migration complete ($changed change(s)).\n";
