<?php declare(strict_types=1);
require __DIR__ . '/lib/auth.php';
require_login('admin');

$pdo = new PDO(
    "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER,
    $DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+06:30'"]
);

$exhibits = $pdo->query(
    'SELECT e.id, e.name, e.name_mm, e.historical_period,
            (SELECT i.path FROM exhibit_images i
             WHERE i.exhibit_id = e.id ORDER BY i.sort_order, i.id LIMIT 1) AS cover
     FROM exhibits e
     ORDER BY e.id DESC'
)->fetchAll(PDO::FETCH_ASSOC);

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

$pageTitle = t('ex.title');
$active = 'exhibits';
require __DIR__ . '/lib/_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="mb-0"><?= htmlspecialchars(t('ex.title')) ?></h1>
        <span class="muted"><?= htmlspecialchars(t('ex.total', ['count' => count($exhibits)])) ?></span>
    </div>
    <button type="button" class="btn btn-primary" onclick="openExhibitModal('exhibit_form.php', <?= htmlspecialchars(json_encode(t('form.create')), ENT_QUOTES) ?>)"><?= htmlspecialchars(t('ex.add')) ?></button>
</div>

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
                    <th scope="col"><?= htmlspecialchars(t('ex.col_mm')) ?></th>
                    <th scope="col"><?= htmlspecialchars(t('ex.col_period')) ?></th>
                    <th scope="col" class="text-end"><?= htmlspecialchars(t('ex.col_actions')) ?></th>
                </tr>
            </thead>
            <tbody>
            <?php if ($exhibits === []): ?>
                <tr><td colspan="5" class="text-body-secondary"><?= htmlspecialchars(t('ex.empty')) ?></td></tr>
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
                    <td><?= htmlspecialchars((string)$e['name']) ?></td>
                    <td><?= htmlspecialchars((string)($e['name_mm'] ?? '')) ?></td>
                    <td><?= htmlspecialchars((string)$e['historical_period']) ?></td>
                    <td class="text-end">
                        <div class="d-inline-flex gap-1">
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="openExhibitModal('exhibit_form.php?id=<?= (int)$e['id'] ?>', <?= htmlspecialchars(json_encode(t('ex.edit')), ENT_QUOTES) ?>)"><?= htmlspecialchars(t('ex.edit')) ?></button>
                            <form method="post" action="generate_qr.php" class="inline">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
                                <button class="btn btn-outline-secondary btn-sm"><?= htmlspecialchars(t('ex.qr')) ?></button>
                            </form>
                            <button type="button" class="btn btn-danger btn-sm" data-delete="<?= (int)$e['id'] ?>" data-name="<?= htmlspecialchars((string)$e['name'], ENT_QUOTES) ?>"><?= htmlspecialchars(t('ex.delete')) ?></button>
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
<script>document.addEventListener('DOMContentLoaded', function () { openExhibitModal('exhibit_form.php', <?= htmlspecialchars(json_encode(t('form.create')), ENT_QUOTES) ?>); });</script>
<?php elseif (isset($_GET['edit'])): ?>
<script>document.addEventListener('DOMContentLoaded', function () { openExhibitModal('exhibit_form.php?id=<?= (int)$_GET['edit'] ?>', <?= htmlspecialchars(json_encode(t('ex.edit')), ENT_QUOTES) ?>); });</script>
<?php endif; ?>
<?php require __DIR__ . '/lib/_footer.php'; ?>
