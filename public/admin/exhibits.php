<?php declare(strict_types=1);
require __DIR__ . '/lib/auth.php';
require_login('admin');

$pdo = new PDO(
    "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER,
    $DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+06:30'"]
);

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
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="mb-0"><?= htmlspecialchars(t('ex.title')) ?></h1>
        <span class="muted"><?= htmlspecialchars(t('ex.total', ['count' => count($exhibits)])) ?></span>
    </div>
    <button type="button" class="btn btn-primary" onclick="openExhibitModal('<?= htmlspecialchars($addFormUrl, ENT_QUOTES) ?>', <?= htmlspecialchars(json_encode(t('form.create')), ENT_QUOTES) ?>)"><?= htmlspecialchars(t('ex.add')) ?></button>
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
    <div class="mb-3">
        <input type="search" class="form-control" id="exhibitSearch" placeholder="<?= htmlspecialchars(t('ex.search')) ?>" autocomplete="off">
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
                <tr>
                    <td>
                        <?php if (!empty($e['cover'])): ?>
                            <img src="/uploads/<?= htmlspecialchars(rawurlencode((string)$e['cover'])) ?>" alt="" class="rounded" style="width:44px;height:44px;object-fit:cover">
                        <?php else: ?>
                            <span class="d-inline-block rounded bg-body-secondary" style="width:44px;height:44px"></span>
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars(localized_name((string)$e['name'], $e['name_mm'] === null ? null : (string)$e['name_mm'])) ?></td>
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
    if (search) {
        search.addEventListener('input', function () {
            const q = search.value.toLowerCase();
            document.querySelectorAll('#exhibitTable tbody tr').forEach(function (row) {
                row.hidden = q !== '' && row.textContent.toLowerCase().indexOf(q) === -1;
            });
        });
    }
</script>
<?php if (isset($_GET['add'])): ?>
<script>document.addEventListener('DOMContentLoaded', function () { openExhibitModal('<?= htmlspecialchars($addFormUrl, ENT_QUOTES) ?>', <?= htmlspecialchars(json_encode(t('form.create')), ENT_QUOTES) ?>); });</script>
<?php elseif (isset($_GET['edit'])): ?>
<script>document.addEventListener('DOMContentLoaded', function () { openExhibitModal('exhibit_form.php?id=<?= (int)$_GET['edit'] ?>', <?= htmlspecialchars(json_encode(t('ex.edit')), ENT_QUOTES) ?>); });</script>
<?php endif; ?>
<?php require __DIR__ . '/lib/_footer.php'; ?>
