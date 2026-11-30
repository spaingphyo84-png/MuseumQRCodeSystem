<?php declare(strict_types=1);
require __DIR__ . '/lib/auth.php';
require_login('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

csrf_check();

$pdo = new PDO(
    "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER,
    $DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+06:30'"]
);

$id = (int)($_POST['id'] ?? 0);
$isEdit = $id > 0;
$name = trim((string)($_POST['name'] ?? ''));
$nameMm = trim((string)($_POST['name_mm'] ?? ''));
$description = trim((string)($_POST['description'] ?? ''));
$descriptionMm = trim((string)($_POST['description_mm'] ?? ''));

if ($name === '' && $nameMm === '') {
    header('Location: rooms.php?msg=required');
    exit;
}

try {
    $pdo->beginTransaction();

    if ($isEdit) {
        $exists = $pdo->prepare('SELECT id FROM rooms WHERE id = ?');
        $exists->execute([$id]);
        if (!$exists->fetchColumn()) {
            $pdo->rollBack();
            header('Location: rooms.php?msg=missing');
            exit;
        }

        $stmt = $pdo->prepare('UPDATE rooms SET name = ?, name_mm = ?, description = ?, description_mm = ? WHERE id = ?');
        $stmt->execute([$name, $nameMm, $description, $descriptionMm, $id]);
        $action = 'update';
    } else {
        $stmt = $pdo->prepare('INSERT INTO rooms (name, name_mm, description, description_mm) VALUES (?, ?, ?, ?)');
        $stmt->execute([$name, $nameMm, $description, $descriptionMm]);
        $id = (int)$pdo->lastInsertId();
        $action = 'create';
    }

    $audit = $pdo->prepare(
        'INSERT INTO audit_log (user_id, exhibit_id, exhibit_name, exhibit_name_mm, room_id, room_name, room_name_mm, action) VALUES (?,?,?,?,?,?,?,?)'
    );
    $audit->execute([(int)$_SESSION['user_id'], null, null, null, $id, $name, $nameMm, $action]);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    header('Location: rooms.php?msg=required');
    exit;
}

header('Location: rooms.php?msg=' . ($action === 'create' ? 'created' : 'updated'));
exit;
