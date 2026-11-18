<?php declare(strict_types=1);
require __DIR__ . '/lib/auth.php';

no_store();

if (!empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'admin') {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $lockedFor = login_throttle_remaining($username);

    if ($lockedFor > 0) {
        $error = t('login.error_locked', ['minutes' => (int)ceil($lockedFor / 60)]);
    } else {
        $pdo = new PDO(
            "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
            $DB_USER,
            $DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+06:30'"]
        );
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user['password_hash'])) {
            if (($user['role'] ?? '') !== 'admin') {
                login_throttle_clear($username);
                $error = t('login.error_role');
            } else {
                if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                    $update = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                    $update->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
                }

                session_regenerate_id(true);
                $_SESSION = [
                    'user_id' => (int)$user['id'],
                    'username' => $user['username'],
                    'role' => $user['role'],
                    'csrf_token' => bin2hex(random_bytes(32)),
                ];
                login_throttle_clear($username);

                header('Location: index.php');
                exit;
            }
        } else {
            login_throttle_fail($username);
            $error = t('login.error_invalid');
        }
    }
}
$pageTitle = t('login.submit');
$showNav = false;
require __DIR__ . '/lib/_header.php';
?>
<div class="d-flex align-items-center justify-content-center" style="min-height:100vh;padding:1.5rem">
    <div class="card" style="width:100%;max-width:380px">
        <div class="card-body p-4">
            <h2 class="h4 mb-1"><?= htmlspecialchars(t('login.title')) ?></h2>
            <p class="muted mb-4"><?= htmlspecialchars(t('login.subtitle')) ?></p>
            <?php if ($error !== ''): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            <form method="post" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <div class="mb-3">
                    <label class="form-label" for="username"><?= htmlspecialchars(t('login.username')) ?></label>
                    <input class="form-control" id="username" name="username" autocomplete="username" required autofocus>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="password"><?= htmlspecialchars(t('login.password')) ?></label>
                    <input class="form-control" id="password" type="password" name="password" autocomplete="current-password" required>
                </div>
                <button class="btn btn-primary w-100"><?= htmlspecialchars(t('login.submit')) ?></button>
            </form>
        </div>
    </div>
</div>
<?php require __DIR__ . '/lib/_footer.php'; ?>
