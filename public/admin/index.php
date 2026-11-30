<?php declare(strict_types=1);
require __DIR__ . '/lib/auth.php';
require_login('admin');

$pdo = new PDO(
    "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER,
    $DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+06:30'"]
);

function time_ago(?string $timestamp): string
{
    if ($timestamp === null || $timestamp === '') {
        return '—';
    }
    $t = strtotime($timestamp);
    if ($t === false) {
        return '—';
    }
    $diff = time() - $t;
    if ($diff < 60) {
        return t('time.just_now');
    }
    if ($diff < 3600) {
        return t('time.minutes', ['n' => localized_digits((string)(int)floor($diff / 60))]);
    }
    if ($diff < 86400) {
        return t('time.hours', ['n' => localized_digits((string)(int)floor($diff / 3600))]);
    }
    if ($diff < 604800) {
        return t('time.days', ['n' => localized_digits((string)(int)floor($diff / 86400))]);
    }
    return localized_date(date('Y-m-d H:i:s', $t), true);
}

$exhibitCount = (int)$pdo->query('SELECT COUNT(*) FROM exhibits')->fetchColumn();
$imageCount = (int)$pdo->query('SELECT COUNT(*) FROM exhibit_images')->fetchColumn();
$lastUpdated = $pdo->query('SELECT MAX(timestamp) FROM audit_log')->fetchColumn();

$viewCount = 0;
try {
    $viewStmt = $pdo->prepare('SELECT COUNT(*) FROM exhibit_views WHERE viewed_at >= ?');
    $viewStmt->execute([date('Y-m-d H:i:s', time() - 7 * 86400)]);
    $viewCount = (int)$viewStmt->fetchColumn();
} catch (PDOException $e) {
    $viewCount = 0;
}

$recent = $pdo->query(
    'SELECT a.action, a.exhibit_name, a.exhibit_name_mm, a.exhibit_id, a.room_name, a.room_name_mm, a.room_id, a.timestamp, u.username
     FROM audit_log a
     LEFT JOIN users u ON u.id = a.user_id
     ORDER BY a.id DESC
     LIMIT 6'
)->fetchAll(PDO::FETCH_ASSOC);

$actionKey = ['create' => 'action.create', 'update' => 'action.update', 'delete' => 'action.delete'];
$actionClass = ['create' => 'success', 'update' => 'warning', 'delete' => 'danger'];

$pageTitle = t('nav.dashboard');
$active = 'dashboard';
require __DIR__ . '/lib/_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <h1 class="mb-0"><?= htmlspecialchars(t('nav.dashboard')) ?></h1>
    <span class="muted"><?= htmlspecialchars(t('dash.welcome', ['name' => (string)($_SESSION['username'] ?? '')])) ?></span>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <span class="stat-label"><?= htmlspecialchars(t('dash.exhibits')) ?></span>
                <span class="stat-value"><?= $exhibitCount ?></span>
                <span class="stat-note"><?= htmlspecialchars(t('dash.exhibits_note')) ?></span>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <span class="stat-label"><?= htmlspecialchars(t('dash.images')) ?></span>
                <span class="stat-value"><?= $imageCount ?></span>
                <span class="stat-note"><?= htmlspecialchars(t('dash.images_note')) ?></span>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <span class="stat-label"><?= htmlspecialchars(t('dash.last_change')) ?></span>
                <span class="stat-value stat-value-sm"><?= htmlspecialchars(time_ago($lastUpdated === false ? null : (string)$lastUpdated)) ?></span>
                <span class="stat-note"><?= htmlspecialchars(t('dash.last_change_note')) ?></span>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <span class="stat-label"><?= htmlspecialchars(t('dash.views')) ?></span>
                <span class="stat-value"><?= $viewCount ?></span>
                <span class="stat-note"><?= htmlspecialchars(t('dash.views_note')) ?></span>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <h2 class="card-title h5"><?= htmlspecialchars(t('dash.recent')) ?></h2>
        <?php if ($recent === []): ?>
            <p class="text-body-secondary mb-0"><?= htmlspecialchars(t('dash.no_activity')) ?></p>
        <?php else: ?>
            <ul class="list-group list-group-flush">
                <?php foreach ($recent as $entry): ?>
                    <?php
                    $action = (string)$entry['action'];
                    $badge = $actionClass[$action] ?? 'secondary';
                    ?>
                    <li class="list-group-item d-flex align-items-center gap-2 px-0 bg-transparent">
                        <span class="badge text-bg-<?= $badge ?>"><?= htmlspecialchars(t($actionKey[$action] ?? 'action.update')) ?></span>
                        <?php if (!empty($entry['exhibit_id'])): ?>
                            <a class="activity-link" href="exhibits.php?edit=<?= (int)$entry['exhibit_id'] ?>"><?= htmlspecialchars(localized_name((string)$entry['exhibit_name'], $entry['exhibit_name_mm'] ?? null)) ?></a>
                        <?php elseif (!empty($entry['room_id'])): ?>
                            <a class="activity-link" href="rooms.php?edit=<?= (int)$entry['room_id'] ?>"><?= htmlspecialchars(localized_room_name((string)($entry['room_name'] ?? ''), $entry['room_name_mm'] ?? null)) ?></a>
                        <?php elseif (!empty($entry['exhibit_name'])): ?>
                            <span><?= htmlspecialchars(localized_name((string)$entry['exhibit_name'], $entry['exhibit_name_mm'] ?? null)) ?></span>
                        <?php elseif (!empty($entry['room_name'])): ?>
                            <span><?= htmlspecialchars(localized_room_name((string)$entry['room_name'], $entry['room_name_mm'] ?? null)) ?></span>
                        <?php else: ?>
                            <span>—</span>
                        <?php endif; ?>
                        <span class="muted"><?= htmlspecialchars(t('dash.by', ['name' => (string)($entry['username'] ?? '')])) ?></span>
                        <span class="activity-time ms-auto"><?= htmlspecialchars(time_ago((string)$entry['timestamp'])) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/lib/_footer.php'; ?>
