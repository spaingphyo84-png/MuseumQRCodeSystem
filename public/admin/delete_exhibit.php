<?php declare(strict_types=1);

require __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/exhibit_files.php';
require_login('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

csrf_check();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    exit('Invalid exhibit ID.');
}

$pdo = new PDO(
    "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER,
    $DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+06:30'"]
);

$stmt = $pdo->prepare('SELECT id, name, name_mm, image_path FROM exhibits WHERE id = ?');
$stmt->execute([$id]);
$exhibit = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$exhibit) {
    header('Location: exhibits.php?msg=missing');
    exit;
}

$imgStmt = $pdo->prepare('SELECT path FROM exhibit_images WHERE exhibit_id = ?');
$imgStmt->execute([$id]);
$imageFiles = $imgStmt->fetchAll(PDO::FETCH_COLUMN);
if ($exhibit['image_path'] !== null && $exhibit['image_path'] !== '') {
    $imageFiles[] = basename((string)$exhibit['image_path']);
}
$imageFiles = array_values(array_unique(array_map('strval', $imageFiles)));

$pdo->beginTransaction();

try {
    $audit = $pdo->prepare(
        'INSERT INTO audit_log (user_id, exhibit_id, exhibit_name, exhibit_name_mm, action) VALUES (?,?,?,?,?)'
    );
    $audit->execute([(int)$_SESSION['user_id'], $id, $exhibit['name'], $exhibit['name_mm'], 'delete']);

    $delete = $pdo->prepare('DELETE FROM exhibits WHERE id = ?');
    $delete->execute([$id]);

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    http_response_code(500);
    exit('Could not delete the exhibit.');
}

$uploadDir = rtrim($UPLOAD_DIR, DIRECTORY_SEPARATOR);
foreach ($imageFiles as $file) {
    remove_upload_if_unused($pdo, $uploadDir . DIRECTORY_SEPARATOR . $file, $UPLOAD_DIR);
}

$qrFile = $uploadDir . DIRECTORY_SEPARATOR . 'qr' . DIRECTORY_SEPARATOR . $id . '.png';
if (is_file($qrFile)) {
    @unlink($qrFile);
}

header('Location: exhibits.php?msg=deleted');
exit;
