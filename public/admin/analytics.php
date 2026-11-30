<?php declare(strict_types=1);
require __DIR__ . '/lib/auth.php';
require_login('admin');

$pdo = new PDO(
    "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER,
    $DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+06:30'"]
);

$daysParam = (string)($_GET['days'] ?? '7');
$days = in_array($daysParam, ['7', '30', '90'], true) ? (int)$daysParam : 7;
$since = date('Y-m-d H:i:s', time() - $days * 86400);

$totalStmt = $pdo->prepare(
    'SELECT COUNT(*) AS views, COUNT(DISTINCT exhibit_id) AS exhibits
     FROM exhibit_views
     WHERE viewed_at >= ?'
);
$totalStmt->execute([$since]);
$totals = $totalStmt->fetch(PDO::FETCH_ASSOC);
if ($totals === false) {
    $totals = ['views' => 0, 'exhibits' => 0];
}

$dailyStmt = $pdo->prepare(
    'SELECT DATE(viewed_at) AS d, COUNT(*) AS c
     FROM exhibit_views
     WHERE viewed_at >= ?
     GROUP BY d
     ORDER BY d'
);
$dailyStmt->execute([$since]);
$daily = [];
foreach ($dailyStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $daily[(string)$row['d']] = (int)$row['c'];
}

$chart = [];
$maxDaily = 1;
for ($i = $days - 1; $i >= 0; $i--) {
    $date = date('Y-m-d', time() - $i * 86400);
    $views = $daily[$date] ?? 0;
    $maxDaily = max($maxDaily, $views);
    $chart[] = ['date' => $date, 'views' => $views];
}

$chartWidth = 900;
$chartHeight = 260;
$padLeft = 44;
$padRight = 12;
$padTop = 16;
$padBottom = 34;
$plotWidth = $chartWidth - $padLeft - $padRight;
$plotHeight = $chartHeight - $padTop - $padBottom;
$slot = $plotWidth / count($chart);
$barWidth = max(2, $slot * 0.66);
$tickCount = 4;
$scaleMax = max($tickCount, (int)ceil($maxDaily / $tickCount) * $tickCount);
$labelStep = max(1, (int)ceil(count($chart) / 6));

$topStmt = $pdo->prepare(
    'SELECT e.name AS name_en, e.name_mm AS name_mm, v.exhibit_name AS tracked_name,
            v.exhibit_name_en AS tracked_name_en, v.exhibit_name_mm AS tracked_name_mm,
            COUNT(*) AS views
     FROM exhibit_views v
     LEFT JOIN exhibits e ON e.id = v.exhibit_id
     WHERE v.viewed_at >= ?
     GROUP BY v.exhibit_id, v.exhibit_name, v.exhibit_name_en, v.exhibit_name_mm, e.name, e.name_mm
     ORDER BY views DESC
     LIMIT 10'
);
$topStmt->execute([$since]);
$top = $topStmt->fetchAll(PDO::FETCH_ASSOC);

$roomStmt = $pdo->prepare(
    'SELECT r.name AS name_en, r.name_mm AS name_mm, COUNT(*) AS views
     FROM exhibit_views v
     LEFT JOIN exhibits e ON e.id = v.exhibit_id
     LEFT JOIN rooms r ON r.id = e.room_id
     WHERE v.viewed_at >= ?
     GROUP BY r.id, r.name, r.name_mm
     ORDER BY views DESC
     LIMIT 10'
);
$roomStmt->execute([$since]);
$rooms = $roomStmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = t('an.title');
$active = 'analytics';
require __DIR__ . '/lib/_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="mb-1"><?= htmlspecialchars(t('an.title')) ?></h1>
        <span class="muted"><?= htmlspecialchars(t('an.subtitle')) ?></span>
    </div>
    <div class="btn-group" role="group" aria-label="<?= htmlspecialchars(t('an.range')) ?>">
        <?php foreach ([7, 30, 90] as $option): ?>
            <a class="btn btn-sm btn-outline-secondary<?= $option === $days ? ' active' : '' ?>" href="?days=<?= $option ?>"><?= htmlspecialchars(t('an.days_' . $option)) ?></a>
        <?php endforeach; ?>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-6">
        <div class="card stat-card h-100">
            <div class="card-body">
                <span class="stat-label"><?= htmlspecialchars(t('an.views')) ?></span>
                <span class="stat-value"><?= htmlspecialchars(localized_digits((string)(int)$totals['views'])) ?></span>
                <span class="stat-note"><?= htmlspecialchars(t('an.views_note')) ?></span>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-6">
        <div class="card stat-card h-100">
            <div class="card-body">
                <span class="stat-label"><?= htmlspecialchars(t('an.exhibits')) ?></span>
                <span class="stat-value"><?= htmlspecialchars(localized_digits((string)(int)$totals['exhibits'])) ?></span>
                <span class="stat-note"><?= htmlspecialchars(t('an.exhibits_note')) ?></span>
            </div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <h2 class="card-title h5 mb-3"><?= htmlspecialchars(t('an.daily')) ?></h2>
        <div class="analytics-chart">
            <svg viewBox="0 0 <?= $chartWidth ?> <?= $chartHeight ?>" role="img" aria-label="<?= htmlspecialchars(t('an.daily')) ?>">
                <?php for ($tick = 0; $tick <= $tickCount; $tick++): ?>
                    <?php
                    $value = (int)round($scaleMax * $tick / $tickCount);
                    $y = (int)round($padTop + $plotHeight - ($tick / $tickCount) * $plotHeight);
                    ?>
                    <line class="analytics-grid" x1="<?= $padLeft ?>" y1="<?= $y ?>" x2="<?= $chartWidth - $padRight ?>" y2="<?= $y ?>" />
                    <text class="analytics-axis-label" x="<?= $padLeft - 8 ?>" y="<?= $y + 4 ?>" text-anchor="end"><?= htmlspecialchars(localized_digits((string)$value)) ?></text>
                <?php endfor; ?>
                <?php foreach ($chart as $i => $point): ?>
                    <?php
                    $barHeight = (int)round($point['views'] / $scaleMax * $plotHeight);
                    $barX = (int)round($padLeft + $i * $slot + ($slot - $barWidth) / 2);
                    $barY = $padTop + $plotHeight - $barHeight;
                    $labelX = (int)round($padLeft + $i * $slot + $slot / 2);
                    $title = localized_date($point['date'], true) . ': ' . localized_digits((string)$point['views']);
                    ?>
                    <rect class="analytics-bar" x="<?= $barX ?>" y="<?= $barY ?>" width="<?= (int)round($barWidth) ?>" height="<?= $barHeight ?>"><title><?= htmlspecialchars($title) ?></title></rect>
                    <?php if ($i % $labelStep === 0 || $i === count($chart) - 1): ?>
                        <text class="analytics-axis-label" x="<?= $labelX ?>" y="<?= $chartHeight - 10 ?>" text-anchor="middle"><?= htmlspecialchars(localized_date($point['date'], false, true)) ?></text>
                    <?php endif; ?>
                <?php endforeach; ?>
            </svg>
        </div>
        <?php if ((int)$totals['views'] === 0): ?>
            <p class="text-body-secondary small mt-3 mb-0"><?= htmlspecialchars(t('an.empty')) ?></p>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-body">
                <h2 class="card-title h5 mb-3"><?= htmlspecialchars(t('an.top')) ?></h2>
                <?php if ($top === []): ?>
                    <p class="text-body-secondary mb-0"><?= htmlspecialchars(t('an.empty')) ?></p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th><?= htmlspecialchars(t('an.col_exhibit')) ?></th>
                                    <th class="text-end"><?= htmlspecialchars(t('an.col_views')) ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($top as $row): ?>
                                    <?php
                                    $name = localized_name((string)($row['name_en'] ?? ''), $row['name_mm'] ?? null);
                                    if ($name === '') {
                                        $name = localized_name((string)($row['tracked_name_en'] ?? ''), $row['tracked_name_mm'] ?? null);
                                    }
                                    if ($name === '') {
                                        $name = trim((string)($row['tracked_name'] ?? ''));
                                    }
                                    ?>
                                    <tr>
                                        <td><?= htmlspecialchars($name === '' ? '—' : $name) ?></td>
                                        <td class="text-end"><?= htmlspecialchars(localized_digits((string)(int)$row['views'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-body">
                <h2 class="card-title h5 mb-3"><?= htmlspecialchars(t('an.rooms')) ?></h2>
                <?php if ($rooms === []): ?>
                    <p class="text-body-secondary mb-0"><?= htmlspecialchars(t('an.empty')) ?></p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th><?= htmlspecialchars(t('an.col_room')) ?></th>
                                    <th class="text-end"><?= htmlspecialchars(t('an.col_views')) ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rooms as $row): ?>
                                    <?php
                                    $roomName = localized_name((string)($row['name_en'] ?? ''), $row['name_mm'] ?? null);
                                    if ($roomName === '') {
                                        $roomName = t('an.unassigned');
                                    }
                                    ?>
                                    <tr>
                                        <td><?= htmlspecialchars($roomName) ?></td>
                                        <td class="text-end"><?= htmlspecialchars(localized_digits((string)(int)$row['views'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/lib/_footer.php'; ?>
