<?php declare(strict_types=1);
require __DIR__ . '/lib/auth.php';
require_login('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

csrf_check();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    header('Location: rooms.php?msg=missing');
    exit;
}

$pdo = new PDO(
    "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER,
    $DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+06:30'"]
);

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT id, name, name_mm FROM rooms WHERE id = ?');
    $stmt->execute([$id]);
    $room = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$room) {
        $pdo->rollBack();
        header('Location: rooms.php?msg=missing');
        exit;
    }

    $audit = $pdo->prepare(
        'INSERT INTO audit_log (user_id, exhibit_id, exhibit_name, exhibit_name_mm, room_id, room_name, room_name_mm, action) VALUES (?,?,?,?,?,?,?,?)'
    );
    $audit->execute([(int)$_SESSION['user_id'], null, null, null, $id, (string)$room['name'], $room['name_mm'], 'delete']);

    $del = $pdo->prepare('DELETE FROM rooms WHERE id = ?');
    $del->execute([$id]);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    header('Location: rooms.php?msg=missing');
    exit;
}

header('Location: rooms.php?msg=deleted');
exit;
