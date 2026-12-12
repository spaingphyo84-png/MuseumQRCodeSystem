<?php declare(strict_types=1);
require __DIR__ . '/lib/auth.php';
require_login('admin');
require_once __DIR__ . '/lib/import_parser.php';
require_once __DIR__ . '/lib/import_templates.php';
require_once __DIR__ . '/lib/qr.php';

$pdo = new PDO(
    "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER,
    $DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+06:30'"]
);

$availableRooms = $pdo->query('SELECT id, name, name_mm FROM rooms ORDER BY name, id')->fetchAll(PDO::FETCH_ASSOC);
$template = strtolower((string)($_GET['template'] ?? ''));
if ($template !== '') {
    try {
        [$data, $filename, $mime] = match ($template) {
            'csv' => [import_template_csv(), 'museum-exhibit-template.csv', 'text/csv; charset=UTF-8'],
            'xlsx' => [import_template_xlsx(), 'museum-exhibit-template.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            'docx' => [import_template_docx(), 'museum-exhibit-template.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            default => throw new RuntimeException('Unknown template format.'),
        };
    } catch (Throwable $e) {
        http_response_code(400);
        exit(htmlspecialchars($e->getMessage()));
    }

    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($data));
    echo $data;
    exit;
}

function norm_match_name(string $s): string
{
    $s = trim($s);
    $s = preg_replace('/^[\(\[]?[0-9၀-၉]+[\)\]\.\။\-\s]+/u', '', $s) ?? $s;
    $s = preg_replace('/[^\p{L}\p{N}\p{M}]+/u', '', $s) ?? $s;
    return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
}

function import_records(PDO $pdo, array $records, int $userId, string $uploadDir, string $baseUrl, int $defaultRoomId = 0, bool $updateOnly = true, array $imagesByRecord = [], bool $allowDuplicates = false): array
{
    $allExhibits = $pdo->query('SELECT id, room_id, name, name_mm FROM exhibits ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
    $byRoomAndName = [];
    $byNameGlobal = [];
    $globalNameCounts = [];
    foreach ($allExhibits as $ex) {
        $exId = (int)$ex['id'];
        $rId = (int)($ex['room_id'] ?? 0);
        foreach ([(string)($ex['name'] ?? ''), (string)($ex['name_mm'] ?? '')] as $cand) {
            $k = norm_match_name($cand);
            if ($k === '') continue;
            if (!isset($byRoomAndName[$rId][$k])) $byRoomAndName[$rId][$k] = $exId;
            if (!isset($byNameGlobal[$k])) {
                $byNameGlobal[$k] = $exId;
                $globalNameCounts[$k] = 1;
            } elseif ($byNameGlobal[$k] !== $exId) {
                $globalNameCounts[$k] = ($globalNameCounts[$k] ?? 1) + 1;
            }
        }
    }

    $updStmt = $pdo->prepare(
        'UPDATE exhibits SET
            name = COALESCE(NULLIF(NULLIF(TRIM(name), ""), "-"), NULLIF(NULLIF(?, ""), "-")),
            name_mm = COALESCE(NULLIF(NULLIF(TRIM(name_mm), ""), "-"), NULLIF(NULLIF(?, ""), "-")),
            description = COALESCE(NULLIF(NULLIF(TRIM(description), ""), "-"), ?),
            description_mm = COALESCE(NULLIF(NULLIF(TRIM(description_mm), ""), "-"), ?),
            room_id = COALESCE(room_id, ?),
            historical_period = COALESCE(NULLIF(NULLIF(TRIM(historical_period), ""), "-"), ?),
            historical_period_mm = COALESCE(NULLIF(NULLIF(TRIM(historical_period_mm), ""), "-"), ?),
            category = COALESCE(NULLIF(NULLIF(TRIM(category), ""), "-"), ?),
            category_mm = COALESCE(NULLIF(NULLIF(TRIM(category_mm), ""), "-"), ?),
            discovery_period = COALESCE(NULLIF(NULLIF(TRIM(discovery_period), ""), "-"), ?),
            discovery_period_mm = COALESCE(NULLIF(NULLIF(TRIM(discovery_period_mm), ""), "-"), ?),
            note = COALESCE(NULLIF(NULLIF(TRIM(note), ""), "-"), ?),
            note_mm = COALESCE(NULLIF(NULLIF(TRIM(note_mm), ""), "-"), ?),
            length = COALESCE(NULLIF(NULLIF(NULLIF(NULLIF(TRIM(length), ""), "-"), "—"), "_"), ?),
            length_mm = COALESCE(NULLIF(NULLIF(NULLIF(NULLIF(TRIM(length_mm), ""), "-"), "—"), "_"), ?),
            width = COALESCE(NULLIF(NULLIF(NULLIF(NULLIF(TRIM(width), ""), "-"), "—"), "_"), ?),
            width_mm = COALESCE(NULLIF(NULLIF(NULLIF(NULLIF(TRIM(width_mm), ""), "-"), "—"), "_"), ?),
            height = COALESCE(NULLIF(NULLIF(NULLIF(NULLIF(TRIM(height), ""), "-"), "—"), "_"), ?),
            height_mm = COALESCE(NULLIF(NULLIF(NULLIF(NULLIF(TRIM(height_mm), ""), "-"), "—"), "_"), ?),
            diameter = COALESCE(NULLIF(NULLIF(NULLIF(NULLIF(TRIM(diameter), ""), "-"), "—"), "_"), ?),
            diameter_mm = COALESCE(NULLIF(NULLIF(NULLIF(NULLIF(TRIM(diameter_mm), ""), "-"), "—"), "_"), ?),
            weight = COALESCE(NULLIF(NULLIF(NULLIF(NULLIF(TRIM(weight), ""), "-"), "—"), "_"), ?),
            weight_mm = COALESCE(NULLIF(NULLIF(NULLIF(NULLIF(TRIM(weight_mm), ""), "-"), "—"), "_"), ?),
            origin = COALESCE(NULLIF(NULLIF(TRIM(origin), ""), "-"), ?),
            extra_attributes = CASE
                WHEN ? IS NULL OR ? = "" THEN extra_attributes
                WHEN extra_attributes IS NULL OR JSON_TYPE(extra_attributes) <> "OBJECT" THEN CAST(? AS JSON)
                ELSE JSON_MERGE_PATCH(extra_attributes, CAST(? AS JSON))
            END
         WHERE id = ?'
    );

    $insertExhibit = $pdo->prepare(
        'INSERT INTO exhibits
             (name, name_mm, description, description_mm, image_path, room_id,
             historical_period, historical_period_mm,
             category, category_mm, discovery_period, discovery_period_mm,
             note, note_mm,
             length, length_mm, width, width_mm, height, height_mm,
             diameter, diameter_mm, weight, weight_mm, origin, extra_attributes)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );

    $imgLookupStmt = $pdo->prepare('SELECT id, path FROM exhibit_images WHERE exhibit_id = ? ORDER BY sort_order, id');
    $imgInsertStmt = $pdo->prepare('INSERT INTO exhibit_images (exhibit_id, path, sort_order) VALUES (?,?,?)');
    $imgUpdateCoverStmt = $pdo->prepare('UPDATE exhibits SET image_path = COALESCE(NULLIF(image_path, ""), ?) WHERE id = ?');

    $updatedCount = 0;
    $createdCount = 0;
    $skipped = 0;
    $imagesAdded = 0;
    $touchedIds = [];
    $skippedRows = [];

    $pdo->beginTransaction();
    try {
        foreach ($records as $recIndex => $record) {
            $rowNum = $recIndex + 2; // approximate: header is row 1
            $name = trim((string)($record['name'] ?? ''));
            $nameMm = trim((string)($record['name_mm'] ?? ''));
            $displayName = $nameMm !== '' ? $nameMm : $name;
            if ($name === '' && $nameMm === '') {
                $skipped++;
                $skippedRows[] = ['row' => $rowNum, 'name' => '', 'reason' => 'အမည် မရှိပါ (Missing name)'];
                continue;
            }

            $existingId = 0;
            if (!$allowDuplicates) {
                foreach ([$name, $nameMm] as $cand) {
                    $k = norm_match_name($cand);
                    if ($k === '') continue;
                    if ($defaultRoomId > 0) {
                        if (isset($byRoomAndName[$defaultRoomId][$k])) {
                            $existingId = $byRoomAndName[$defaultRoomId][$k];
                            break;
                        }
                        // Fall back to an unambiguous global match so exhibits
                        // that were previously unassigned or filed in another
                        // room still have their missing details filled in.
                        if (isset($byNameGlobal[$k]) && ($globalNameCounts[$k] ?? 0) === 1) {
                            $existingId = $byNameGlobal[$k];
                            break;
                        }
                    } elseif (isset($byNameGlobal[$k])) {
                        $existingId = $byNameGlobal[$k];
                        break;
                    }
                }
            }

            $roomVal = $defaultRoomId > 0 ? $defaultRoomId : null;
            $extraAttributes = $record['extra_attributes'] ?? null;
            $extraJson = is_array($extraAttributes) && $extraAttributes !== [] ? json_encode($extraAttributes, JSON_UNESCAPED_UNICODE) : null;

            $vals = [
                $name !== '' ? $name : $nameMm,
                $nameMm !== '' ? $nameMm : null,
                trim((string)($record['description'] ?? '')) !== '' ? trim((string)($record['description'])) : null,
                trim((string)($record['description_mm'] ?? '')) !== '' ? trim((string)($record['description_mm'])) : null,
                $roomVal,
                trim((string)($record['historical_period'] ?? '')) !== '' ? trim((string)($record['historical_period'])) : null,
                trim((string)($record['historical_period_mm'] ?? '')) !== '' ? trim((string)($record['historical_period_mm'])) : null,
                trim((string)($record['category'] ?? '')) !== '' ? trim((string)($record['category'])) : null,
                trim((string)($record['category_mm'] ?? '')) !== '' ? trim((string)($record['category_mm'])) : null,
                trim((string)($record['discovery_period'] ?? '')) !== '' ? trim((string)($record['discovery_period'])) : null,
                trim((string)($record['discovery_period_mm'] ?? '')) !== '' ? trim((string)($record['discovery_period_mm'])) : null,
                trim((string)($record['note'] ?? '')) !== '' ? trim((string)($record['note'])) : null,
                trim((string)($record['note_mm'] ?? '')) !== '' ? trim((string)($record['note_mm'])) : null,
                trim((string)($record['length'] ?? '')) !== '' ? trim((string)($record['length'])) : null,
                trim((string)($record['length_mm'] ?? '')) !== '' ? trim((string)($record['length_mm'])) : null,
                trim((string)($record['width'] ?? '')) !== '' ? trim((string)($record['width'])) : null,
                trim((string)($record['width_mm'] ?? '')) !== '' ? trim((string)($record['width_mm'])) : null,
                trim((string)($record['height'] ?? '')) !== '' ? trim((string)($record['height'])) : null,
                trim((string)($record['height_mm'] ?? '')) !== '' ? trim((string)($record['height_mm'])) : null,
                trim((string)($record['diameter'] ?? '')) !== '' ? trim((string)($record['diameter'])) : null,
                trim((string)($record['diameter_mm'] ?? '')) !== '' ? trim((string)($record['diameter_mm'])) : null,
                trim((string)($record['weight'] ?? '')) !== '' ? trim((string)($record['weight'])) : null,
                trim((string)($record['weight_mm'] ?? '')) !== '' ? trim((string)($record['weight_mm'])) : null,
                trim((string)($record['origin'] ?? '')) !== '' ? trim((string)($record['origin'])) : null,
            ];

            $targetId = 0;
            if ($existingId > 0) {
                $updStmt->execute([...$vals, $extraJson, $extraJson, $extraJson, $extraJson, $existingId]);
                $targetId = $existingId;
                $touchedIds[] = $existingId;
                $updatedCount++;
            } else {
                if ($updateOnly && !$allowDuplicates) {
                    $skipped++;
                    $skippedRows[] = ['row' => $rowNum, 'name' => $displayName, 'reason' => 'ကိုက်ညီသော ပစ္စည်း မတွေ့ပါ (No matching exhibit; update-only mode)'];
                    continue;
                }
                $insertExhibit->execute([
                    $vals[0], $vals[1], $vals[2], $vals[3], null, $vals[4],
                    $vals[5], $vals[6], $vals[7], $vals[8], $vals[9], $vals[10],
                    $vals[11], $vals[12], $vals[13], $vals[14], $vals[15], $vals[16],
                    $vals[17], $vals[18], $vals[19], $vals[20], $vals[21], $vals[22],
                    $vals[23], $extraJson ?? json_encode(new stdClass()),
                ]);
                $targetId = (int)$pdo->lastInsertId();
                $touchedIds[] = $targetId;
                $createdCount++;
                // register for subsequent rows in same import (only when not allowing duplicates)
                if (!$allowDuplicates) {
                    foreach ([$name, $nameMm] as $cand) {
                        $k = norm_match_name($cand);
                        if ($k === '') continue;
                        $rId = $defaultRoomId > 0 ? $defaultRoomId : 0;
                        if (!isset($byRoomAndName[$rId][$k])) $byRoomAndName[$rId][$k] = $targetId;
                        if (!isset($byNameGlobal[$k])) $byNameGlobal[$k] = $targetId;
                    }
                }
            }

            // Attach embedded images for this record (append, do not replace existing)
            if ($targetId > 0 && !empty($imagesByRecord[$recIndex]) && is_array($imagesByRecord[$recIndex])) {
                $imgLookupStmt->execute([$targetId]);
                $existingImgs = $imgLookupStmt->fetchAll(PDO::FETCH_ASSOC);
                $nextSort = 0;
                $existingNames = [];
                $existingHashes = [];
                foreach ($existingImgs as $ei) {
                    $nextSort = max($nextSort, ((int)($ei['sort_order'] ?? 0)) + 1);
                    $existingPath = basename((string)($ei['path'] ?? ''));
                    if ($existingPath === '') continue;
                    $existingNames[$existingPath] = true;
                    $fullPath = rtrim($uploadDir, '/') . '/' . $existingPath;
                    if (is_file($fullPath)) {
                        $hash = @hash_file('sha256', $fullPath);
                        if (is_string($hash) && $hash !== '') {
                            $existingHashes[$hash] = true;
                        }
                    }
                }
                $firstInserted = null;
                foreach ($imagesByRecord[$recIndex] as $img) {
                    $bytes = (string)($img['bytes'] ?? '');
                    $srcName = (string)($img['name'] ?? 'image.bin');
                    if ($bytes === '') continue;
                    // Re-importing the same spreadsheet must not duplicate an
                    // exhibit's photos, so skip bytes already stored for it.
                    $contentHash = hash('sha256', $bytes);
                    if (isset($existingHashes[$contentHash])) continue;
                    $saved = import_save_image_bytes($bytes, $srcName, $uploadDir);
                    if ($saved === null) continue;
                    // avoid exact filename collision (unlikely) and skip if somehow same basename exists
                    if (isset($existingNames[$saved])) continue;
                    $imgInsertStmt->execute([$targetId, $saved, $nextSort]);
                    $nextSort++;
                    $imagesAdded++;
                    $existingNames[$saved] = true;
                    $existingHashes[$contentHash] = true;
                    if ($firstInserted === null) $firstInserted = $saved;
                }
                if ($firstInserted !== null) {
                    $imgUpdateCoverStmt->execute([$firstInserted, $targetId]);
                }
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    $qrOk = 0;
    $qrErrors = [];
    foreach (array_unique($touchedIds) as $id) {
        try {
            generate_exhibit_qr($pdo, $uploadDir, $baseUrl, $id);
            $qrOk++;
        } catch (Throwable $e) {
            $qrErrors[] = '#' . $id . ': ' . $e->getMessage();
        }
    }
    return [
        'exhibits' => $updatedCount + $createdCount,
        'updated' => $updatedCount,
        'created' => $createdCount,
        'rooms' => 0,
        'qr_ok' => $qrOk,
        'qr_failed' => count($qrErrors),
        'skipped' => $skipped,
        'images_added' => $imagesAdded,
        'qr_errors' => $qrErrors,
        'skipped_rows' => $skippedRows,
    ];
}

$error = '';
$result = null;
if (isset($_GET['done'])) {
    $stored = $_SESSION['import_result'] ?? null;
    unset($_SESSION['import_result']);
    if (is_array($stored)) $result = $stored;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $file = $_FILES['import_file'] ?? null;
    $uploadError = is_array($file) ? (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
    if ($uploadError !== UPLOAD_ERR_OK) {
        $error = t('imp.error_upload');
    } else {
        try {
            $parsed = import_parse_file_with_images((string)$file['tmp_name'], (string)$file['name']);
            $records = $parsed['records'];
            $imagesByRecord = $parsed['images'] ?? [];
            if ($records === []) {
                $error = t('imp.error_empty');
            } else {
                @set_time_limit(0);
                $defaultRoomId = (int)($_POST['target_room_id'] ?? 0);
                $updateOnly = isset($_POST['update_only']);
                $allowDuplicates = isset($_POST['allow_duplicates']);
                $result = import_records($pdo, $records, (int)$_SESSION['user_id'], $UPLOAD_DIR, $BASE_URL, $defaultRoomId, $updateOnly, $imagesByRecord, $allowDuplicates);
                $_SESSION['import_result'] = $result;
                header('Location: import_exhibits.php?done=1');
                exit;
            }
        } catch (Throwable $e) {
            $error = t('imp.error_parse') . ' ' . $e->getMessage();
        }
    }
}

$selectedRoomId = (int)($_POST['target_room_id'] ?? 0);
$updateOnlyChecked = ($_SERVER['REQUEST_METHOD'] !== 'POST') || isset($_POST['update_only']);
$allowDuplicatesChecked = ($_SERVER['REQUEST_METHOD'] !== 'POST') || isset($_POST['allow_duplicates']);
$pageTitle = t('imp.title');
$active = 'exhibits';
require __DIR__ . '/lib/_header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
    <div>
        <h1 class="mb-0"><?= htmlspecialchars(t('imp.title')) ?></h1>
        <span class="muted"><?= htmlspecialchars(t('imp.subtitle')) ?></span>
    </div>
    <div class="d-flex flex-wrap gap-2 admin-page-actions">
        <a class="btn btn-outline-secondary" href="exhibits.php"><?= htmlspecialchars(t('imp.back')) ?></a>
    </div>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if (is_array($result)): ?>
    <div class="alert alert-success">
        <h2 class="h5"><?= htmlspecialchars(t('imp.result_title')) ?></h2>
        <ul class="mb-0">
            <li><?= htmlspecialchars(t('imp.result_updated', ['count' => (int)($result['updated'] ?? 0)])) ?></li>
            <li><?= htmlspecialchars(t('imp.result_created', ['count' => (int)($result['created'] ?? 0)])) ?></li>
            <li><?= htmlspecialchars(t('imp.result_skipped_no_match', ['count' => (int)($result['skipped'] ?? 0)])) ?></li>
            <li><?= htmlspecialchars(t('imp.result_qr', ['count' => (int)($result['qr_ok'] ?? 0)])) ?></li>
            <?php if (isset($result['images_added'])): ?>
                <li><?= htmlspecialchars((admin_lang() === 'mm' ? 'ထည့်သွင်းပြီးသော ပုံများ' : 'Images imported') . ': ' . (int)$result['images_added']) ?></li>
            <?php endif; ?>
            <?php if (!empty($result['qr_failed'])): ?>
                <li><?= htmlspecialchars(t('imp.result_qr_failed', ['count' => (int)$result['qr_failed']])) ?></li>
            <?php endif; ?>
        </ul>
        <?php if (!empty($result['qr_errors'])): ?>
            <ul class="mb-0 mt-2 small text-danger">
                <?php foreach ((array)$result['qr_errors'] as $qrError): ?>
                    <li><?= htmlspecialchars((string)$qrError) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if (!empty($result['skipped_rows']) && is_array($result['skipped_rows'])): ?>
            <hr>
            <details open>
                <summary class="fw-semibold">ကျော်လွှားခဲ့သော (Skipped) စာရင်း — <?= (int)count($result['skipped_rows']) ?> ခု</summary>
                <div class="table-responsive mt-2">
                    <table class="table table-sm table-bordered mb-0 bg-white">
                        <thead>
                            <tr>
                                <th style="width:90px">Row</th>
                                <th>ပစ္စည်းအမည် (Name)</th>
                                <th>အကြောင်းရင်း (Reason)</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($result['skipped_rows'] as $sr): ?>
                            <tr>
                                <td><?= htmlspecialchars((string)($sr['row'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($sr['name'] ?? '—')) ?></td>
                                <td><?= htmlspecialchars((string)($sr['reason'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-body">
                <h2 class="h5"><?= htmlspecialchars(t('imp.upload_title')) ?></h2>
                <p class="muted"><?= htmlspecialchars(t('imp.upload_hint')) ?></p>
                <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">

                    <div class="mb-3">
                        <label class="form-label" for="targetRoomId"><?= htmlspecialchars(t('imp.target_room')) ?></label>
                        <select class="form-select" id="targetRoomId" name="target_room_id">
                            <option value="0"<?= $selectedRoomId === 0 ? ' selected' : '' ?>><?= htmlspecialchars(t('imp.target_room_all')) ?></option>
                            <?php foreach ($availableRooms as $ar): ?>
                                <?php $arId = (int)$ar['id']; ?>
                                <option value="<?= $arId ?>"<?= $selectedRoomId === $arId ? ' selected' : '' ?>><?= htmlspecialchars(localized_room_name((string)$ar['name'], $ar['name_mm'] === null ? null : (string)$ar['name_mm'])) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" value="1" id="updateOnly" name="update_only"<?= $updateOnlyChecked ? ' checked' : '' ?>>
                        <label class="form-check-label" for="updateOnly"><?= htmlspecialchars(t('imp.update_only')) ?></label>
                        <div class="form-text"><?= htmlspecialchars(t('imp.update_only_hint')) ?></div>
                    </div>

                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" value="1" id="allowDuplicates" name="allow_duplicates"<?= $allowDuplicatesChecked ? ' checked' : '' ?>>
                        <label class="form-check-label" for="allowDuplicates">နာမည်တူ ပစ္စည်းများကို သီးခြားစီ ထည့်သွင်းရန် (Allow Duplicate Names)</label>
                        <div class="form-text">အမှန်ခြစ်ထားပါက Excel ထဲရှိ Row တစ်ခုချင်းစီကို နာမည်တူနေသော်လည်း သီးခြားပစ္စည်းအသစ်အဖြစ် အပြည့်အစုံ ထည့်သွင်းမည်။ (မခြစ်ထားပါက နာမည်တူကို ရှိပြီးသားပစ္စည်းနှင့် ကိုက်ညီ၍ Update လုပ်မည်)</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="importFile"><?= htmlspecialchars(t('imp.file_label')) ?></label>
                        <input class="form-control" type="file" id="importFile" name="import_file" accept=".csv,.xlsx,.docx" required>
                        <div class="form-text"><?= htmlspecialchars(t('imp.file_hint')) ?></div>
                    </div>

                    <button class="btn btn-primary" type="submit"><?= htmlspecialchars(t('imp.submit')) ?></button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h5"><?= htmlspecialchars(t('imp.template_title')) ?></h2>
                <p class="muted"><?= htmlspecialchars(t('imp.template_hint')) ?></p>
                <div class="d-grid gap-2">
                    <a class="btn btn-outline-secondary" href="import_exhibits.php?template=csv"><?= htmlspecialchars(t('imp.download_csv')) ?></a>
                    <a class="btn btn-outline-secondary" href="import_exhibits.php?template=xlsx"><?= htmlspecialchars(t('imp.download_xlsx')) ?></a>
                    <a class="btn btn-outline-secondary" href="import_exhibits.php?template=docx"><?= htmlspecialchars(t('imp.download_docx')) ?></a>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <h2 class="h5"><?= htmlspecialchars(t('imp.help_title')) ?></h2>
                <p class="muted mb-0"><?= htmlspecialchars(t('imp.help_hint')) ?></p>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/lib/_footer.php'; ?>
