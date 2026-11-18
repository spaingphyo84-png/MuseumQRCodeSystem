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

$columns = [
    'note' => 'VARCHAR(255) NULL',
    'note_mm' => 'VARCHAR(255) NULL',
];

$changed = 0;
foreach ($columns as $name => $definition) {
    if (!column_exists($pdo, 'exhibits', $name)) {
        $pdo->exec("ALTER TABLE exhibits ADD COLUMN $name $definition");
        echo "Added exhibits.$name.\n";
        $changed++;
    }
}

echo $changed === 0
    ? "Note schema already migrated.\n"
    : "Note migration complete ($changed change(s)).\n";
