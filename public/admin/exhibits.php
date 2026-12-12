<?php declare(strict_types=1);
require __DIR__ . '/lib/auth.php';
require_login('admin');

$pdo = new PDO(
    "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER,
    $DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+06:30'"]
);

if (($_GET['action'] ?? '') === 'export_csv') {
    $exportStmt = $pdo->query(
        'SELECT e.id, r.name AS room_name, r.name_mm AS room_name_mm,
                e.name, e.name_mm,
                e.category, e.category_mm,
                e.historical_period, e.historical_period_mm,
                e.discovery_period, e.discovery_period_mm,
                e.origin,
                e.length, e.length_mm, e.width, e.width_mm, e.height, e.height_mm,
                e.diameter, e.diameter_mm, e.weight, e.weight_mm,
                e.note, e.note_mm,
                (SELECT COUNT(*) FROM exhibit_images i WHERE i.exhibit_id = e.id) AS photo_count
         FROM exhibits e
         LEFT JOIN rooms r ON r.id = e.room_id
         ORDER BY r.name, e.id'
    );
    $rows = $exportStmt->fetchAll(PDO::FETCH_ASSOC);

    $filename = 'exhibits_export_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    // UTF-8 BOM for Excel compatibility
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [
        'ID',
        'အခန်းအမည် (Room)',
        'Room (English)',
        'ပစ္စည်းအမည် (Name MM)',
        'Name (English)',
        'အမျိုးအစား (Category MM)',
        'Category (English)',
        'ခေတ်ကာလ (Period MM)',
        'Period (English)',
        'တွေ့ရှိကာလ (Discovery Period MM)',
        'Discovery Period (English)',
        'တွေ့ရှိဒေသ (Origin)',
        'အလျား (Length MM)',
        'Length',
        'အနံ (Width MM)',
        'Width',
        'အမြင့် (Height MM)',
        'Height',
        'အချင်း (Diameter MM)',
        'Diameter',
        'အလေးချိန် (Weight MM)',
        'Weight',
        'မှတ်ချက် (Note MM)',
        'Note',
        'ဓာတ်ပုံအရေအတွက် (Photo Count)',
    ]);
    foreach ($rows as $r) {
        fputcsv($out, [
            (int)$r['id'],
            (string)($r['room_name_mm'] ?? ''),
            (string)($r['room_name'] ?? ''),
            (string)($r['name_mm'] ?? ''),
            (string)($r['name'] ?? ''),
            (string)($r['category_mm'] ?? ''),
            (string)($r['category'] ?? ''),
            (string)($r['historical_period_mm'] ?? ''),
            (string)($r['historical_period'] ?? ''),
            (string)($r['discovery_period_mm'] ?? ''),
            (string)($r['discovery_period'] ?? ''),
            (string)($r['origin'] ?? ''),
            (string)($r['length_mm'] ?? ''),
            (string)($r['length'] ?? ''),
            (string)($r['width_mm'] ?? ''),
            (string)($r['width'] ?? ''),
            (string)($r['height_mm'] ?? ''),
            (string)($r['height'] ?? ''),
            (string)($r['diameter_mm'] ?? ''),
            (string)($r['diameter'] ?? ''),
            (string)($r['weight_mm'] ?? ''),
            (string)($r['weight'] ?? ''),
            (string)($r['note_mm'] ?? ''),
            (string)($r['note'] ?? ''),
            (int)($r['photo_count'] ?? 0),
        ]);
    }
    fclose($out);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_unassigned') {
    csrf_check();
    $unassignedRows = $pdo->query('SELECT id, image_path FROM exhibits WHERE room_id IS NULL')->fetchAll(PDO::FETCH_ASSOC);
    $filesToRemove = [];
    if ($unassignedRows !== []) {
        $ids = array_map(static fn (array $r): int => (int)$r['id'], $unassignedRows);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $imgStmt = $pdo->prepare("SELECT path FROM exhibit_images WHERE exhibit_id IN ($placeholders)");
        $imgStmt->execute($ids);
        foreach ($imgStmt->fetchAll(PDO::FETCH_COLUMN) as $p) {
            if (is_string($p) && $p !== '') {
                $filesToRemove[] = $UPLOAD_DIR . '/' . basename($p);
            }
        }
        foreach ($unassignedRows as $r) {
            if (!empty($r['image_path'])) {
                $filesToRemove[] = $UPLOAD_DIR . '/' . basename((string)$r['image_path']);
            }
            $filesToRemove[] = $UPLOAD_DIR . '/qr/' . (int)$r['id'] . '.png';
        }
        $pdo->prepare("DELETE FROM exhibit_images WHERE exhibit_id IN ($placeholders)")->execute($ids);
        $pdo->exec('DELETE FROM exhibits WHERE room_id IS NULL');
    }
    foreach (array_unique($filesToRemove) as $filePath) {
        if (is_file($filePath)) {
            @unlink($filePath);
        }
    }
    header('Location: exhibits.php?msg=deleted');
    exit;
}

$rooms = $pdo->query(
    'SELECT r.id, r.name, r.name_mm, COUNT(e.id) AS exhibit_count,
            (SELECT i.path FROM exhibit_images i
             JOIN exhibits e2 ON e2.id = i.exhibit_id
             WHERE e2.room_id = r.id
             ORDER BY e2.id DESC, i.sort_order, i.id
             LIMIT 1) AS cover
     FROM rooms r
     LEFT JOIN exhibits e ON e.room_id = r.id
     GROUP BY r.id, r.name, r.name_mm
     ORDER BY r.name, r.id'
)->fetchAll(PDO::FETCH_ASSOC);
$rooms = array_values(array_filter(
    $rooms,
    static fn (array $room): bool => (int)$room['exhibit_count'] > 0
));

$totalExhibits = (int)$pdo->query('SELECT COUNT(*) FROM exhibits')->fetchColumn();
$unassignedCount = (int)$pdo->query('SELECT COUNT(*) FROM exhibits WHERE room_id IS NULL')->fetchColumn();

$roomFilter = 'all';
$selectedRoomId = 0;
$roomFilterValue = (string)($_GET['room_id'] ?? '');
if ($roomFilterValue !== '') {
    if ($roomFilterValue === '0' && $unassignedCount > 0) {
        $roomFilter = 'unassigned';
    } else {
        $candidate = (int)$roomFilterValue;
        $validRoomIds = array_map('intval', array_column($rooms, 'id'));
        if ($candidate > 0 && in_array($candidate, $validRoomIds, true)) {
            $roomFilter = 'room';
            $selectedRoomId = $candidate;
        }
    }
}

$roomLimit = 12;
$visibleRooms = array_slice($rooms, 0, $roomLimit);
$visibleRoomIds = array_map('intval', array_column($visibleRooms, 'id'));
if ($roomFilter === 'room' && !in_array($selectedRoomId, $visibleRoomIds, true)) {
    foreach ($rooms as $room) {
        if ((int)$room['id'] === $selectedRoomId) {
            array_unshift($visibleRooms, $room);
            break;
        }
    }
}
$visibleRoomIds = array_map('intval', array_column($visibleRooms, 'id'));
$hasMoreRooms = count($rooms) > $roomLimit;

$exhibitSql = 'SELECT e.id, e.name, e.name_mm, e.historical_period, e.historical_period_mm,
                      r.name AS room_name, r.name_mm AS room_name_mm,
                      (SELECT i.path FROM exhibit_images i
                       WHERE i.exhibit_id = e.id ORDER BY i.sort_order, i.id LIMIT 1) AS cover
               FROM exhibits e
               LEFT JOIN rooms r ON r.id = e.room_id';
$exhibitParams = [];
if ($roomFilter === 'room') {
    $exhibitSql .= ' WHERE e.room_id = ?';
    $exhibitParams[] = $selectedRoomId;
} elseif ($roomFilter === 'unassigned') {
    $exhibitSql .= ' WHERE e.room_id IS NULL';
}
$exhibitSql .= ' ORDER BY e.id DESC';

$exhibitStmt = $pdo->prepare($exhibitSql);
$exhibitStmt->execute($exhibitParams);
$exhibits = $exhibitStmt->fetchAll(PDO::FETCH_ASSOC);

$messages = [
    'created' => ['success', 'msg.created'],
    'updated' => ['success', 'msg.updated'],
    'deleted' => ['success', 'msg.deleted'],
    'invalid' => ['danger', 'msg.invalid'],
    'upload' => ['danger', 'msg.upload'],
    'required' => ['danger', 'msg.required'],
    'image_required' => ['danger', 'msg.image_required'],
    'missing' => ['warning', 'msg.missing'],
];
$msg = (string)($_GET['msg'] ?? '');
if (isset($messages[$msg])) {
    $toast = [$messages[$msg][0], t($messages[$msg][1])];
}

$addFormUrl = $roomFilter === 'room'
    ? 'exhibit_form.php?room_id=' . $selectedRoomId
    : 'exhibit_form.php';

$pageTitle = t('ex.title');
$active = 'exhibits';
require __DIR__ . '/lib/_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
    <div>
        <h1 class="mb-0"><?= htmlspecialchars(t('ex.title')) ?></h1>
        <span class="muted"><?= htmlspecialchars(t('ex.total', ['count' => count($exhibits)])) ?></span>
    </div>
    <div class="d-flex flex-wrap gap-2 admin-page-actions">
        <?php if ($unassignedCount > 0): ?>
            <form method="post" action="exhibits.php" class="d-inline" onsubmit="return confirm('အခန်းမသတ်မှတ်ရသေးသော ပြပွဲပစ္စည်း (<?= $unassignedCount ?>) ခုလုံးကို အပြီးအပိုင် ဖျက်ပစ်ပါမည်။ သေချာပါသလား?');">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="delete_unassigned">
                <button type="submit" class="btn btn-outline-danger">မသတ်မှတ်ရသေးသည်များ အားလုံးဖျက်ရန် (<?= $unassignedCount ?>)</button>
            </form>
        <?php endif; ?>
        <a class="btn btn-outline-secondary" href="import_exhibits.php"><?= htmlspecialchars(t('ex.import')) ?></a>
        <a class="btn btn-outline-success" href="exhibits.php?action=export_csv">Export CSV (စစ်ဆေးရန်)</a>
        <button type="button" class="btn btn-primary" onclick="openExhibitModal('<?= htmlspecialchars($addFormUrl, ENT_QUOTES) ?>', <?= htmlspecialchars(json_encode(t('form.create')), ENT_QUOTES) ?>)"><?= htmlspecialchars(t('ex.add')) ?></button>
    </div>
</div>

<?php if ($totalExhibits > 0): ?>
<div class="mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <h2 class="h6 mb-0"><?= htmlspecialchars(t('ex.room_filter')) ?></h2>
        <?php if ($rooms !== []): ?>
            <input type="search" class="form-control form-control-sm room-search-input" id="roomFilterSearch" placeholder="<?= htmlspecialchars(t('ex.room_search')) ?>" autocomplete="off">
        <?php endif; ?>
    </div>

    <div class="room-filter-grid">
        <a class="room-filter-card room-filter-fixed room-filter-card-empty<?= $roomFilter === 'all' ? ' active' : '' ?>" href="exhibits.php">
            <div class="room-card-media room-card-media-empty"><span class="room-card-shade"></span></div>
            <div class="room-card-overlay">
                <span class="room-card-title"><?= htmlspecialchars(t('ex.filter_all')) ?></span>
                <span class="room-card-count-badge"><?= htmlspecialchars(t('room.exhibit_count', ['count' => $totalExhibits])) ?></span>
            </div>
        </a>

        <?php foreach ($rooms as $room): ?>
            <?php
            $roomId = (int)$room['id'];
            $roomName = localized_room_name((string)$room['name'], $room['name_mm'] === null ? null : (string)$room['name_mm']);
            $searchText = trim($roomName . ' ' . (string)$room['name'] . ' ' . (string)($room['name_mm'] ?? ''));
            $isActive = $roomFilter === 'room' && $selectedRoomId === $roomId;
            $isExtra = !in_array($roomId, $visibleRoomIds, true);
            $coverPath = (string)($room['cover'] ?? '');
            $coverUrl = $coverPath !== '' ? '/uploads/' . rawurlencode(basename($coverPath)) : '';
            $isEmptyCover = $coverUrl === '';
            ?>
            <a class="room-filter-card room-filter-item<?= $isEmptyCover ? ' room-filter-card-empty' : '' ?><?= $isExtra ? ' room-card-extra' : '' ?><?= $isActive ? ' active' : '' ?>"
               href="exhibits.php?room_id=<?= $roomId ?>"
               data-room-filter-card
               data-extra="<?= $isExtra ? '1' : '0' ?>"
               data-active="<?= $isActive ? '1' : '0' ?>"
               data-search="<?= htmlspecialchars($searchText, ENT_QUOTES) ?>">
                <div class="room-card-media<?= $isEmptyCover ? ' room-card-media-empty' : '' ?>">
                    <?php if (!$isEmptyCover): ?>
                        <img src="<?= htmlspecialchars($coverUrl, ENT_QUOTES) ?>" alt="">
                    <?php endif; ?>
                    <span class="room-card-shade"></span>
                </div>
                <div class="room-card-overlay">
                    <span class="room-card-title"><?= htmlspecialchars($roomName) ?></span>
                    <span class="room-card-count-badge"><?= htmlspecialchars(t('room.exhibit_count', ['count' => (int)$room['exhibit_count']])) ?></span>
                </div>
            </a>
        <?php endforeach; ?>

        <?php if ($unassignedCount > 0): ?>
            <a class="room-filter-card room-filter-fixed room-filter-card-empty<?= $roomFilter === 'unassigned' ? ' active' : '' ?>" href="exhibits.php?room_id=0">
                <div class="room-card-media room-card-media-empty"><span class="room-card-shade"></span></div>
                <div class="room-card-overlay">
                    <span class="room-card-title"><?= htmlspecialchars(t('ex.filter_unassigned')) ?></span>
                    <span class="room-card-count-badge"><?= htmlspecialchars(t('room.exhibit_count', ['count' => $unassignedCount])) ?></span>
                </div>
            </a>
        <?php endif; ?>
    </div>

    <?php if ($hasMoreRooms): ?>
        <div class="text-center mt-3">
            <button type="button" class="btn btn-outline-secondary btn-sm" id="roomFilterMore"
                    data-more-label="<?= htmlspecialchars(t('ex.show_more_rooms'), ENT_QUOTES) ?>"
                    data-less-label="<?= htmlspecialchars(t('ex.show_fewer_rooms'), ENT_QUOTES) ?>"><?= htmlspecialchars(t('ex.show_more_rooms')) ?></button>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($exhibits !== []): ?>
    <div class="mb-3 d-flex flex-wrap gap-2">
        <input type="search" class="form-control flex-grow-1" id="exhibitSearch" placeholder="<?= htmlspecialchars(t('ex.search')) ?>" autocomplete="off">
        <button type="button" class="btn btn-outline-secondary" id="filterNoPhoto" aria-pressed="false"><?= htmlspecialchars(t('ex.filter_no_photo')) ?></button>
    </div>
<?php endif; ?>

<div class="card">
    <div class="table-responsive">
        <table class="table align-middle mb-0" id="exhibitTable">
            <thead>
                <tr>
                    <th scope="col" style="width:64px"></th>
                    <th scope="col"><?= htmlspecialchars(t('ex.col_name')) ?></th>
                    <th scope="col"><?= htmlspecialchars(t('ex.col_period')) ?></th>
                    <th scope="col"><?= htmlspecialchars(t('ex.col_room')) ?></th>
                    <th scope="col" class="text-end"><?= htmlspecialchars(t('ex.col_actions')) ?></th>
                </tr>
            </thead>
            <tbody>
            <?php if ($exhibits === []): ?>
                <tr><td colspan="5" class="text-body-secondary"><?= htmlspecialchars($totalExhibits === 0 || $roomFilter === 'all' ? t('ex.empty') : t('ex.empty_filtered')) ?></td></tr>
            <?php endif; ?>
            <?php foreach ($exhibits as $e): ?>
                <tr data-has-photo="<?= !empty($e['cover']) ? '1' : '0' ?>">
                    <td>
                        <?php if (!empty($e['cover'])): ?>
                            <img src="/uploads/<?= htmlspecialchars(rawurlencode((string)$e['cover'])) ?>" alt="" class="rounded" style="width:44px;height:44px;object-fit:cover">
                        <?php else: ?>
                            <span class="d-inline-block rounded bg-body-secondary" style="width:44px;height:44px"></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?= htmlspecialchars(localized_name((string)$e['name'], $e['name_mm'] === null ? null : (string)$e['name_mm'])) ?>
                        <?php if (empty($e['cover'])): ?>
                            <span class="badge text-bg-warning ms-2"><?= htmlspecialchars(t('ex.no_photo')) ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars(localized_name((string)($e['historical_period'] ?? ''), $e['historical_period_mm'] === null ? null : (string)$e['historical_period_mm'])) ?></td>
                    <td>
                        <?php $room = localized_room_name((string)($e['room_name'] ?? ''), $e['room_name_mm'] === null ? null : (string)$e['room_name_mm']); ?>
                        <?php if ($room !== ''): ?>
                            <?= htmlspecialchars($room) ?>
                        <?php else: ?>
                            <span class="text-body-secondary">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <div class="d-inline-flex gap-1">
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="openExhibitModal('exhibit_form.php?id=<?= (int)$e['id'] ?>', <?= htmlspecialchars(json_encode(t('ex.edit')), ENT_QUOTES) ?>)"><?= htmlspecialchars(t('ex.edit')) ?></button>
                            <form method="post" action="generate_qr.php" class="inline">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
                                <button class="btn btn-outline-secondary btn-sm"><?= htmlspecialchars(t('ex.qr')) ?></button>
                            </form>
                            <button type="button" class="btn btn-danger btn-sm" data-delete="<?= (int)$e['id'] ?>" data-name="<?= htmlspecialchars(localized_name((string)$e['name'], $e['name_mm'] === null ? null : (string)$e['name_mm']), ENT_QUOTES) ?>"><?= htmlspecialchars(t('ex.delete')) ?></button>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<form method="post" action="delete_exhibit.php" id="deleteForm" class="d-none">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <input type="hidden" name="id" value="">
</form>

<script>
    document.querySelectorAll('[data-delete]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const tpl = (window.ADMIN_I18N && window.ADMIN_I18N.deleteMessage) || 'Delete ":name"?';
            adminConfirm({
                title: (window.ADMIN_I18N && window.ADMIN_I18N.confirmTitle) || 'Please confirm',
                message: tpl.replace(':name', btn.dataset.name),
                okLabel: (window.ADMIN_I18N && window.ADMIN_I18N.confirmOk) || 'Confirm',
                okVariant: 'danger',
                onConfirm: function () {
                    const form = document.getElementById('deleteForm');
                    form.querySelector('[name="id"]').value = btn.dataset.delete;
                    form.submit();
                }
            });
        });
    });

    const roomFilterSearch = document.getElementById('roomFilterSearch');
    const roomFilterCards = document.querySelectorAll('[data-room-filter-card]');
    const roomFilterMore = document.getElementById('roomFilterMore');
    let roomFilterExpanded = false;

    function applyRoomCards() {
        const q = roomFilterSearch ? roomFilterSearch.value.toLowerCase() : '';
        roomFilterCards.forEach(function (card) {
            const matches = q === '' || (card.dataset.search || card.textContent).toLowerCase().indexOf(q) !== -1;
            const withinLimit = q !== '' || roomFilterExpanded || card.dataset.extra !== '1' || card.dataset.active === '1';
            card.hidden = !matches || !withinLimit;
        });
        if (roomFilterMore) {
            roomFilterMore.hidden = q !== '';
            roomFilterMore.textContent = roomFilterExpanded ? roomFilterMore.dataset.lessLabel : roomFilterMore.dataset.moreLabel;
        }
    }

    if (roomFilterSearch) {
        roomFilterSearch.addEventListener('input', applyRoomCards);
    }
    if (roomFilterMore) {
        roomFilterMore.addEventListener('click', function () {
            roomFilterExpanded = !roomFilterExpanded;
            applyRoomCards();
        });
    }
    applyRoomCards();

    const search = document.getElementById('exhibitSearch');
    const noPhotoFilter = document.getElementById('filterNoPhoto');
    let noPhotoOnly = false;

    function applyExhibitFilter() {
        const q = search ? search.value.toLowerCase() : '';
        document.querySelectorAll('#exhibitTable tbody tr[data-has-photo]').forEach(function (row) {
            const matchesSearch = q === '' || row.textContent.toLowerCase().indexOf(q) !== -1;
            const matchesPhoto = !noPhotoOnly || row.dataset.hasPhoto === '0';
            row.hidden = !(matchesSearch && matchesPhoto);
        });
    }

    if (search) {
        search.addEventListener('input', applyExhibitFilter);
    }
    if (noPhotoFilter) {
        noPhotoFilter.addEventListener('click', function () {
            noPhotoOnly = !noPhotoOnly;
            noPhotoFilter.classList.toggle('active', noPhotoOnly);
            noPhotoFilter.setAttribute('aria-pressed', noPhotoOnly ? 'true' : 'false');
            applyExhibitFilter();
        });
    }
</script>
<?php if (isset($_GET['add'])): ?>
<script>document.addEventListener('DOMContentLoaded', function () { openExhibitModal('<?= htmlspecialchars($addFormUrl, ENT_QUOTES) ?>', <?= htmlspecialchars(json_encode(t('form.create')), ENT_QUOTES) ?>); });</script>
<?php elseif (isset($_GET['edit'])): ?>
<script>document.addEventListener('DOMContentLoaded', function () { openExhibitModal('exhibit_form.php?id=<?= (int)$_GET['edit'] ?>', <?= htmlspecialchars(json_encode(t('ex.edit')), ENT_QUOTES) ?>); });</script>
<?php endif; ?>
<?php require __DIR__ . '/lib/_footer.php'; ?>
