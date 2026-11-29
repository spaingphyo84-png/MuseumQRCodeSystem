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

function db_has(PDO $pdo, string $sql, array $params): bool
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn() > 0;
}

$changed = 0;
$tableExists = db_has(
    $pdo,
    'SELECT COUNT(*) FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
    ['exhibit_views']
);

if (!$tableExists) {
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS exhibit_views (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            exhibit_id INT NULL,
            exhibit_name VARCHAR(255) NULL,
            session_key CHAR(32) NOT NULL,
            viewed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_views_time (viewed_at),
            INDEX idx_views_exhibit_time (exhibit_id, viewed_at),
            INDEX idx_views_dedupe (session_key, exhibit_id, viewed_at),
            FOREIGN KEY (exhibit_id) REFERENCES exhibits(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    echo "Created exhibit_views.\n";
    $changed++;
} else {
    if (!db_has(
        $pdo,
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        ['exhibit_views', 'exhibit_name']
    )) {
        $pdo->exec('ALTER TABLE exhibit_views ADD COLUMN exhibit_name VARCHAR(255) NULL AFTER exhibit_id');
        echo "Added exhibit_views.exhibit_name.\n";
        $changed++;
    }

    $indexes = [
        'idx_views_time' => 'CREATE INDEX idx_views_time ON exhibit_views (viewed_at)',
        'idx_views_exhibit_time' => 'CREATE INDEX idx_views_exhibit_time ON exhibit_views (exhibit_id, viewed_at)',
        'idx_views_dedupe' => 'CREATE INDEX idx_views_dedupe ON exhibit_views (session_key, exhibit_id, viewed_at)',
    ];
    foreach ($indexes as $name => $sql) {
        if (!db_has(
            $pdo,
            'SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            ['exhibit_views', $name]
        )) {
            $pdo->exec($sql);
            echo "Added index $name.\n";
            $changed++;
        }
    }

    $fkStmt = $pdo->prepare(
        "SELECT k.CONSTRAINT_NAME, r.DELETE_RULE
         FROM information_schema.KEY_COLUMN_USAGE k
         JOIN information_schema.REFERENTIAL_CONSTRAINTS r
           ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
          AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
         WHERE k.TABLE_SCHEMA = DATABASE()
           AND k.TABLE_NAME = 'exhibit_views'
           AND k.COLUMN_NAME = 'exhibit_id'
           AND k.REFERENCED_TABLE_NAME = 'exhibits'
         LIMIT 1"
    );
    $fkStmt->execute();
    $fk = $fkStmt->fetch(PDO::FETCH_ASSOC);

    if ($fk !== false && ($fk['DELETE_RULE'] ?? '') !== 'SET NULL') {
        $name = str_replace('`', '``', (string)$fk['CONSTRAINT_NAME']);
        $pdo->exec("ALTER TABLE exhibit_views DROP FOREIGN KEY `$name`");
        echo "Dropped old exhibit foreign key ({$fk['CONSTRAINT_NAME']}).\n";
        $fk = false;
        $changed++;
    }

    if ($fk === false) {
        $pdo->exec(
            'ALTER TABLE exhibit_views
             ADD CONSTRAINT fk_views_exhibit
             FOREIGN KEY (exhibit_id) REFERENCES exhibits(id) ON DELETE SET NULL'
        );
        echo "Added fk_views_exhibit (ON DELETE SET NULL).\n";
        $changed++;
    }
}

echo $changed === 0
    ? "exhibit_views already migrated.\n"
    : "exhibit_views migration complete ($changed change(s)).\n";
