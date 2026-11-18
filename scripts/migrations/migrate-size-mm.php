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
    'length_mm' => 'VARCHAR(255) NULL',
    'width_mm' => 'VARCHAR(255) NULL',
    'height_mm' => 'VARCHAR(255) NULL',
    'diameter_mm' => 'VARCHAR(255) NULL',
    'weight_mm' => 'VARCHAR(255) NULL',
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
    ? "Size MM schema already migrated.\n"
    : "Size MM migration complete ($changed change(s)).\n";
