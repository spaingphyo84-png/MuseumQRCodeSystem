<?php declare(strict_types=1);
require __DIR__ . '/lib/auth.php';
require_login('admin');

$error = '';
$success = isset($_GET['changed']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $currentPassword = (string)($_POST['current_password'] ?? '');
    $newPassword = (string)($_POST['new_password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');
    $userId = (int)($_SESSION['user_id'] ?? 0);

    if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
        $error = t('pwd.error_required');
    } elseif (strlen($newPassword) < 8) {
        $error = t('pwd.error_length');
    } elseif ($newPassword !== $confirmPassword) {
        $error = t('pwd.error_match');
    } else {
        try {
            $pdo = new PDO(
                "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
                $DB_USER,
                $DB_PASS,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+06:30'"]
            );

            $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
            $stmt->execute([$userId]);
            $hash = $stmt->fetchColumn();

            if (!is_string($hash)) {
                $error = t('pwd.error_generic');
            } elseif (!password_verify($currentPassword, $hash)) {
                $error = t('pwd.error_current');
            } elseif (password_verify($newPassword, $hash)) {
                $error = t('pwd.error_same');
            } else {
                $pdo->beginTransaction();

                $update = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                $update->execute([password_hash($newPassword, PASSWORD_DEFAULT), $userId]);

                $audit = $pdo->prepare(
                    'INSERT INTO audit_log (user_id, exhibit_id, exhibit_name, exhibit_name_mm, room_id, room_name, room_name_mm, action) VALUES (?,?,?,?,?,?,?,?)'
                );
                $audit->execute([
                    $userId,
                    null,
                    t_for('en', 'pwd.audit'),
                    t_for('mm', 'pwd.audit'),
                    null,
                    null,
                    null,
                    'update',
                ]);

                $pdo->commit();

                if (PHP_SAPI !== 'cli') {
                    session_regenerate_id(true);
                }
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header('Location: change_password.php?changed=1');
                exit;
            }
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = t('pwd.error_generic');
        }
    }
}

$pageTitle = t('pwd.title');
require __DIR__ . '/lib/_header.php';
?>
<div class="d-flex justify-content-center">
    <div class="card" style="width:100%;max-width:520px">
        <div class="card-body p-4">
            <h1 class="h4 mb-1"><?= htmlspecialchars(t('pwd.title')) ?></h1>
            <p class="muted mb-4"><?= htmlspecialchars(t('pwd.subtitle', ['name' => (string)($_SESSION['username'] ?? '')])) ?></p>
            <?php if ($success): ?>
                <div class="alert alert-success"><?= htmlspecialchars(t('pwd.changed')) ?></div>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            <form method="post" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <div class="mb-3">
                    <label class="form-label" for="current_password"><?= htmlspecialchars(t('pwd.current')) ?></label>
                    <input class="form-control" id="current_password" type="password" name="current_password" autocomplete="current-password" required autofocus>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="new_password"><?= htmlspecialchars(t('pwd.new')) ?></label>
                    <input class="form-control" id="new_password" type="password" name="new_password" autocomplete="new-password" minlength="8" required>
                    <div class="form-text"><?= htmlspecialchars(t('pwd.hint')) ?></div>
                </div>
                <div class="mb-4">
                    <label class="form-label" for="confirm_password"><?= htmlspecialchars(t('pwd.confirm')) ?></label>
                    <input class="form-control" id="confirm_password" type="password" name="confirm_password" autocomplete="new-password" minlength="8" required>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button class="btn btn-primary" type="submit"><?= htmlspecialchars(t('pwd.submit')) ?></button>
                    <a class="btn btn-outline-secondary" href="index.php"><?= htmlspecialchars(t('form.cancel')) ?></a>
                </div>
            </form>
        </div>
    </div>
</div>
<?php require __DIR__ . '/lib/_footer.php'; ?>
