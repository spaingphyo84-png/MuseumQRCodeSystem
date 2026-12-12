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
    'SELECT r.id, r.name, r.name_mm, r.description, r.description_mm, COUNT(e.id) AS exhibit_count,
             (SELECT i.path FROM exhibit_images i
              JOIN exhibits e2 ON e2.id = i.exhibit_id
              WHERE e2.room_id = r.id
              ORDER BY e2.id DESC, i.sort_order, i.id
              LIMIT 1) AS cover
      FROM rooms r
      LEFT JOIN exhibits e ON e.room_id = r.id
      GROUP BY r.id, r.name, r.name_mm, r.description, r.description_mm
      ORDER BY r.name, r.id'
)->fetchAll(PDO::FETCH_ASSOC);

$roomLimit = 12;
$visibleRoomIds = array_map('intval', array_column(array_slice($rooms, 0, $roomLimit), 'id'));
$hasMoreRooms = count($rooms) > $roomLimit;

$messages = [
    'created' => ['success', 'room.msg.created'],
    'updated' => ['success', 'room.msg.updated'],
    'deleted' => ['success', 'room.msg.deleted'],
    'required' => ['danger', 'room.msg.required'],
    'missing' => ['warning', 'room.msg.missing'],
];
$msg = (string)($_GET['msg'] ?? '');
if (isset($messages[$msg])) {
    $toast = [$messages[$msg][0], t($messages[$msg][1])];
}

$pageTitle = t('room.title');
$active = 'rooms';
require __DIR__ . '/lib/_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
    <div>
        <h1 class="mb-0"><?= htmlspecialchars(t('room.title')) ?></h1>
        <span class="muted"><?= htmlspecialchars(t('room.total', ['count' => count($rooms)])) ?></span>
    </div>
    <div class="d-flex flex-wrap gap-2 admin-page-actions">
        <button type="button" class="btn btn-primary" onclick="openRoomModal('room_form.php', <?= htmlspecialchars(json_encode(t('room.form.create')), ENT_QUOTES) ?>)"><?= htmlspecialchars(t('room.add')) ?></button>
    </div>
</div>

<?php if ($rooms !== []): ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <input type="search" class="form-control form-control-sm room-search-input" id="roomSearch" placeholder="<?= htmlspecialchars(t('room.search')) ?>" autocomplete="off">
        <?php if ($hasMoreRooms): ?>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="roomMore"
                    data-more-label="<?= htmlspecialchars(t('ex.show_more_rooms'), ENT_QUOTES) ?>"
                    data-less-label="<?= htmlspecialchars(t('ex.show_fewer_rooms'), ENT_QUOTES) ?>"><?= htmlspecialchars(t('ex.show_more_rooms')) ?></button>
        <?php endif; ?>
    </div>

    <div class="room-card-grid">
        <?php foreach ($rooms as $r): ?>
            <?php
            $roomId = (int)$r['id'];
            $enName = (string)$r['name'];
            $mmName = (string)($r['name_mm'] ?? '');
            $roomName = localized_room_name($enName, $mmName);
            $description = localized_name((string)($r['description'] ?? ''), $r['description_mm'] ?? null);
            $searchText = trim($enName . ' ' . $mmName . ' ' . (string)($r['description'] ?? '') . ' ' . (string)($r['description_mm'] ?? ''));
            $isExtra = !in_array($roomId, $visibleRoomIds, true);
            $coverPath = (string)($r['cover'] ?? '');
            $coverUrl = $coverPath !== '' ? '/uploads/' . rawurlencode(basename($coverPath)) : '';
            $isEmptyCover = $coverUrl === '';
            ?>
            <div class="card room-card h-100 room-card-item<?= $isEmptyCover ? ' room-card-empty' : '' ?><?= $isExtra ? ' room-card-extra' : '' ?>"
                 data-room-card
                 data-extra="<?= $isExtra ? '1' : '0' ?>"
                 data-search="<?= htmlspecialchars($searchText, ENT_QUOTES) ?>">
                <div class="room-card-media<?= $isEmptyCover ? ' room-card-media-empty' : '' ?>">
                    <?php if (!$isEmptyCover): ?>
                        <img src="<?= htmlspecialchars($coverUrl, ENT_QUOTES) ?>" alt="">
                    <?php endif; ?>
                    <span class="room-card-shade"></span>
                    <span class="room-card-count-badge"><?= htmlspecialchars(t('room.exhibit_count', ['count' => (int)$r['exhibit_count']])) ?></span>
                </div>
                <div class="card-body d-flex flex-column">
                    <h2 class="card-title h5 mb-2 room-card-title"><?= htmlspecialchars($roomName) ?></h2>
                    <?php if ($description !== ''): ?>
                        <p class="room-card-description mb-3"><?= htmlspecialchars($description) ?></p>
                    <?php else: ?>
                        <div class="mb-3"></div>
                    <?php endif; ?>

                    <div class="d-flex flex-wrap gap-1 mt-auto room-card-actions">
                        <a class="btn btn-primary btn-sm" href="exhibits.php?room_id=<?= $roomId ?>"><?= htmlspecialchars(t('room.view_exhibits')) ?></a>
                        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="openRoomModal('room_form.php?id=<?= $roomId ?>', <?= htmlspecialchars(json_encode(t('room.edit')), ENT_QUOTES) ?>)"><?= htmlspecialchars(t('room.edit')) ?></button>
                        <button type="button" class="btn btn-danger btn-sm" data-delete="<?= $roomId ?>" data-count="<?= (int)$r['exhibit_count'] ?>" data-name="<?= htmlspecialchars($roomName, ENT_QUOTES) ?>"><?= htmlspecialchars(t('room.delete')) ?></button>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="card room-empty-state">
        <div class="card-body text-body-secondary"><?= htmlspecialchars(t('room.empty')) ?></div>
    </div>
<?php endif; ?>

<form method="post" action="delete_room.php" id="deleteForm" class="d-none">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <input type="hidden" name="id" value="">
    <input type="hidden" name="delete_exhibits" value="0">
</form>

<script>
    document.querySelectorAll('[data-delete]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const exhibitCount = parseInt(btn.dataset.count || '0', 10);
            adminConfirm({
                title: (window.ADMIN_I18N && window.ADMIN_I18N.confirmTitle) || 'Please confirm',
                message: <?= json_encode(t('room.delete_message'), JSON_UNESCAPED_UNICODE) ?>.replace(':name', btn.dataset.name),
                okLabel: (window.ADMIN_I18N && window.ADMIN_I18N.confirmOk) || 'Confirm',
                okVariant: 'danger',
                checkboxLabel: exhibitCount > 0
                    ? 'ဤအခန်းထဲရှိ ပြပွဲပစ္စည်း (' + exhibitCount + ') ခုကိုပါ ဖျက်ရန်'
                    : null,
                checkboxChecked: false,
                onConfirm: function (checked) {
                    const form = document.getElementById('deleteForm');
                    form.querySelector('[name="id"]').value = btn.dataset.delete;
                    form.querySelector('[name="delete_exhibits"]').value = checked && exhibitCount > 0 ? '1' : '0';
                    form.submit();
                }
            });
        });
    });

    const roomSearch = document.getElementById('roomSearch');
    const roomCards = document.querySelectorAll('[data-room-card]');
    const roomMore = document.getElementById('roomMore');
    let roomsExpanded = false;

    function applyRoomCards() {
        const q = roomSearch ? roomSearch.value.toLowerCase() : '';
        roomCards.forEach(function (card) {
            const matches = q === '' || (card.dataset.search || card.textContent).toLowerCase().indexOf(q) !== -1;
            const withinLimit = q !== '' || roomsExpanded || card.dataset.extra !== '1';
            card.hidden = !matches || !withinLimit;
        });
        if (roomMore) {
            roomMore.hidden = q !== '';
            roomMore.textContent = roomsExpanded ? roomMore.dataset.lessLabel : roomMore.dataset.moreLabel;
        }
    }

    if (roomSearch) {
        roomSearch.addEventListener('input', applyRoomCards);
    }
    if (roomMore) {
        roomMore.addEventListener('click', function () {
            roomsExpanded = !roomsExpanded;
            applyRoomCards();
        });
    }
    applyRoomCards();
</script>
<?php if (isset($_GET['add'])): ?>
<script>document.addEventListener('DOMContentLoaded', function () { openRoomModal('room_form.php', <?= htmlspecialchars(json_encode(t('room.form.create')), ENT_QUOTES) ?>); });</script>
<?php elseif (isset($_GET['edit'])): ?>
<script>document.addEventListener('DOMContentLoaded', function () { openRoomModal('room_form.php?id=<?= (int)$_GET['edit'] ?>', <?= htmlspecialchars(json_encode(t('room.edit')), ENT_QUOTES) ?>); });</script>
<?php endif; ?>
<?php require __DIR__ . '/lib/_footer.php'; ?>
