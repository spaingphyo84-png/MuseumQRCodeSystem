<?php declare(strict_types=1);
require __DIR__ . '/lib/auth.php';
require_login('admin');
require_once __DIR__ . '/lib/import_parser.php';
require_once __DIR__ . '/lib/import_templates.php';
require_once __DIR__ . '/lib/qr.php';
require_once __DIR__ . '/lib/exhibit_files.php';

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

function import_session_tmp_dir(string $uploadDir): string
{
    $dir = rtrim($uploadDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'tmp_imports';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function import_cleanup_pending(array $pending): void
{
    $path = (string)($pending['path'] ?? '');
    if ($path !== '' && is_file($path)) {
        @unlink($path);
    }
}

function import_delete_exhibit_media(PDO $pdo, int $exhibitId, string $uploadDir): void
{
    $imgStmt = $pdo->prepare('SELECT path FROM exhibit_images WHERE exhibit_id = ?');
    $imgStmt->execute([$exhibitId]);
    $paths = $imgStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $exStmt = $pdo->prepare('SELECT image_path FROM exhibits WHERE id = ?');
    $exStmt->execute([$exhibitId]);
    $cover = $exStmt->fetchColumn();
    if (is_string($cover) && trim($cover) !== '') $paths[] = $cover;

    $seen = [];
    foreach ($paths as $p) {
        $base = basename((string)$p);
        if ($base === '' || isset($seen[$base])) continue;
        $seen[$base] = true;
        $full = rtrim($uploadDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $base;
        if (is_file($full)) {
            // delete only if not referenced elsewhere (defensive)
            $ref = $pdo->prepare('SELECT COUNT(*) FROM exhibit_images WHERE path = ? AND exhibit_id <> ?');
            $ref->execute([$base, $exhibitId]);
            $ref2 = $pdo->prepare('SELECT COUNT(*) FROM exhibits WHERE image_path = ? AND id <> ?');
            $ref2->execute([$base, $exhibitId]);
            if ((int)$ref->fetchColumn() === 0 && (int)$ref2->fetchColumn() === 0) {
                @unlink($full);
            }
        }
    }
    $qr = rtrim($uploadDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'qr' . DIRECTORY_SEPARATOR . $exhibitId . '.png';
    if (is_file($qr)) @unlink($qr);
}

/**
 * @return array<string,mixed>
 */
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
    $createdIds = [];
    $skippedRows = [];

    $pdo->beginTransaction();
    try {
        foreach ($records as $recIndex => $record) {
            $rowNum = $recIndex + 2; // approximate: header is row 1
            $record = import_clamp_record_lengths(is_array($record) ? $record : []);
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
                $createdIds[] = $targetId;
                $createdCount++;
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
                    $contentHash = hash('sha256', $bytes);
                    if (isset($existingHashes[$contentHash])) continue;
                    $saved = import_save_image_bytes($bytes, $srcName, $uploadDir);
                    if ($saved === null) continue;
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
        'created_ids' => array_values(array_unique(array_map('intval', $createdIds))),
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
$preview = null;
$pending = is_array($_SESSION['import_pending'] ?? null) ? $_SESSION['import_pending'] : null;
$undoBatch = is_array($_SESSION['import_last_batch'] ?? null) ? $_SESSION['import_last_batch'] : null;

if (isset($_GET['done'])) {
    $stored = $_SESSION['import_result'] ?? null;
    unset($_SESSION['import_result']);
    if (is_array($stored)) $result = $stored;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? 'upload');

    if ($action === 'cancel_preview') {
        if (is_array($pending)) import_cleanup_pending($pending);
        unset($_SESSION['import_pending']);
        header('Location: import_exhibits.php');
        exit;
    }

    if ($action === 'undo_last_import') {
        $batch = is_array($undoBatch) ? $undoBatch : null;
        $ids = is_array($batch['created_ids'] ?? null) ? array_values(array_unique(array_filter(array_map('intval', $batch['created_ids']), static fn($v) => $v > 0))) : [];
        if ($ids === []) {
            $error = 'ပြန်ဖျက်ရန် နောက်ဆုံးတင်ထားသည့် အသစ်ထည့်ပစ္စည်းများ မရှိပါ။';
        } else {
            try {
                $pdo->beginTransaction();
                // delete dependent rows/media for these created exhibits
                foreach ($ids as $exId) {
                    import_delete_exhibit_media($pdo, $exId, $UPLOAD_DIR);
                }
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                // delete images rows (cascade would also do this, but be explicit)
                $pdo->prepare("DELETE FROM exhibit_images WHERE exhibit_id IN ($placeholders)")->execute($ids);
                $pdo->prepare("DELETE FROM exhibit_views WHERE exhibit_id IN ($placeholders)")->execute($ids);
                $pdo->prepare("DELETE FROM audit_log WHERE exhibit_id IN ($placeholders)")->execute($ids);
                $pdo->prepare("DELETE FROM exhibits WHERE id IN ($placeholders)")->execute($ids);
                $pdo->commit();
                unset($_SESSION['import_last_batch']);
                $_SESSION['import_result'] = [
                    'exhibits' => 0,
                    'updated' => 0,
                    'created' => 0,
                    'skipped' => 0,
                    'qr_ok' => 0,
                    'qr_failed' => 0,
                    'qr_errors' => [],
                    'skipped_rows' => [],
                    'images_added' => 0,
                    'undone_count' => count($ids),
                    'message' => 'နောက်ဆုံးတင်ခဲ့သည့် အသုတ်ကို ပြန်ဖျက်ပြီးပါပြီ။',
                ];
                header('Location: import_exhibits.php?done=1');
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = 'ပြန်ဖျက်ခြင်း မအောင်မြင်ပါ။ ' . $e->getMessage();
            }
        }
    } elseif ($action === 'confirm_import') {
        if (!is_array($pending) || empty($pending['path']) || !is_file((string)$pending['path'])) {
            $error = 'ဖိုင်အချက်အလက် မတွေ့ပါ။ ဖိုင်ကို ထပ်မံရွေးချယ်ပြီး တင်ပါ။';
            unset($_SESSION['import_pending']);
            $pending = null;
        } else {
            $map = $_POST['map'] ?? [];
            if (!is_array($map)) $map = [];
            // Validate name mapping exists
            $hasName = false;
            foreach ($map as $v) {
                if ($v === 'name' || $v === 'name_mm') { $hasName = true; break; }
            }
            if (!$hasName) {
                $error = 'ဤဖိုင်သည် ပြတိုက်ပစ္စည်းစာရင်း ဖိုင် မဟုတ်ပါ (ပစ္စည်းအမည် ကော်လံ မတွေ့ရှိပါ)။ ပစ္စည်းအမည် (မြန်မာ သို့မဟုတ် English) ကို Dropdown မှ ရွေးချယ်ပါ။';
                // rebuild preview for redisplay
                try {
                    $rows = import_read_raw_rows((string)$pending['path'], (string)$pending['original_name']);
                    $preview = import_preview_from_rows($rows);
                } catch (Throwable $e) {
                    $error .= ' ' . $e->getMessage();
                }
            } else {
                try {
                    @set_time_limit(0);
                    $rows = import_read_raw_rows((string)$pending['path'], (string)$pending['original_name']);
                    $records = import_apply_mapping($rows, $map);
                    $imagesByRecord = [];
                    // for xlsx/docx, re-parse to get images aligned by record index using default parser
                    $ext = strtolower(pathinfo((string)$pending['original_name'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['xlsx', 'docx'], true)) {
                        // Best-effort: use parsed images by index from auto parse (same row order) when mapping uses same rows.
                        // Simpler: extract images via full parser and attach by sequential record order.
                        $parsedWithImages = import_parse_file_with_images((string)$pending['path'], (string)$pending['original_name']);
                        $imagesByRecord = is_array($parsedWithImages['images'] ?? null) ? $parsedWithImages['images'] : [];
                        // If record counts differ greatly, keep images empty to avoid mismapping.
                        if (count($imagesByRecord) > 0 && abs(count($records) - count($parsedWithImages['records'] ?? [])) > max(3, (int)floor(count($records) * 0.2))) {
                            $imagesByRecord = [];
                        }
                    }

                    if ($records === []) {
                        $error = 'ဤဖိုင်တွင် ထည့်သွင်းနိုင်သော ပစ္စည်းအချက်အလက် မတွေ့ပါ။ (ပစ္စည်းအမည် ကော်လံ/တန်ဖိုးများကို စစ်ဆေးပါ)';
                        $preview = import_preview_from_rows($rows);
                    } else {
                        // hard stop if all records missing names (extra safety)
                        $hasAnyName = false;
                        foreach ($records as $r) {
                            $nm = trim((string)($r['name_mm'] ?? $r['name'] ?? ''));
                            if ($nm !== '') { $hasAnyName = true; break; }
                        }
                        if (!$hasAnyName) {
                            $error = 'ဤဖိုင်သည် ပြတိုက်ပစ္စည်းစာရင်း ဖိုင် မဟုတ်ပါ (ပစ္စည်းအမည် ကော်လံ မတွေ့ရှိပါ)။';
                            $preview = import_preview_from_rows($rows);
                        } else {
                            $defaultRoomId = (int)($pending['target_room_id'] ?? 0);
                            $updateOnly = !empty($pending['update_only']);
                            $allowDuplicates = !empty($pending['allow_duplicates']);
                            $result = import_records($pdo, $records, (int)$_SESSION['user_id'], $UPLOAD_DIR, $BASE_URL, $defaultRoomId, $updateOnly, $imagesByRecord, $allowDuplicates);
                            // store undo batch (only created ids can be safely undone)
                            $createdIds = is_array($result['created_ids'] ?? null) ? $result['created_ids'] : [];
                            if ($createdIds !== []) {
                                $_SESSION['import_last_batch'] = [
                                    'created_ids' => array_values($createdIds),
                                    'created_at' => date('c'),
                                    'source_name' => (string)($pending['original_name'] ?? ''),
                                    'count' => count($createdIds),
                                ];
                            } else {
                                // keep previous batch? better clear to avoid confusing undo
                                unset($_SESSION['import_last_batch']);
                            }
                            import_cleanup_pending($pending);
                            unset($_SESSION['import_pending']);
                            $_SESSION['import_result'] = $result;
                            header('Location: import_exhibits.php?done=1');
                            exit;
                        }
                    }
                } catch (Throwable $e) {
                    $error = t('imp.error_parse') . ' ' . $e->getMessage();
                    try {
                        $rows = import_read_raw_rows((string)$pending['path'], (string)$pending['original_name']);
                        $preview = import_preview_from_rows($rows);
                    } catch (Throwable $e2) {
                        // ignore
                    }
                }
            }
        }
    } else {
        // upload step
        $file = $_FILES['import_file'] ?? null;
        $uploadError = is_array($file) ? (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
        $maxBytes = 20 * 1024 * 1024;
        if ($uploadError !== UPLOAD_ERR_OK) {
            $error = t('imp.error_upload');
        } elseif (!is_array($file) || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) {
            $error = t('imp.error_upload');
        } else {
            $originalName = (string)($file['name'] ?? 'upload');
            $size = (int)($file['size'] ?? 0);
            $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            if ($size <= 0) {
                $error = t('imp.error_empty_file');
            } elseif ($size > $maxBytes) {
                $error = t('imp.error_too_large');
            } elseif (!in_array($ext, ['csv', 'xlsx', 'docx'], true)) {
                $error = t('imp.error_type');
            } else {
                try {
                    $tmpDir = import_session_tmp_dir($UPLOAD_DIR);
                    // cleanup previous pending
                    if (is_array($pending)) import_cleanup_pending($pending);
                    $storedName = 'import_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
                    $dest = $tmpDir . DIRECTORY_SEPARATOR . $storedName;
                    if (!move_uploaded_file((string)$file['tmp_name'], $dest)) {
                        throw new RuntimeException('Could not store uploaded file.');
                    }
                    @chmod($dest, 0640);
                    $pending = [
                        'path' => $dest,
                        'original_name' => $originalName,
                        'stored_name' => $storedName,
                        'size' => $size,
                        'target_room_id' => (int)($_POST['target_room_id'] ?? 0),
                        'update_only' => isset($_POST['update_only']),
                        'allow_duplicates' => isset($_POST['allow_duplicates']),
                        'uploaded_at' => date('c'),
                    ];
                    $_SESSION['import_pending'] = $pending;
                    $rows = import_read_raw_rows($dest, $originalName);
                    $preview = import_preview_from_rows($rows);
                    if (($preview['total_data_rows'] ?? 0) < 1) {
                        $error = t('imp.error_empty');
                    }
                } catch (Throwable $e) {
                    if (isset($dest) && is_file($dest)) @unlink($dest);
                    unset($_SESSION['import_pending']);
                    $pending = null;
                    $error = t('imp.error_parse') . ' ' . $e->getMessage();
                }
            }
        }
    }
}

// If there is a pending file and no preview built yet (GET after redirect-like state), build preview
if ($error === '' && $preview === null && is_array($pending) && !empty($pending['path']) && is_file((string)$pending['path']) && !isset($_GET['done'])) {
    try {
        $rows = import_read_raw_rows((string)$pending['path'], (string)$pending['original_name']);
        $preview = import_preview_from_rows($rows);
    } catch (Throwable $e) {
        $error = t('imp.error_parse') . ' ' . $e->getMessage();
        import_cleanup_pending($pending);
        unset($_SESSION['import_pending']);
        $pending = null;
    }
}

$selectedRoomId = (int)($_POST['target_room_id'] ?? ($pending['target_room_id'] ?? 0));
$updateOnlyChecked = ($_SERVER['REQUEST_METHOD'] !== 'POST') ? (bool)($pending['update_only'] ?? true) : isset($_POST['update_only']);
$allowDuplicatesChecked = ($_SERVER['REQUEST_METHOD'] !== 'POST') ? (bool)($pending['allow_duplicates'] ?? true) : isset($_POST['allow_duplicates']);
if (!is_array($pending)) {
    $updateOnlyChecked = ($_SERVER['REQUEST_METHOD'] !== 'POST') || isset($_POST['update_only']);
    $allowDuplicatesChecked = ($_SERVER['REQUEST_METHOD'] !== 'POST') || isset($_POST['allow_duplicates']);
}
$pageTitle = t('imp.title');
$active = 'exhibits';
require __DIR__ . '/lib/_header.php';

$systemFields = import_system_fields();
$lastUndo = is_array($_SESSION['import_last_batch'] ?? null) ? $_SESSION['import_last_batch'] : null;
$trimPreview = static function (string $v, int $len = 80): string {
    $v = trim($v);
    if ($v === '') return '';
    if (function_exists('mb_strimwidth')) return (string)mb_strimwidth($v, 0, $len, '...', 'UTF-8');
    if (function_exists('mb_substr')) return mb_strlen($v, 'UTF-8') > $len ? mb_substr($v, 0, $len, 'UTF-8') . '...' : $v;
    return strlen($v) > $len ? substr($v, 0, $len) . '...' : $v;
};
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
    <div class="alert alert-danger" style="white-space:pre-wrap"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if (is_array($result)): ?>
    <div class="alert alert-success">
        <h2 class="h5"><?= htmlspecialchars(t('imp.result_title')) ?></h2>
        <?php if (!empty($result['message'])): ?>
            <p class="mb-2"><?= htmlspecialchars((string)$result['message']) ?></p>
        <?php endif; ?>
        <?php if (!empty($result['undone_count'])): ?>
            <p class="mb-0">ပြန်ဖျက်လိုက်သော ပစ္စည်းအရေအတွက်: <strong><?= (int)$result['undone_count'] ?></strong></p>
        <?php else: ?>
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
        <?php endif; ?>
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

<?php if (is_array($preview) && is_array($pending)): ?>
    <div class="card mb-3 border-primary">
        <div class="card-body">
            <h2 class="h5 mb-2">ကော်လံများ စစ်ဆေးတွဲဖက်ရန်နှင့် အစမ်းကြည့်ရှုရန် (Column Mapping & Preview)</h2>
            <p class="muted mb-2">
                ဖိုင်: <strong><?= htmlspecialchars((string)($pending['original_name'] ?? '')) ?></strong>
                · တွေ့ရှိသော အတန်းအရေအတွက် (Data rows): <strong><?= (int)($preview['total_data_rows'] ?? 0) ?></strong>
            </p>
            <div class="alert alert-warning py-2 mb-3">
                <strong>အရေးကြီး:</strong> "ပစ္စည်းအမည်" (Name / Name Myanmar) ကို အနည်းဆုံး တစ်ခု သတ်မှတ်ရွေးချယ်ရမည်။ မရွေးချယ်ပါက Import မလုပ်နိုင်ပါ။
                မလိုအပ်သော ကော်လံများကို <em>-- မထည့်ပါ (Ignore) --</em> ဟု ထားနိုင်ပါသည်။
            </div>

            <form method="post" id="confirmImportForm">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="confirm_import">

                <div class="table-responsive mb-3">
                    <table class="table table-sm table-bordered align-middle bg-white">
                        <thead class="table-light">
                            <tr>
                                <th style="min-width:60px">#</th>
                                <th style="min-width:220px">ဖိုင်ထဲရှိ ကော်လံခေါင်းစဉ် (File Column)</th>
                                <th style="min-width:320px">System Field သို့ တွဲဖက်ရန်</th>
                                <th style="min-width:220px">နမူနာ တန်ဖိုး (Sample)</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        $headers = is_array($preview['headers'] ?? null) ? $preview['headers'] : [];
                        $suggested = is_array($preview['suggested_map'] ?? null) ? $preview['suggested_map'] : [];
                        $sampleRows = is_array($preview['sample_rows'] ?? null) ? $preview['sample_rows'] : [];
                        $postedMap = (isset($_POST['map']) && is_array($_POST['map'])) ? $_POST['map'] : null;
                        foreach ($headers as $idx => $headerLabel):
                            $suggestedVal = (string)($suggested[$idx] ?? '__ignore__');
                            $selectedVal = $postedMap !== null ? (string)($postedMap[$idx] ?? '__ignore__') : $suggestedVal;
                            if ($selectedVal === '') $selectedVal = '__ignore__';
                            $sampleVal = '';
                            foreach ($sampleRows as $sr) {
                                $v = trim((string)($sr[$idx] ?? ''));
                                if ($v !== '') { $sampleVal = $v; break; }
                            }
                        ?>
                            <tr>
                                <td class="text-muted"><?= (int)$idx + 1 ?></td>
                                <td><strong><?= htmlspecialchars($headerLabel !== '' ? $headerLabel : '(Column ' . ((int)$idx + 1) . ')') ?></strong></td>
                                <td>
                                    <select class="form-select form-select-sm" name="map[<?= (int)$idx ?>]">
                                        <?php foreach ($systemFields as $fieldKey => $meta): ?>
                                            <?php $label = (string)($meta['label_mm'] ?? $fieldKey); ?>
                                            <option value="<?= htmlspecialchars($fieldKey) ?>"<?= $selectedVal === $fieldKey ? ' selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td class="small text-muted"><?= htmlspecialchars($trimPreview($sampleVal, 80)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <h3 class="h6">အစမ်းကြည့်ရှုရန် နမူနာ အတန်း ၅ ခု (Sample Rows)</h3>
                <div class="table-responsive mb-3">
                    <table class="table table-sm table-striped table-bordered bg-white">
                        <thead>
                            <tr>
                                <?php foreach ($headers as $headerLabel): ?>
                                    <th class="small"><?= htmlspecialchars($headerLabel !== '' ? $headerLabel : '-') ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($sampleRows === []): ?>
                                <tr><td colspan="<?= max(1, count($headers)) ?>" class="text-muted">နမူနာဒေတာ မရှိပါ</td></tr>
                            <?php else: ?>
                                <?php foreach ($sampleRows as $sr): ?>
                                    <tr>
                                        <?php foreach ($headers as $i => $_): ?>
                                            <td class="small"><?= htmlspecialchars($trimPreview((string)($sr[$i] ?? ''), 60)) ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <button class="btn btn-primary" type="submit" id="confirmImportBtn">အတည်ပြု ထည့်သွင်းမည် (Confirm &amp; Import)</button>
                </div>
            </form>
            <form method="post" class="mt-2" id="cancelPreviewForm">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="cancel_preview">
                <button class="btn btn-outline-secondary" type="submit">ပယ်ဖျက်မည် (Cancel)</button>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-body">
                <h2 class="h5"><?= htmlspecialchars(t('imp.upload_title')) ?></h2>
                <p class="muted"><?= htmlspecialchars(t('imp.upload_hint')) ?></p>
                <form method="post" enctype="multipart/form-data" id="uploadImportForm">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="upload">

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

                    <button class="btn btn-primary" type="submit" id="uploadImportBtn"><?= htmlspecialchars(t('imp.submit')) ?></button>
                </form>
            </div>
        </div>

        <?php if (is_array($lastUndo) && !empty($lastUndo['created_ids'])): ?>
            <div class="card mt-3 border-danger">
                <div class="card-body">
                    <h2 class="h6 text-danger mb-2">နောက်ဆုံးတင်ခဲ့သည်ကို ပြန်ဖျက်ရန် (Undo Last Import)</h2>
                    <p class="small text-muted mb-2">
                        နောက်ဆုံးတင်ခဲ့သည့် ဖိုင်: <strong><?= htmlspecialchars((string)($lastUndo['source_name'] ?? '-')) ?></strong><br>
                        အသစ်ထည့်ခဲ့သော ပစ္စည်းအရေအတွက်: <strong><?= (int)($lastUndo['count'] ?? count((array)$lastUndo['created_ids'])) ?></strong> ခု
                        <?php if (!empty($lastUndo['created_at'])): ?> (<?= htmlspecialchars((string)$lastUndo['created_at']) ?>)<?php endif; ?>
                    </p>
                    <p class="small text-muted mb-2">ဤခလုတ်သည် <strong>နောက်ဆုံးတင်သည့်အချိန်တွင် အသစ်ဖန်တီးခဲ့သော ပစ္စည်းများ</strong> ကိုသာ ဖျက်မည်။ ရှိပြီးသားပစ္စည်းများကို update လုပ်ခဲ့သည့်အချက်အလက်များကို အလိုအလျောက် မပြန်ပြောင်းပေးနိုင်ပါ။</p>
                    <form method="post" id="undoImportForm" onsubmit="return confirm('နောက်ဆုံးတင်ခဲ့သည့် အသစ်ထည့်ပစ္စည်းများကို ဖျက်မည်မှာ သေချာပါသလား?');">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="undo_last_import">
                        <button type="submit" class="btn btn-outline-danger" id="undoImportBtn">နောက်ဆုံးတင်ခဲ့သည့် အသုတ်ကို ပြန်ဖျက်မည် (Undo Last Import)</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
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
                <hr>
                <ul class="small text-muted mb-0 ps-3">
                    <li>ဖိုင်တင်ပြီးနောက် Column Mapping & Preview ကို စစ်ဆေးပြီးမှသာ Database ထဲသို့ ထည့်သွင်းမည်။</li>
                    <li>အမည် (Name/Name MM) ကော်လံ မရွေးပါက Import ကို တားဆီးပါမည်။</li>
                    <li>Formula error (#N/A, #REF! စသည်) များကို အလိုအလျောက် ဖယ်ရှားပါမည်။</li>
                    <li>မှားတင်မိပါက "Undo Last Import" ဖြင့် နောက်ဆုံးအသစ်ထည့်အသုတ်ကို ပြန်ဖျက်နိုင်ပါသည်။</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    function guardForm(formId, btnId, loadingText) {
        var form = document.getElementById(formId);
        var btn = document.getElementById(btnId);
        if (!form || !btn) return;
        form.addEventListener('submit', function () {
            if (btn.dataset.submitted === '1') return false;
            btn.dataset.submitted = '1';
            btn.disabled = true;
            btn.classList.add('disabled');
            btn.textContent = loadingText;
        });
    }
    guardForm('uploadImportForm', 'uploadImportBtn', 'ဖိုင်ဖတ်နေပါသည်... ခဏစောင့်ပါ');
    guardForm('confirmImportForm', 'confirmImportBtn', 'လုပ်ဆောင်နေပါသည်... ခဏစောင့်ပါ');
    guardForm('undoImportForm', 'undoImportBtn', 'ပြန်ဖျက်နေပါသည်... ခဏစောင့်ပါ');
})();
</script>

<?php require __DIR__ . '/lib/_footer.php'; ?>
