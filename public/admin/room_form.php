<?php declare(strict_types=1);
require __DIR__ . '/lib/auth.php';
require_login('admin');

$pdo = new PDO(
    "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER,
    $DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+06:30'"]
);

$id = (int)($_GET['id'] ?? 0);
$isEdit = $id > 0;
$room = ['name' => '', 'name_mm' => '', 'description' => '', 'description_mm' => ''];

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT id, name, name_mm, description, description_mm FROM rooms WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        echo '<div class="alert alert-warning mb-0">' . htmlspecialchars(t('room.form.not_found')) . '</div>';
        return;
    }
    $room = $row;
}
?>
<form method="post" action="room_save.php" class="admin-form" data-active-lang="en" novalidate>
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <input type="hidden" name="id" value="<?= $isEdit ? (int)$id : 0 ?>">

    <div class="form-lang-switch mb-3" role="group" aria-label="Form language">
        <button type="button" class="active" data-form-lang-btn="en" onclick="setFormLang('en')">English</button>
        <button type="button" data-form-lang-btn="mm" onclick="setFormLang('mm')">မြန်မာ</button>
    </div>
    <p class="form-text mb-3"><?= htmlspecialchars(t('form.lang_hint')) ?></p>

    <div data-form-lang="en">
        <label class="form-label" for="room-name"><?= htmlspecialchars(t('room.form.name_en')) ?></label>
        <input class="form-control mb-3" id="room-name" name="name" value="<?= htmlspecialchars((string)$room['name']) ?>" data-lang-pair="name">
        <label class="form-label" for="room-description"><?= htmlspecialchars(t('room.form.description_en')) ?></label>
        <textarea class="form-control mb-3" id="room-description" name="description" rows="4" placeholder="<?= htmlspecialchars(t('room.form.description_en_placeholder')) ?>"><?= htmlspecialchars((string)($room['description'] ?? '')) ?></textarea>
    </div>
    <div data-form-lang="mm">
        <label class="form-label" for="room-name-mm"><?= htmlspecialchars(t('room.form.name_mm')) ?></label>
        <input class="form-control mb-3" id="room-name-mm" name="name_mm" value="<?= htmlspecialchars((string)($room['name_mm'] ?? '')) ?>" data-lang-pair="name">
        <label class="form-label" for="room-description-mm"><?= htmlspecialchars(t('room.form.description_mm')) ?></label>
        <textarea class="form-control mb-3" id="room-description-mm" name="description_mm" rows="4" placeholder="<?= htmlspecialchars(t('room.form.description_mm_placeholder')) ?>"><?= htmlspecialchars((string)($room['description_mm'] ?? '')) ?></textarea>
    </div>

    <div class="d-flex justify-content-end gap-2 border-top pt-3 mt-3">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= htmlspecialchars(t('form.cancel')) ?></button>
        <button type="submit" class="btn btn-primary"><?= htmlspecialchars($isEdit ? t('room.form.save') : t('room.form.create')) ?></button>
    </div>
</form>
