<?php declare(strict_types=1);
require __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/exhibit_files.php';
require_login('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

csrf_check();

$pdo = new PDO(
    "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER,
    $DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+06:30'"]
);

$id = (int)($_POST['id'] ?? 0);
$isEdit = $id > 0;

$field = static fn(string $key): string => trim((string)($_POST[$key] ?? ''));

$knownUnits = ['cm', 'mm', 'kg', 'g', 'm', 'စင်တီမီတာ', 'မီလီမီတာ', 'ကီလိုဂရမ်', 'ဂရမ်', 'မီတာ'];
$withUnit = static function (string $value, string $unitKey, string $defaultUnit) use ($field, $knownUnits): string {
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    foreach ($knownUnits as $unit) {
        $pattern = '/\s*' . preg_quote($unit, '/') . '\s*$/u';
        if (preg_match($pattern, $value)) {
            return $value;
        }
    }

    $unit = $field($unitKey);
    if ($unit === '') {
        $unit = $defaultUnit;
    }

    return $unit === '' ? $value : $value . ' ' . $unit;
};

$name = $field('name');
$nameMm = $field('name_mm');
$description = (string)($_POST['description'] ?? '');
$descriptionMm = (string)($_POST['description_mm'] ?? '');
$period = $field('historical_period');
$periodMm = $field('historical_period_mm');
$material = $field('material');
$materialMm = $field('material_mm');
$category = $field('category');
$categoryMm = $field('category_mm');
$discoveryPeriod = $field('discovery_period');
$discoveryPeriodMm = $field('discovery_period_mm');
$note = $field('note');
$noteMm = $field('note_mm');
$length = $withUnit($field('length'), 'length_unit', 'cm');
$lengthMm = $withUnit($field('length_mm'), 'length_unit_mm', 'စင်တီမီတာ');
$width = $withUnit($field('width'), 'width_unit', 'cm');
$widthMm = $withUnit($field('width_mm'), 'width_unit_mm', 'စင်တီမီတာ');
$height = $withUnit($field('height'), 'height_unit', 'cm');
$heightMm = $withUnit($field('height_mm'), 'height_unit_mm', 'စင်တီမီတာ');
$diameter = $withUnit($field('diameter'), 'diameter_unit', 'cm');
$diameterMm = $withUnit($field('diameter_mm'), 'diameter_unit_mm', 'စင်တီမီတာ');
$weight = $withUnit($field('weight'), 'weight_unit', 'g');
$weightMm = $withUnit($field('weight_mm'), 'weight_unit_mm', 'ဂရမ်');
$origin = $field('origin');
$roomId = (int)($_POST['room_id'] ?? 0);
if ($roomId <= 0) {
    $roomId = null;
}

if (($name === '' && $nameMm === '') || (trim($description) === '' && trim($descriptionMm) === '')) {
    header('Location: exhibits.php?msg=required');
    exit;
}

$roomName = null;
$roomNameMm = null;
if ($roomId !== null) {
    $roomStmt = $pdo->prepare('SELECT id, name, name_mm FROM rooms WHERE id = ?');
    $roomStmt->execute([$roomId]);
    $roomRow = $roomStmt->fetch(PDO::FETCH_ASSOC);
    if (!$roomRow) {
        $roomId = null;
    } else {
        $roomName = (string)$roomRow['name'];
        $roomNameMm = (string)$roomRow['name_mm'];
    }
}

$extra = [];
$keys = $_POST['attr_key'] ?? [];
$valuesEn = $_POST['attr_value_en'] ?? [];
$valuesMm = $_POST['attr_value_mm'] ?? [];
if (is_array($keys) && is_array($valuesEn) && is_array($valuesMm)) {
    foreach ($keys as $i => $k) {
        $k = trim((string)$k);
        $en = trim((string)($valuesEn[$i] ?? ''));
        $mm = trim((string)($valuesMm[$i] ?? ''));
        if ($k === '' || ($en === '' && $mm === '')) {
            continue;
        }
        $extra[$k] = [
            'en' => $en !== '' ? $en : $mm,
            'mm' => $mm !== '' ? $mm : $en,
        ];
    }
}
$extraJson = json_encode($extra);

if (!$isEdit) {
    [$paths, $uploadError] = save_uploaded_images($_FILES['images'] ?? [], $UPLOAD_DIR);
    if ($uploadError !== null) {
        header('Location: exhibits.php?msg=upload');
        exit;
    }
    if ($paths === []) {
        header('Location: exhibits.php?msg=image_required');
        exit;
    }

    $cover = $paths[0] ?? null;

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'INSERT INTO exhibits
                (name, name_mm, description, description_mm, image_path, room_id,
                 historical_period, historical_period_mm,
                 material, material_mm,
                 category, category_mm, discovery_period, discovery_period_mm,
                 note, note_mm,
                 length, length_mm, width, width_mm, height, height_mm,
                 diameter, diameter_mm, weight, weight_mm, origin, extra_attributes)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
        );
        $stmt->execute([
            $name,
            $nameMm !== '' ? $nameMm : null,
            $description,
            $descriptionMm !== '' ? $descriptionMm : null,
            $cover,
            $roomId,
            $period !== '' ? $period : null,
            $periodMm !== '' ? $periodMm : null,
            $material !== '' ? $material : null,
            $materialMm !== '' ? $materialMm : null,
            $category !== '' ? $category : null,
            $categoryMm !== '' ? $categoryMm : null,
            $discoveryPeriod !== '' ? $discoveryPeriod : null,
            $discoveryPeriodMm !== '' ? $discoveryPeriodMm : null,
            $note !== '' ? $note : null,
            $noteMm !== '' ? $noteMm : null,
            $length !== '' ? $length : null,
            $lengthMm !== '' ? $lengthMm : null,
            $width !== '' ? $width : null,
            $widthMm !== '' ? $widthMm : null,
            $height !== '' ? $height : null,
            $heightMm !== '' ? $heightMm : null,
            $diameter !== '' ? $diameter : null,
            $diameterMm !== '' ? $diameterMm : null,
            $weight !== '' ? $weight : null,
            $weightMm !== '' ? $weightMm : null,
            $origin !== '' ? $origin : null,
            $extraJson,
        ]);

        $newId = (int)$pdo->lastInsertId();

        $imgStmt = $pdo->prepare('INSERT INTO exhibit_images (exhibit_id, path, sort_order) VALUES (?,?,?)');
        foreach ($paths as $i => $path) {
            $imgStmt->execute([$newId, basename($path), $i]);
        }

        $log = $pdo->prepare('INSERT INTO audit_log (user_id, exhibit_id, exhibit_name, exhibit_name_mm, room_id, room_name, room_name_mm, action) VALUES (?,?,?,?,?,?,?,?)');
        $log->execute([(int)$_SESSION['user_id'], $newId, $name, $nameMm, $roomId, $roomName, $roomNameMm, 'create']);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        foreach ($paths as $path) {
            @unlink($path);
        }
        header('Location: exhibits.php?msg=upload');
        exit;
    }

    header('Location: exhibits.php?msg=created');
    exit;
}

// ---------- Update ----------
$stmt = $pdo->prepare('SELECT * FROM exhibits WHERE id = ?');
$stmt->execute([$id]);
$exhibit = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$exhibit) {
    header('Location: exhibits.php?msg=missing');
    exit;
}

$imgStmt = $pdo->prepare('SELECT id, path FROM exhibit_images WHERE exhibit_id = ? ORDER BY sort_order, id');
$imgStmt->execute([$id]);
$images = $imgStmt->fetchAll(PDO::FETCH_ASSOC);

$removeIds = array_map('intval', (array)($_POST['remove_image'] ?? []));
$orderedIds = array_map('intval', (array)($_POST['existing_image_id'] ?? []));

[$newPaths, $uploadError] = save_uploaded_images($_FILES['images'] ?? [], $UPLOAD_DIR);
if ($uploadError !== null) {
    header('Location: exhibits.php?msg=upload');
    exit;
}$owned = [];
foreach ($images as $image) {
    $owned[(int)$image['id']] = (string)$image['path'];
}

$keptOrdered = [];
foreach ($orderedIds as $orderedId) {
    if (isset($owned[$orderedId]) && !in_array($orderedId, $removeIds, true) && !in_array($orderedId, $keptOrdered, true)) {
        $keptOrdered[] = $orderedId;
    }
}
foreach ($owned as $ownedId => $ownedPath) {
    if (!in_array($ownedId, $keptOrdered, true) && !in_array($ownedId, $removeIds, true)) {
        $keptOrdered[] = $ownedId;
    }
}

$uploadDir = rtrim($UPLOAD_DIR, DIRECTORY_SEPARATOR);
$cover = null;
if ($keptOrdered !== []) {
    $cover = $uploadDir . DIRECTORY_SEPARATOR . $owned[$keptOrdered[0]];
} elseif ($newPaths !== []) {
    $cover = $newPaths[0];
}

if ($cover === null) {
    header('Location: exhibits.php?msg=image_required');
    exit;
}

try {
    $pdo->beginTransaction();

    if ($removeIds !== []) {
        $in = implode(',', array_fill(0, count($removeIds), '?'));
        $del = $pdo->prepare("DELETE FROM exhibit_images WHERE exhibit_id = ? AND id IN ($in)");
        $del->execute(array_merge([$id], $removeIds));
    }

    $updateOrder = $pdo->prepare('UPDATE exhibit_images SET sort_order = ? WHERE id = ? AND exhibit_id = ?');
    $order = 0;
    foreach ($keptOrdered as $keptId) {
        $updateOrder->execute([$order++, $keptId, $id]);
    }

    $insertImage = $pdo->prepare('INSERT INTO exhibit_images (exhibit_id, path, sort_order) VALUES (?,?,?)');
    foreach ($newPaths as $path) {
        $insertImage->execute([$id, basename($path), $order++]);
    }

    $update = $pdo->prepare(
        'UPDATE exhibits
         SET name = ?, name_mm = ?, description = ?, description_mm = ?, image_path = ?, room_id = ?,
             historical_period = ?, historical_period_mm = ?,
             material = ?, material_mm = ?,
             category = ?, category_mm = ?, discovery_period = ?, discovery_period_mm = ?,
             note = ?, note_mm = ?,
             length = ?, length_mm = ?, width = ?, width_mm = ?, height = ?, height_mm = ?,
             diameter = ?, diameter_mm = ?, weight = ?, weight_mm = ?, origin = ?,
             extra_attributes = ?
         WHERE id = ?'
    );
    $update->execute([
        $name,
        $nameMm !== '' ? $nameMm : null,
        $description,
        $descriptionMm !== '' ? $descriptionMm : null,
        $cover,
        $roomId,
        $period !== '' ? $period : null,
        $periodMm !== '' ? $periodMm : null,
        $material !== '' ? $material : null,
        $materialMm !== '' ? $materialMm : null,
        $category !== '' ? $category : null,
        $categoryMm !== '' ? $categoryMm : null,
        $discoveryPeriod !== '' ? $discoveryPeriod : null,
        $discoveryPeriodMm !== '' ? $discoveryPeriodMm : null,
        $note !== '' ? $note : null,
        $noteMm !== '' ? $noteMm : null,
        $length !== '' ? $length : null,
        $lengthMm !== '' ? $lengthMm : null,
        $width !== '' ? $width : null,
        $widthMm !== '' ? $widthMm : null,
        $height !== '' ? $height : null,
        $heightMm !== '' ? $heightMm : null,
        $diameter !== '' ? $diameter : null,
        $diameterMm !== '' ? $diameterMm : null,
        $weight !== '' ? $weight : null,
        $weightMm !== '' ? $weightMm : null,
        $origin !== '' ? $origin : null,
        $extraJson,
        $id,
    ]);

    $audit = $pdo->prepare('INSERT INTO audit_log (user_id, exhibit_id, exhibit_name, exhibit_name_mm, room_id, room_name, room_name_mm, action) VALUES (?,?,?,?,?,?,?,?)');
    $audit->execute([(int)$_SESSION['user_id'], $id, $name, $nameMm, $roomId, $roomName, $roomNameMm, 'update']);

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    foreach ($newPaths as $path) {
        @unlink($path);
    }
    header('Location: exhibits.php?msg=upload');
    exit;
}

foreach ($removeIds as $removeId) {
    if (isset($owned[$removeId])) {
        remove_upload_if_unused($pdo, $uploadDir . DIRECTORY_SEPARATOR . $owned[$removeId], $UPLOAD_DIR);
    }
}

header('Location: exhibits.php?msg=updated');
exit;
