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

$detailColumns = [
    'name', 'name_mm', 'description', 'description_mm',
    'historical_period', 'historical_period_mm',
    'category', 'category_mm',
    'discovery_period', 'discovery_period_mm', 'note', 'note_mm',
    'length', 'length_mm', 'width', 'width_mm', 'height', 'height_mm',
    'diameter', 'diameter_mm', 'weight', 'weight_mm', 'origin',
];

$exhibit = null;
$images = [];
$attrRows = [];
$rooms = $pdo->query('SELECT id, name, name_mm FROM rooms ORDER BY name, id')->fetchAll(PDO::FETCH_ASSOC);

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM exhibits WHERE id = ?');
    $stmt->execute([$id]);
    $exhibit = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$exhibit) {
        echo '<div class="alert alert-warning mb-0">' . htmlspecialchars(t('form.not_found')) . '</div>';
        return;
    }

    $imgStmt = $pdo->prepare('SELECT id, path FROM exhibit_images WHERE exhibit_id = ? ORDER BY sort_order, id');
    $imgStmt->execute([$id]);
    $images = $imgStmt->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($exhibit['extra_attributes'])) {
        $decoded = json_decode((string)$exhibit['extra_attributes'], true);
        if (is_array($decoded)) {
            if (array_is_list($decoded)) {
                foreach ($decoded as $attrRow) {
                    if (!is_array($attrRow)) {
                        continue;
                    }
                    $attrRows[] = [
                        'key' => (string)($attrRow['key_en'] ?? $attrRow['key_mm'] ?? ''),
                        'value_en' => (string)($attrRow['value_en'] ?? ''),
                        'value_mm' => (string)($attrRow['value_mm'] ?? ''),
                    ];
                }
            } else {
                foreach ($decoded as $attrKey => $attrValue) {
                    if (is_array($attrValue)) {
                        $attrRows[] = [
                            'key' => (string)$attrKey,
                            'value_en' => (string)($attrValue['en'] ?? ''),
                            'value_mm' => (string)($attrValue['mm'] ?? ''),
                        ];
                    } else {
                        $attrRows[] = [
                            'key' => (string)$attrKey,
                            'value_en' => (string)$attrValue,
                            'value_mm' => '',
                        ];
                    }
                }
            }
        }
    }
}

$form = [];
foreach ($detailColumns as $column) {
    $form[$column] = (string)($exhibit[$column] ?? '');
}
$requestedRoomId = (int)($_GET['room_id'] ?? 0);
$validRoomIds = array_map('intval', array_column($rooms, 'id'));
$selectedRoomId = $isEdit
    ? (int)($exhibit['room_id'] ?? 0)
    : (in_array($requestedRoomId, $validRoomIds, true) ? $requestedRoomId : 0);
if ($attrRows === []) {
    $attrRows[] = ['key' => '', 'value_en' => '', 'value_mm' => ''];
}
?>
<form method="post" enctype="multipart/form-data" action="exhibit_save.php" class="admin-form" data-active-lang="en">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <input type="hidden" name="id" value="<?= $isEdit ? (int)$id : 0 ?>">

    <div class="editor">
        <div class="editor-main">
            <div class="form-lang-switch" role="group" aria-label="Form language">
                <button type="button" class="active" data-form-lang-btn="en" onclick="setFormLang('en')">English</button>
                <button type="button" data-form-lang-btn="mm" onclick="setFormLang('mm')">မြန်မာ</button>
            </div>

            <div data-form-lang="en">
                <label class="form-label" for="ex-name"><?= htmlspecialchars(t('form.name_en')) ?></label>
                <input class="form-control mb-3" id="ex-name" name="name" value="<?= htmlspecialchars($form['name']) ?>" required>            </div>
            <div data-form-lang="mm">
                <label class="form-label" for="ex-name-mm"><?= htmlspecialchars(t('form.name_mm')) ?></label>
                <input class="form-control mb-3" id="ex-name-mm" name="name_mm" value="<?= htmlspecialchars($form['name_mm']) ?>" required>
            </div>

            <h3 class="section-title"><?= htmlspecialchars(t('form.section_details')) ?></h3>
            <div data-form-lang="en">
                <label class="form-label"><?= htmlspecialchars(t('form.category_en')) ?></label>
                <input class="form-control mb-3" name="category" value="<?= htmlspecialchars($form['category']) ?>">
                <label class="form-label"><?= htmlspecialchars(t('form.period_en')) ?></label>
                <input class="form-control mb-3" name="historical_period" value="<?= htmlspecialchars($form['historical_period']) ?>">
                <label class="form-label"><?= htmlspecialchars(t('form.discovery_en')) ?></label>
                <input class="form-control mb-3" name="discovery_period" value="<?= htmlspecialchars($form['discovery_period']) ?>">
                <label class="form-label"><?= htmlspecialchars(t('form.note')) ?></label>
                <input class="form-control mb-3" name="note" value="<?= htmlspecialchars($form['note']) ?>" placeholder="e.g. Donated in 1998">
            </div>
            <div data-form-lang="mm">
                <label class="form-label"><?= htmlspecialchars(t('form.category_mm')) ?></label>
                <input class="form-control mb-3" name="category_mm" value="<?= htmlspecialchars($form['category_mm']) ?>">
                <label class="form-label"><?= htmlspecialchars(t('form.period_mm')) ?></label>
                <input class="form-control mb-3" name="historical_period_mm" value="<?= htmlspecialchars($form['historical_period_mm']) ?>">
                <label class="form-label"><?= htmlspecialchars(t('form.discovery_mm')) ?></label>
                <input class="form-control mb-3" name="discovery_period_mm" value="<?= htmlspecialchars($form['discovery_period_mm']) ?>">
                <label class="form-label"><?= htmlspecialchars(t('form.note_mm')) ?></label>
                <input class="form-control mb-3" name="note_mm" value="<?= htmlspecialchars($form['note_mm']) ?>" placeholder="ဥပမာ။ ၁၉၉၈ ခုနှစ်တွင် လှူဒါန်းခဲ့သည်">
            </div>

            <div data-form-lang="en">
                <div class="row g-3">
                    <div class="col-6 col-md-4">
                        <label class="form-label"><?= htmlspecialchars(t('form.length')) ?></label>
                        <input class="form-control" name="length" value="<?= htmlspecialchars($form['length']) ?>" placeholder="e.g. 12 cm">
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label"><?= htmlspecialchars(t('form.width')) ?></label>
                        <input class="form-control" name="width" value="<?= htmlspecialchars($form['width']) ?>" placeholder="e.g. 8 cm">
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label"><?= htmlspecialchars(t('form.height')) ?></label>
                        <input class="form-control" name="height" value="<?= htmlspecialchars($form['height']) ?>" placeholder="e.g. 5 cm">
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label"><?= htmlspecialchars(t('form.diameter')) ?></label>
                        <input class="form-control" name="diameter" value="<?= htmlspecialchars($form['diameter']) ?>" placeholder="e.g. 10 cm">
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label"><?= htmlspecialchars(t('form.weight')) ?></label>
                        <input class="form-control" name="weight" value="<?= htmlspecialchars($form['weight']) ?>" placeholder="e.g. 320 g">
                    </div>
                </div>
                <div class="form-text"><?= htmlspecialchars(t('form.free_text_hint')) ?></div>
            </div>
            <div data-form-lang="mm">
                <div class="row g-3">
                    <div class="col-6 col-md-4">
                        <label class="form-label"><?= htmlspecialchars(t('form.length_mm')) ?></label>
                        <input class="form-control" name="length_mm" value="<?= htmlspecialchars($form['length_mm']) ?>" placeholder="ဥပမာ။ ၁၂ စင်တီမီတာ">
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label"><?= htmlspecialchars(t('form.width_mm')) ?></label>
                        <input class="form-control" name="width_mm" value="<?= htmlspecialchars($form['width_mm']) ?>" placeholder="ဥပမာ။ ၈ စင်တီမီတာ">
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label"><?= htmlspecialchars(t('form.height_mm')) ?></label>
                        <input class="form-control" name="height_mm" value="<?= htmlspecialchars($form['height_mm']) ?>" placeholder="ဥပမာ။ ၅ စင်တီမီတာ">
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label"><?= htmlspecialchars(t('form.diameter_mm')) ?></label>
                        <input class="form-control" name="diameter_mm" value="<?= htmlspecialchars($form['diameter_mm']) ?>" placeholder="ဥပမာ။ ၁၀ စင်တီမီတာ">
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label"><?= htmlspecialchars(t('form.weight_mm')) ?></label>
                        <input class="form-control" name="weight_mm" value="<?= htmlspecialchars($form['weight_mm']) ?>" placeholder="ဥပမာ။ ၃၂၀ ဂရမ်">
                    </div>
                </div>
                <div class="form-text"><?= htmlspecialchars(t('form.free_text_hint_mm')) ?></div>
            </div>
        </div>

        <aside class="editor-side">
            <div class="card">
                <div class="card-body">
                    <h6 class="card-title"><?= htmlspecialchars(t('form.room')) ?></h6>
                    <select class="form-select" name="room_id">
                        <option value="0"><?= htmlspecialchars(t('form.room_none')) ?></option>
                        <?php foreach ($rooms as $room): ?>
                            <?php $roomName = localized_room_name((string)$room['name'], $room['name_mm'] === null ? null : (string)$room['name_mm']); ?>
                            <option value="<?= (int)$room['id'] ?>"<?= $selectedRoomId === (int)$room['id'] ? ' selected' : '' ?>>
                                <?= htmlspecialchars($roomName) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <h6 class="card-title">
                        <span data-lang-label="en"><?= htmlspecialchars(t('form.origin')) ?></span>
                        <span data-lang-label="mm"><?= htmlspecialchars(t('form.origin_mm')) ?></span>
                    </h6>
                    <input class="form-control" name="origin" value="<?= htmlspecialchars($form['origin']) ?>" placeholder="e.g. Bagan" data-pl-en="e.g. Bagan" data-pl-mm="ဥပမာ။ ပုဂံ">
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <h6 class="card-title"><?= htmlspecialchars(t('form.section_desc')) ?></h6>
                    <div data-form-lang="en">
                        <label class="form-label"><?= htmlspecialchars(t('form.description_en')) ?></label>
                        <textarea class="form-control mb-3" name="description" rows="4" required><?= htmlspecialchars($form['description']) ?></textarea>
                    </div>
                    <div data-form-lang="mm">
                        <label class="form-label"><?= htmlspecialchars(t('form.description_mm')) ?></label>
                        <textarea class="form-control mb-3" name="description_mm" rows="4" required><?= htmlspecialchars($form['description_mm']) ?></textarea>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <h6 class="card-title"><?= htmlspecialchars(t('form.images')) ?></h6>
                    <?php if ($isEdit): ?>
                        <p class="text-body-secondary small"><?= htmlspecialchars(t('form.images_hint')) ?></p>
                        <?php if ($images === []): ?>
                            <p class="text-body-secondary mb-2"><?= htmlspecialchars(t('form.no_images')) ?></p>
                        <?php endif; ?>
                        <div id="imageList">
                            <?php foreach ($images as $image): ?>
                                <div class="image-row" draggable="true">
                                    <input type="hidden" name="existing_image_id[]" value="<?= (int)$image['id'] ?>">
                                    <span class="drag-handle" aria-hidden="true">&#8942;&#8942;</span>
                                    <img src="/uploads/<?= htmlspecialchars(rawurlencode((string)$image['path'])) ?>" alt="">
                                    <span class="file-name"><?= htmlspecialchars((string)$image['path']) ?></span>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="moveImage(this,-1)" aria-label="Move up">&#8593;</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="moveImage(this,1)" aria-label="Move down">&#8595;</button>
                                    <label class="remove-toggle">
                                        <input type="checkbox" name="remove_image[]" value="<?= (int)$image['id'] ?>"> <?= htmlspecialchars(t('form.remove')) ?>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <label class="form-label mt-3"><?= htmlspecialchars(t('form.add_images')) ?></label>
                    <input class="form-control" type="file" name="images[]" accept="image/*" multiple>
                    <div id="newImagePreviews" class="new-image-previews"></div>
                    <div class="form-text"><?= htmlspecialchars(t('form.images_note')) ?></div>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <h6 class="card-title"><?= htmlspecialchars(t('form.custom')) ?></h6>
                    <p class="text-body-secondary small mb-2"><?= htmlspecialchars(t('form.custom_hint')) ?></p>
                    <div id="customAttrs">
                        <?php foreach ($attrRows as $row): ?>
                            <div class="row g-2 mb-2 align-items-start attr-row">
                                <div class="col"><input class="form-control" name="attr_key[]" list="attrKeySuggestions" placeholder="<?= htmlspecialchars(t('form.key')) ?>" value="<?= htmlspecialchars($row['key']) ?>"></div>
                                <div class="col">
                                    <div data-lang-label="en"><input class="form-control" name="attr_value_en[]" placeholder="<?= htmlspecialchars(t('form.value_en')) ?>" value="<?= htmlspecialchars($row['value_en']) ?>"></div>
                                    <div data-lang-label="mm"><input class="form-control" name="attr_value_mm[]" placeholder="<?= htmlspecialchars(t('form.value_mm')) ?>" value="<?= htmlspecialchars($row['value_mm']) ?>"></div>
                                </div>
                                <div class="col-auto">
                                    <button type="button" class="btn btn-outline-danger btn-sm attr-remove" aria-label="Remove row">&times;</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <datalist id="attrKeySuggestions">
                        <option value="Title"></option>
                        <option value="Accession number"></option>
                        <option value="Inventory number"></option>
                        <option value="Provenance"></option>
                        <option value="Inscription"></option>
                        <option value="Condition"></option>
                        <option value="Donor"></option>
                        <option value="Collector"></option>
                        <option value="Excavation site"></option>
                        <option value="Dynasty"></option>
                        <option value="Reign"></option>
                        <option value="Maker / Artist"></option>
                        <option value="Technique"></option>
                        <option value="Created year"></option>
                        <option value="Acquired date"></option>
                        <option value="Storage location"></option>
                        <option value="Gallery location"></option>
                        <option value="Restoration history"></option>
                    </datalist>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="addAttrRow()"><?= htmlspecialchars(t('form.add_attr')) ?></button>
                </div>
            </div>

            <?php if ($isEdit): ?>
                <div class="card">
                    <div class="card-body">
                        <h6 class="card-title"><?= htmlspecialchars(t('form.info')) ?></h6>
                        <dl class="row mb-0 small">
                            <dt class="col-5 text-body-secondary fw-normal"><?= htmlspecialchars(t('form.id')) ?></dt>
                            <dd class="col-7 text-end">#<?= (int)$id ?></dd>
                            <dt class="col-5 text-body-secondary fw-normal"><?= htmlspecialchars(t('form.created')) ?></dt>
                            <dd class="col-7 text-end"><?= htmlspecialchars(date('j M Y', strtotime((string)$exhibit['created_at']))) ?></dd>
                            <dt class="col-5 text-body-secondary fw-normal"><?= htmlspecialchars(t('form.updated')) ?></dt>
                            <dd class="col-7 text-end"><?= htmlspecialchars(date('j M Y', strtotime((string)$exhibit['updated_at']))) ?></dd>
                        </dl>
                    </div>
                </div>
            <?php endif; ?>
        </aside>
    </div>

    <div class="d-flex justify-content-end gap-2 border-top pt-3 mt-3">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= htmlspecialchars(t('form.cancel')) ?></button>
        <button type="submit" class="btn btn-primary"><?= htmlspecialchars($isEdit ? t('form.save') : t('form.create')) ?></button>
    </div>
</form>
