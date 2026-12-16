<?php declare(strict_types=1);
if (count(get_included_files()) === 1) { http_response_code(403); exit; }

/**
 * Offline parsers for bulk exhibit import: CSV (UTF-8), XLSX and DOCX.
 * Only PHP built-ins are used (ZipArchive, DOMDocument, fgetcsv) so no data
 * ever leaves the server.
 */

function import_normalize_header(string $value): string
{
    $value = trim($value);
    $value = preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;
    $value = str_replace(["\xC2\xA0", "\r", "\n", "\t"], ' ', $value);
    if (function_exists('mb_strtolower')) {
        $value = mb_strtolower($value, 'UTF-8');
    } else {
        $value = strtolower($value);
    }
    $value = preg_replace('/[^\p{L}\p{N}]+/u', '', $value) ?? '';

    return $value;
}

/**
 * Sanitize a single cell value: strip control chars and neutralize spreadsheet
 * formula errors so they are never stored/displayed as real data.
 */
function import_sanitize_cell(string $value): string
{
    $value = str_replace(["\xC2\xA0"], ' ', $value);
    // Remove ASCII control chars except tab/newline/carriage return (already normalized earlier where needed)
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? $value;
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    // Excel/Sheets formula errors
    if (preg_match('/^(#REF!|#N\/A|#VALUE!|#NAME\?|#DIV\/0!|#NULL!|#NUM!|#CALC!|#SPILL!|#FIELD!|#BLOCKED!|#UNKNOWN!|#GETTING_DATA|#ERROR!)$/i', $value)) {
        return '';
    }
    // Some exports leak "Err:..." markers
    if (preg_match('/^Err:\s*\d+/i', $value)) {
        return '';
    }
    return $value;
}

function import_is_formula_error(string $value): bool
{
    $v = trim($value);
    return $v !== '' && import_sanitize_cell($v) === '' && preg_match('/^(#|Err:)/i', $v) === 1;
}

/**
 * @return array<string, string>
 */
function import_header_aliases(): array
{
    static $aliases = null;
    if ($aliases !== null) {
        return $aliases;
    }

    $map = [
        'name' => [
            'name', 'exhibitname', 'objectname', 'itemname', 'artifactname',
            'title', 'nameen', 'nameenglish', 'အမည်', 'ပစ္စည်းအမည်', 'ပစ္စည်းအမျိုးအမည်', 'ခေါင်းစဉ်',
        ],
        'name_mm' => [
            'namemm', 'namemyanmar', 'myanmarname', 'မြန်မာအမည်', 'အမည်မြန်မာ',
            'ပစ္စည်းအမည်မြန်မာ', 'nameburmese',
        ],
        'category' => [
            'category', 'type', 'material', 'materialtype', 'objecttype',
            'အမျိုးအစား', 'ပစ္စည်းအမျိုးအစား',
        ],
        'category_mm' => [
            'categorymm', 'typemm', 'အမျိုးအစားမြန်မာ',
            'ပြုလုပ်ထားသည့်ပစ္စည်းအမျိုးအစား', 'ပြုလုပ်ထားသည့်အမျိုးအစား', 'ပြုလုပ်ထားသည့်ပစ္စည်း',
        ],
        'historical_period' => [
            'historicalperiod', 'period', 'era', 'age', 'dynasty', 'ကာလ', 'ခေတ်',
        ],
        'historical_period_mm' => ['historicalperiodmm', 'periodmm', 'eramm', 'ခေတ်ကာလမြန်မာ', 'ခေတ်ကာလ'],
        'discovery_period' => [
            'discoveryperiod', 'foundperiod', 'findperiod', 'founddate', 'discovery',
            'discoverydate', 'excavationperiod', 'တွေ့ရှိခဲ့သည့်ကာလ', 'တွေ့ရှိချိန်',
        ],
        'discovery_period_mm' => ['discoveryperiodmm', 'foundperiodmm', 'တွေ့ရှိကာလမြန်မာ', 'တွေ့ရှိကာလ', 'တွေ့ရှိကလ'],
        'origin' => [
            'origin', 'foundplace', 'foundat', 'place', 'provenance', 'source', 'locationfound',
            'တွေ့ရှိဒေသ', 'တွေ့ရှိသည့်နေရာ', 'တွေ့ရှိရာဒေသ',
            'ဒေသ', 'နေရာ', 'တွေ့ရှိသည့်ဒေသ',
        ],
        'length' => ['length', 'အလျား', 'အလျ'],
        'width' => ['width', 'အနံ'],
        'height' => ['height', 'အမြင့်'],
        'diameter' => ['diameter', 'dia', 'အချင်း', 'အချင်'],
        'weight' => ['weight', 'အလေးချိန်', 'အလေချိန်', 'အလေးချိန်ဂရမ်', 'အလေချိန်ဂရမ်'],
        'dimensions_combined' => ['dimensions', 'dimension', 'size', 'measurements', 'အတိုင်းအတာ', 'အရွယ်အစား'],
        'room' => [
            'room', 'roomname', 'gallery', 'galleryroom', 'location', 'အခန်း',
            'အခန်းအမည်', 'ပြခန်း', 'ပြခန်းအမည်',
        ],
        'note' => ['note', 'notes', 'remark', 'remarks', 'comment'],
        'note_mm' => ['notemm', 'မှတ်ချက်မြန်မာ', 'remarkmm', 'remarksmm', 'မှတ်ချက်'],
        'description' => ['description', 'desc', 'details', 'ဖော်ပြချက်', 'အကြောင်းအရာ'],
        'description_mm' => ['descriptionmm', 'descmm', 'ဖော်ပြချက်မြန်မာ', 'အကြောင်းအရာမြန်မာ'],
        'inventory_no' => ['inventoryno', 'inventorynumber', 'museumno', 'museumnumber', 'တိုက်ပိုင်အမှတ်', 'တိုက်ပိုင်အမှတ်စဉ်'],
        'serial_no' => ['serialno', 'serialnumber', 'no', 'စဉ်', 'စဥ်'],
        'photo' => ['photo', 'photos', 'image', 'images', 'picture', 'ဓာတ်ပုံ'],
    ];

    $aliases = [];
    foreach ($map as $field => $names) {
        foreach ($names as $name) {
            $normalized = import_normalize_header($name);
            if ($normalized !== '') {
                $aliases[$normalized] = $field;
            }
        }
    }

    return $aliases;
}

/**
 * @return list<string>
 */
function import_default_columns(): array
{
    return [
        'name', 'name_mm', 'category', 'historical_period', 'discovery_period',
        'origin', 'length', 'width', 'height', 'diameter', 'weight', 'room', 'note',
    ];
}

/**
 * System fields available for interactive column mapping (import target).
 * label_mm is shown to admin.
 * @return array<string, array{label_mm:string, label_en:string, required?:bool}>
 */
function import_system_fields(): array
{
    return [
        'name' => ['label_mm' => 'ပစ္စည်းအမည် (English/Primary)', 'label_en' => 'Name'],
        'name_mm' => ['label_mm' => 'ပစ္စည်းအမည် (မြန်မာ)', 'label_en' => 'Name (MM)', 'required' => true],
        'category_mm' => ['label_mm' => 'ပြုလုပ်ထားသည့် ပစ္စည်းအမျိုးအစား', 'label_en' => 'Category (MM)'],
        'category' => ['label_mm' => 'ပစ္စည်းအမျိုးအစား (English)', 'label_en' => 'Category'],
        'historical_period_mm' => ['label_mm' => 'ခေတ်ကာလ', 'label_en' => 'Historical period (MM)'],
        'historical_period' => ['label_mm' => 'ခေတ်ကာလ (English)', 'label_en' => 'Historical period'],
        'discovery_period_mm' => ['label_mm' => 'တွေ့ရှိကာလ', 'label_en' => 'Discovery period (MM)'],
        'discovery_period' => ['label_mm' => 'တွေ့ရှိကာလ (English)', 'label_en' => 'Discovery period'],
        'origin' => ['label_mm' => 'တွေ့ရှိဒေသ', 'label_en' => 'Origin / Found place'],
        'length_mm' => ['label_mm' => 'အလျား', 'label_en' => 'Length'],
        'width_mm' => ['label_mm' => 'အနံ', 'label_en' => 'Width'],
        'height_mm' => ['label_mm' => 'အမြင့်', 'label_en' => 'Height'],
        'diameter_mm' => ['label_mm' => 'အချင်း', 'label_en' => 'Diameter'],
        'weight_mm' => ['label_mm' => 'အလေးချိန်', 'label_en' => 'Weight'],
        'note_mm' => ['label_mm' => 'မှတ်ချက်', 'label_en' => 'Note (MM)'],
        'note' => ['label_mm' => 'မှတ်ချက် (English)', 'label_en' => 'Note'],
        'description_mm' => ['label_mm' => 'ဖော်ပြချက်', 'label_en' => 'Description (MM)'],
        'description' => ['label_mm' => 'ဖော်ပြချက် (English)', 'label_en' => 'Description'],
        'inventory_no' => ['label_mm' => 'တိုက်ပိုင်အမှတ်', 'label_en' => 'Inventory no.'],
        'room' => ['label_mm' => 'အခန်း', 'label_en' => 'Room'],
        '__ignore__' => ['label_mm' => '-- မထည့်ပါ (Ignore) --', 'label_en' => '-- Ignore --'],
    ];
}

function import_match_header(string $raw): ?string
{
    $aliases = import_header_aliases();
    $candidates = [$raw];
    $withoutParens = preg_replace('/[\(\[][^\)\]]*[\)\]]/u', ' ', $raw);
    if (is_string($withoutParens) && $withoutParens !== $raw) {
        $candidates[] = $withoutParens;
    }

    $units = ['စင်တီမီတာ', 'မီလီမီတာ', 'ကီလိုဂရမ်', 'မီတာ', 'ဂရမ်', 'kg', 'cm', 'mm', 'g', 'm'];

    foreach ($candidates as $candidate) {
        $normalized = import_normalize_header($candidate);
        if ($normalized === '') {
            continue;
        }
        if (isset($aliases[$normalized])) {
            return $aliases[$normalized];
        }

        foreach ($units as $unit) {
            $unitNormalized = import_normalize_header($unit);
            if ($unitNormalized === '' || !str_ends_with($normalized, $unitNormalized)) {
                continue;
            }
            $base = substr($normalized, 0, -strlen($unitNormalized));
            if (isset($aliases[$base])) {
                return $aliases[$base];
            }
        }
    }

    return null;
}

function import_record_is_empty(array $record): bool
{
    foreach ($record as $value) {
        if (is_string($value) && trim($value) !== '' && !import_is_blank_marker($value)) {
            return false;
        }
    }

    return true;
}

/**
 * Values such as "-" or "—" are spreadsheet placeholders for "no data" and must
 * be stored as empty/NULL rather than as literal dash text.
 */
function import_is_blank_marker(string $value): bool
{
    $value = trim($value);
    if ($value === '') {
        return false;
    }

    return in_array($value, [
        '-', '—', '–', '−', '﹣', '－', 'ー', '--',
        '_', '__', '___', '____',
    ], true);
}

/**
 * Derive a measurement unit from a header label such as "အတိုင်းအတာ (စင်တီ)"
 * or "Length (cm)". Returns a canonical unit token (cm/mm/m/kg/g) or null.
 */
function import_header_unit_hint(string $raw): ?string
{
    $raw = trim($raw);
    if ($raw === '') {
        return null;
    }

    // Myanmar unit words. Longer/more specific tokens are checked first so that
    // e.g. "စင်တီမီတာ" is not mistaken for "မီတာ".
    $myanmar = [
        'စင်တီမီတာ' => 'cm',
        'စင်တီ' => 'cm',
        'မီလီမီတာ' => 'mm',
        'မီလီ' => 'mm',
        'ကီလိုဂရမ်' => 'kg',
        'ကီလို' => 'kg',
        'ဂရမ်' => 'g',
        'မီတာ' => 'm',
    ];
    foreach ($myanmar as $needle => $unit) {
        if (mb_strpos($raw, $needle, 0, 'UTF-8') !== false) {
            return $unit;
        }
    }

    if (preg_match('/\b(centimet(?:er|re)s?|cm)\b/iu', $raw)) {
        return 'cm';
    }
    if (preg_match('/\b(millimet(?:er|re)s?|mm)\b/iu', $raw)) {
        return 'mm';
    }
    if (preg_match('/\b(kilograms?|kg)\b/iu', $raw)) {
        return 'kg';
    }
    if (preg_match('/\b(grams?|gr|g)\b/iu', $raw)) {
        return 'g';
    }
    if (preg_match('/\b(met(?:er|re)s?|m)\b/iu', $raw)) {
        return 'm';
    }

    return null;
}

function import_ascii_to_myanmar_digits(string $value): string
{
    return strtr($value, [
        '0' => '၀',
        '1' => '၁',
        '2' => '၂',
        '3' => '၃',
        '4' => '၄',
        '5' => '၅',
        '6' => '၆',
        '7' => '၇',
        '8' => '၈',
        '9' => '၉',
        '.' => '.',
        ',' => '.',
    ]);
}

/**
 * Append a unit to a bare measurement value (ASCII or Myanmar digits) when the
 * column header declared a default unit. Values that already carry text/units
 * are left untouched so nothing is lost.
 */
function import_apply_default_unit(string $value, string $unit): string
{
    $value = trim($value);
    if ($value === '' || $unit === '') {
        return $value;
    }

    if (!preg_match('/^[0-9၀-၉]+(?:[.,][0-9၀-၉]+)?$/u', $value)) {
        return $value;
    }

    $labels = [
        'cm' => 'စင်တီမီတာ',
        'mm' => 'မီလီမီတာ',
        'm' => 'မီတာ',
        'kg' => 'ကီလိုဂရမ်',
        'g' => 'ဂရမ်',
    ];
    $label = $labels[$unit] ?? $unit;

    return import_ascii_to_myanmar_digits($value) . ' ' . $label;
}

/**
 * Build the field / default-unit map for a header block starting at $start and
 * spanning $span rows (1 = single header row, 2 = stacked/merged header).
 *
 * @param list<list<string>> $clean
 * @return array{fields: array<int, ?string>, units: array<int, string>}
 */
function import_build_header_fields(array $clean, int $start, int $span = 1): array
{
    $maxCols = 0;
    for ($i = $start; $i < $start + $span && $i < count($clean); $i++) {
        $maxCols = max($maxCols, count($clean[$i]));
    }

    $fields = [];
    $units = [];
    $currentGroupUnit = null;
    $dimensionFields = ['length', 'width', 'height', 'diameter', 'weight'];

    for ($col = 0; $col < $maxCols; $col++) {
        $topText = trim((string)($clean[$start][$col] ?? ''));
        $bottomText = $span > 1 ? trim((string)($clean[$start + 1][$col] ?? '')) : '';

        $topField = import_match_header($topText);
        $bottomField = $span > 1 ? import_match_header($bottomText) : null;
        // Some sheets split a single label across the two header rows (e.g. a
        // group name plus a qualifier). Check the combined text as a fallback so
        // neither half of a merged header is ignored.
        $combinedField = ($span > 1 && $topField === null && $bottomField === null)
            ? import_match_header(trim($topText . ' ' . $bottomText))
            : null;

        $topUnit = import_header_unit_hint($topText);
        $bottomUnit = $span > 1 ? import_header_unit_hint($bottomText) : null;
        if ($topUnit === null && $bottomUnit === null && $span > 1) {
            $topUnit = import_header_unit_hint(trim($topText . ' ' . $bottomText));
        }

        // A non-empty top cell starts a new top-level header block. Merged cells
        // only keep their value in the first cell, so a blank top cell means the
        // column still belongs to the previous top-level group. A dimension group
        // header (e.g. "အတိုင်းအတာ (စင်တီ)") carries its unit to all following
        // sub-columns (length/width/height/diameter) until the next top-level
        // header starts; standalone columns such as "အလေးချိန်" (weight) must not
        // inherit that group unit.
        if ($topText !== '') {
            $currentGroupUnit = $topField === 'dimensions_combined' ? $topUnit : null;
        }

        // Prefer the more specific sub-header; fall back to the (possibly
        // vertically merged) top-level header.
        $field = $bottomField ?? $topField ?? $combinedField;
        $fields[$col] = $field;

            $unit = $bottomUnit;
            if ($unit === null && $field !== null && in_array($field, $dimensionFields, true)) {
                $unit = $topUnit ?? $currentGroupUnit;
            }
            if ($unit === null) {
                $unit = $topUnit;
            }
            // Fallback defaults for bare numeric values when the sheet omits unit labels.
            if (($unit === null || $unit === '') && $field !== null) {
                if (in_array($field, ['length', 'width', 'height', 'diameter'], true)) {
                    $unit = 'cm';
                } elseif ($field === 'weight') {
                    $unit = 'g';
                }
            }
            $units[$col] = $unit ?? '';
    }

    return ['fields' => $fields, 'units' => $units];
}

/**
 * @param list<string> $line
 */
function import_row_has_dimension_group(array $line): bool
{
    foreach ($line as $cell) {
        if (import_match_header((string)$cell) === 'dimensions_combined') {
            return true;
        }
    }

    return false;
}

/**
 * @param list<string> $line
 */
function import_row_dimension_subfield_count(array $line): int
{
    $count = 0;
    foreach ($line as $cell) {
        $field = import_match_header((string)$cell);
        if (in_array($field, ['length', 'width', 'height', 'diameter', 'weight'], true)) {
            $count++;
        }
    }

    return $count;
}

/**
 * Resolve the header layout (single row or two-row merged) for cleaned rows.
 *
 * @param list<list<string>> $clean
 * @return array{fields: array<int, ?string>, units: array<int, string>, dataStart: int, recognized: int}
 */
function import_detect_header_layout(array $clean): array
{
    $defaultFields = [];
    foreach (import_default_columns() as $index => $field) {
        $defaultFields[$index] = $field;
    }
    $default = ['fields' => $defaultFields, 'units' => [], 'dataStart' => 0, 'recognized' => 0];

    if ($clean === []) {
        return $default;
    }

    $scanLimit = min(6, count($clean));

    // Two-row merged header: the top row contains a dimension/group header and
    // the row beneath it splits that group into length/width/height/diameter.
    for ($r = 0; $r < $scanLimit - 1; $r++) {
        if (!import_row_has_dimension_group($clean[$r])) {
            continue;
        }
        if (import_row_dimension_subfield_count($clean[$r + 1]) < 2) {
            continue;
        }

        $built = import_build_header_fields($clean, $r, 2);
        return [
            'fields' => $built['fields'],
            'units' => $built['units'],
            'dataStart' => $r + 2,
            'recognized' => count(array_filter($built['fields'], static fn ($f) => $f !== null)),
        ];
    }

    // Single-row header: prefer the row with the most recognised headers
    // (requires at least two to skip title rows).
    $bestRowIdx = -1;
    $bestRecognized = 0;
    $bestBuilt = ['fields' => [], 'units' => []];
    for ($r = 0; $r < $scanLimit; $r++) {
        $built = import_build_header_fields($clean, $r, 1);
        $recognized = count(array_filter($built['fields'], static fn ($f) => $f !== null));
        if ($recognized >= 2 && $recognized > $bestRecognized) {
            $bestRecognized = $recognized;
            $bestRowIdx = $r;
            $bestBuilt = $built;
        }
    }

    if ($bestRowIdx === -1) {
        for ($r = 0; $r < $scanLimit; $r++) {
            $built = import_build_header_fields($clean, $r, 1);
            $recognized = count(array_filter($built['fields'], static fn ($f) => $f !== null));
            if ($recognized > $bestRecognized) {
                $bestRecognized = $recognized;
                $bestRowIdx = $r;
                $bestBuilt = $built;
            }
        }
    }

    if ($bestRecognized === 0) {
        return $default;
    }

    return [
        'fields' => $bestBuilt['fields'],
        'units' => $bestBuilt['units'],
        'dataStart' => $bestRowIdx + 1,
        'recognized' => $bestRecognized,
    ];
}

/**
 * Trim rows and drop fully empty ones, preserving their original index.
 *
 * @param list<list<string>> $rows
 * @return list<array{orig: int, line: list<string>}>
 */
function import_prepare_clean_rows(array $rows): array
{
    $clean = [];
    foreach ($rows as $origIdx => $row) {
        if (!is_array($row)) {
            continue;
        }
        $line = [];
        foreach ($row as $cell) {
            $line[] = import_sanitize_cell((string)$cell);
        }
        while ($line !== [] && end($line) === '') {
            array_pop($line);
        }
        if ($line === []) {
            continue;
        }
        $clean[] = ['orig' => (int)$origIdx, 'line' => $line];
    }

    return $clean;
}

/**
 * Build records from prepared clean rows using the resolved header layout.
 *
 * @param list<array{orig: int, line: list<string>}> $clean
 * @return array{layout: array, entries: list<array{orig: int, empty: bool, record: array<string, string>}>}
 */
function import_build_records_from_clean(array $clean, bool $forwardFill = true): array
{
    $layout = import_detect_header_layout(array_map(static fn (array $row): array => $row['line'], $clean));
    $fields = $layout['fields'];
    $units = $layout['units'];
    $dataStart = $layout['dataStart'];
    $dimensionFields = ['length', 'width', 'height', 'diameter', 'weight'];

    $entries = [];
    $lastValues = [];
    for ($i = $dataStart; $i < count($clean); $i++) {
        $line = $clean[$i]['line'];
        $record = [];
        $rowHasAny = false;
        foreach ($fields as $index => $field) {
            if ($field === null) {
                continue;
            }
            $raw = trim((string)($line[$index] ?? ''));
            $explicitBlank = import_is_blank_marker($raw);
            $value = $explicitBlank ? '' : $raw;
            if ($value !== '') {
                $rowHasAny = true;
            }
            // Forward-fill merged cells, but never resurrect a value for a cell
            // that explicitly contains "-"/"—" (that means "no data"). Dimension
            // and weight cells are intentionally not forward-filled: a blank
            // measurement means that measurement is missing for this exhibit.
            if ($value === '' && !$explicitBlank && $forwardFill
                && !in_array($field, $dimensionFields, true)
                && isset($lastValues[$field]) && $lastValues[$field] !== '') {
                $value = $lastValues[$field];
            }
            if ($value === '') {
                continue;
            }
            if (isset($units[$index]) && $units[$index] !== ''
                && in_array($field, $dimensionFields, true)) {
                $value = import_apply_default_unit($value, $units[$index]);
            }
            if (isset($record[$field]) && $record[$field] !== '') {
                $record[$field] .= ' ' . $value;
            } else {
                $record[$field] = $value;
            }
        }

        if (!empty($record['dimensions_combined'])) {
            $dimText = import_clean_float_artifacts(trim((string)$record['dimensions_combined']));
            $measures = import_combined_measure_fields($dimText);
            if ($measures !== []) {
                foreach ($measures as $mField => $mValue) {
                    // Never overwrite a value that came from its own dedicated column.
                    if (empty($record[$mField])) {
                        $record[$mField] = $mValue;
                    }
                }
                // Keep the full original text so nothing is lost (e.g. "(ထိပ်ဝ)" or extra notes).
                $existingNote = trim((string)($record['note'] ?? ''));
                if ($existingNote === '') {
                    $record['note'] = $dimText;
                } elseif (strpos($existingNote, $dimText) === false) {
                    $record['note'] = $existingNote . ' | ' . $dimText;
                }
            } else {
                // No labelled parts found; keep the full text intact.
                if (empty($record['length'])) {
                    $record['length'] = $dimText;
                }
            }
            unset($record['dimensions_combined']);
        }

        // Update last seen values only when the row had any actual content.
        if ($rowHasAny) {
            foreach ($record as $k => $v) {
                if (trim((string)$v) !== '' && !import_is_blank_marker((string)$v)) {
                    $lastValues[$k] = (string)$v;
                }
            }
        }

        // Measurements from these museum sheets are physical dimensions.
        // Store them only in *_mm fields with full Myanmar units; keep English
        // numeric columns empty to avoid duplicate/conflicting values.
        foreach (['length', 'width', 'height', 'diameter', 'weight'] as $dimField) {
            $mmKey = $dimField . '_mm';
            $raw = trim((string)($record[$mmKey] ?? $record[$dimField] ?? ''));
            if ($raw === '' || import_is_blank_marker($raw)) {
                unset($record[$dimField], $record[$mmKey]);
                continue;
            }

            $raw = import_clean_float_artifacts($raw);
            $defaultUnit = $dimField === 'weight' ? 'g' : 'cm';
            $raw = import_apply_default_unit($raw, $defaultUnit);
            $record[$mmKey] = import_ascii_to_myanmar_digits($raw);
            unset($record[$dimField]);
        }

        // Museum item names are in Myanmar; mirror to both fields so the row
        // is never dropped and displays consistently.
        $name = trim((string)($record['name'] ?? ''));
        $nameMm = trim((string)($record['name_mm'] ?? ''));
        if ($name !== '' && $nameMm === '') {
            $record['name_mm'] = $name;
        } elseif ($nameMm !== '' && $name === '') {
            $record['name'] = $nameMm;
        }
        if (!empty($record['name']) && !empty($record['name_mm']) && preg_match('/[\x{1000}-\x{109F}]/u', (string)$record['name'])) {
            // keep both aligned when source is Myanmar-only label
            $record['name_mm'] = (string)$record['name'];
        }

        // Preserve museum inventory number in extra_attributes.
        $inventoryNo = trim((string)($record['inventory_no'] ?? ''));
        if ($inventoryNo !== '' && !import_is_blank_marker($inventoryNo)) {
            $record['extra_attributes'] = ['တိုက်ပိုင်အမှတ်' => $inventoryNo];
        }
        unset($record['inventory_no'], $record['serial_no'], $record['photo']);

        $entries[] = [
            'orig' => $clean[$i]['orig'],
            'empty' => import_record_is_empty($record),
            'record' => $record,
        ];
    }

    return ['layout' => $layout, 'entries' => $entries];
}

/**
 * Remove floating-point noise such as 12.300000000000001 that spreadsheet
 * formulas can produce, while leaving ordinary numbers untouched.
 */
function import_clean_float_artifacts(string $value): string
{
    $value = trim($value);
    if ($value === '' || !preg_match('/[0-9]/', $value)) {
        return $value;
    }

    return (string)preg_replace_callback(
        '/(?<![\d.])(-?\d+)\.(\d{8,})(?![\d])/',
        static function (array $m): string {
            $decimals = $m[2];
            $looksLikeNoise = strlen($decimals) > 10
                || preg_match('/(?:0{6,}[1-9]|9{6,}\d)$/', $decimals) === 1;
            if (!$looksLikeNoise) {
                return $m[0];
            }
            $number = (float)($m[1] . '.' . $decimals);
            $formatted = rtrim(rtrim(number_format($number, 10, '.', ''), '0'), '.');
            return $formatted === '' || $formatted === '-' ? $m[0] : $formatted;
        },
        $value
    );
}

/**
 * Split a free-text dimensions field into individual labelled measurements.
 * Handles both Myanmar and English labels/digits, e.g.
 * "အမြင့် ၃၇.၈၊ အချင်း ၃၇.၆ (ထိပ်ဝ)၊ အလေးချိန် ၅၀၀ ဂရမ်".
 * Each value is kept separate so one field's numbers never bleed into another.
 *
 * @return array<string, string>
 */
function import_combined_measure_fields(string $text): array
{
    $text = trim($text);
    if ($text === '') {
        return [];
    }

    $labels = [
        'length' => 'length',
        'အလျား' => 'length',
        'width' => 'width',
        'အနံ' => 'width',
        'height' => 'height',
        'အမြင့်' => 'height',
        'diameter' => 'diameter',
        'dia' => 'diameter',
        'အချင်း' => 'diameter',
        'weight' => 'weight',
        'အလေးချိန်' => 'weight',
    ];

    // A label is only a boundary when it is followed (after optional colon/dash)
    // by a digit in either script. This avoids splitting on label words that may
    // appear inside prose notes.
    $pattern = '/(?:^|(?<=[\s,၊;|])|(?<=[0-9၀-၉]))'
        . '(အလျား|အနံ|အမြင့်|အချင်း|အလေးချိန်|length|width|height|diameter|dia|weight)'
        . '\s*[:：\-]?\s*(?=[0-9၀-၉])/iu';

    if (preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE) === false
        || $matches[0] === []) {
        return [];
    }

    $total = count($matches[0]);
    $textLength = strlen($text);
    $result = [];
    for ($i = 0; $i < $total; $i++) {
        $label = (string)$matches[1][$i][0];
        // Do not use import_normalize_header() here: it strips Myanmar combining
        // marks, which would turn "အမြင့်" into "အမင". Only lower-case English labels.
        $key = function_exists('mb_strtolower') ? mb_strtolower($label, 'UTF-8') : strtolower($label);
        $field = $labels[$key] ?? null;
        if ($field === null || isset($result[$field])) {
            continue;
        }

        $valueStart = (int)$matches[0][$i][1] + strlen((string)$matches[0][$i][0]);
        $valueEnd = ($i + 1 < $total) ? (int)$matches[0][$i + 1][1] : $textLength;
        if ($valueEnd <= $valueStart) {
            continue;
        }

        $raw = trim(substr($text, $valueStart, $valueEnd - $valueStart));
        // Only trim ASCII whitespace plus separators; using byte-based trim() with
        // multibyte Myanmar punctuation would corrupt the final character.
        $raw = (string)preg_replace('/^[\s,;|:：၊။]+|[\s,;|:：၊။]+$/u', '', $raw);
        if ($raw === '') {
            continue;
        }

        $result[$field] = import_clean_float_artifacts($raw);
    }

    return $result;
}

function import_normalize_measure(string $value, string $defaultUnit): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    $value = import_clean_float_artifacts($value);

    // Values written with Myanmar script (digits and/or units such as ဂရမ်,
    // စင်တီမီတာ, ကျပ်သား) are stored exactly as supplied so no digit or unit
    // is lost or converted to another script.
    if (import_has_myanmar($value)) {
        return $value;
    }

    $units = [
        'cm' => 'cm', 'centimeter' => 'cm', 'centimetre' => 'cm',
        'mm' => 'mm', 'millimeter' => 'mm', 'millimetre' => 'mm',
        'm' => 'm', 'meter' => 'm', 'metre' => 'm',
        'kg' => 'kg', 'kilogram' => 'kg',
        'g' => 'g', 'gram' => 'g',
        'စင်တီမီတာ' => 'စင်တီမီတာ', 'မီလီမီတာ' => 'မီလီမီတာ',
        'မီတာ' => 'မီတာ', 'ကီလိုဂရမ်' => 'ကီလိုဂရမ်', 'ဂရမ်' => 'ဂရမ်',
    ];

    if (!preg_match('/^([0-9]+(?:[.,][0-9]+)?)\s*(.*)$/u', $value, $matches)) {
        return $value;
    }

    $number = str_replace(',', '.', $matches[1]);
    $suffix = trim((string)($matches[2] ?? ''));
    $suffix = rtrim($suffix, " .။");

    if ($suffix === '') {
        return $number . ' ' . $defaultUnit;
    }

    $suffixKey = import_normalize_header($suffix);
    if (isset($units[$suffixKey])) {
        return $number . ' ' . $units[$suffixKey];
    }

    return $value;
}

/**
 * @param list<list<string>> $rows
 * @return list<array<string, string>>
 */
function import_rows_to_records(array $rows, bool $forwardFill = true): array
{
    $clean = import_prepare_clean_rows($rows);
    if ($clean === []) {
        return [];
    }

    $built = import_build_records_from_clean($clean, $forwardFill);
    $records = [];
    foreach ($built['entries'] as $entry) {
        if (!$entry['empty']) {
            $records[] = $entry['record'];
        }
    }

    return $records;
}

function import_load_xml(string $xml, string $label): DOMDocument
{
    $previous = libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    if (!$loaded) {
        throw new RuntimeException('Could not read ' . $label . ' XML.');
    }

    return $dom;
}

function import_zip_get_xml(ZipArchive $zip, string $name): ?DOMDocument
{
    $xml = $zip->getFromName($name);
    if ($xml === false || $xml === '') {
        // try without leading slash
        $alt = ltrim($name, '/');
        $xml = $zip->getFromName($alt);
    }
    if ($xml === false || $xml === '') {
        return null;
    }
    return import_load_xml($xml, $name);
}

/**
 * @return array<string, string> rId => target
 */
function import_read_rels(ZipArchive $zip, string $relsPath): array
{
    $dom = import_zip_get_xml($zip, $relsPath);
    $map = [];
    if (!$dom) return $map;
    $xpath = new DOMXPath($dom);
    $xpath->registerNamespace('r', 'http://schemas.openxmlformats.org/package/2006/relationships');
    foreach ($xpath->query('//r:Relationship') as $rel) {
        if (!$rel instanceof DOMElement) continue;
        $id = $rel->getAttribute('Id');
        $target = $rel->getAttribute('Target');
        $mode = $rel->getAttribute('TargetMode');
        if ($id !== '' && $target !== '' && strtolower($mode) !== 'external') {
            $map[$id] = $target;
        }
    }
    return $map;
}

function import_resolve_zip_path(string $baseDir, string $target): string
{
    $target = str_replace('\\', '/', $target);
    if (str_starts_with($target, '/')) {
        return ltrim($target, '/');
    }
    $baseDir = str_replace('\\', '/', $baseDir);
    $baseDir = rtrim($baseDir, '/');
    $parts = ($baseDir === '' ? [] : explode('/', $baseDir));
    foreach (explode('/', $target) as $seg) {
        if ($seg === '' || $seg === '.') continue;
        if ($seg === '..') { array_pop($parts); continue; }
        $parts[] = $seg;
    }
    return implode('/', $parts);
}

function import_media_extension(string $path, string $fallback = 'bin'): string
{
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $ext = preg_replace('/[^a-z0-9]/', '', $ext) ?? '';
    return $ext !== '' ? $ext : $fallback;
}

/**
 * Save extracted image bytes into uploads dir and return relative filename.
 */
function import_save_image_bytes(string $bytes, string $sourceName, string $uploadDir): ?string
{
    if ($bytes === '') return null;
    $ext = import_media_extension($sourceName, 'png');
    $allowed = ['jpg','jpeg','png','gif','webp','bmp','tif','tiff'];
    if (!in_array($ext, $allowed, true)) {
        // try detect from bytes
        $detected = 'png';
        if (str_starts_with($bytes, "ÿØÿ")) $detected = 'jpg';
        elseif (str_starts_with($bytes, "PNG")) $detected = 'png';
        elseif (str_starts_with($bytes, 'GIF8')) $detected = 'gif';
        elseif (str_starts_with($bytes, 'BM')) $detected = 'bmp';
        elseif (substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') $detected = 'webp';
        $ext = $detected;
    }
    $name = 'import_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0775, true);
    }
    $dest = rtrim($uploadDir, '/') . '/' . $name;
    if (@file_put_contents($dest, $bytes) === false) {
        return null;
    }
    @chmod($dest, 0644);
    return $name;
}

function import_column_index(string $reference): int
{
    if (!preg_match('/^([A-Za-z]+)/', $reference, $matches)) {
        return 0;
    }

    $letters = strtoupper($matches[1]);
    $index = 0;
    $length = strlen($letters);
    for ($i = 0; $i < $length; $i++) {
        $index = $index * 26 + (ord($letters[$i]) - 64);
    }

    return max(0, $index - 1);
}

/**
 * @return list<array<string, string>>
 */
function import_parse_csv(string $path): array
{
    $data = file_get_contents($path);
    if ($data === false) {
        throw new RuntimeException('Could not read the CSV file.');
    }

    if (str_starts_with($data, "\xEF\xBB\xBF")) {
        $data = substr($data, 3);
    }

    if (!preg_match('//u', $data)) {
        if (function_exists('mb_convert_encoding')) {
            $data = mb_convert_encoding($data, 'UTF-8', 'Windows-1252');
        } elseif (function_exists('iconv')) {
            $data = (string)iconv('Windows-1252', 'UTF-8//IGNORE', $data);
        }
    }

    $sampleLine = '';
    foreach (preg_split('/\r\n|\n|\r/', $data) ?: [] as $line) {
        if (trim($line) !== '') {
            $sampleLine = $line;
            break;
        }
    }

    $delimiter = ',';
    $best = -1;
    foreach ([',', ';', "\t"] as $candidate) {
        $count = substr_count($sampleLine, $candidate);
        if ($count > $best) {
            $best = $count;
            $delimiter = $candidate;
        }
    }

    $handle = fopen('php://temp', 'r+');
    if ($handle === false) {
        throw new RuntimeException('Could not open the CSV file.');
    }
    fwrite($handle, $data);
    rewind($handle);

    $rows = [];
    while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
        $rows[] = array_map(static fn ($value): string => trim((string)$value), $row);
    }
    fclose($handle);

    return import_rows_to_records($rows);
}

/**
 * Detect the last header row index in rows (supports stacked two-row headers).
 * Returns the original row index of the final header row, or -1 if none.
 * @param list<list<string>> $rows
 */
function import_detect_header_row_index(array $rows): int
{
    $clean = import_prepare_clean_rows($rows);
    if ($clean === []) {
        return -1;
    }

    $layout = import_detect_header_layout(array_map(static fn (array $row): array => $row['line'], $clean));
    if (($layout['recognized'] ?? 0) <= 0) {
        return -1;
    }

    $lastHeaderPos = max(0, (int)$layout['dataStart'] - 1);
    return $clean[$lastHeaderPos]['orig'] ?? -1;
}

/**
 * Given original rows, return the record index for a target original row index,
 * or null if it doesn't produce a record. Shared logic with import_rows_to_records().
 * @param list<list<string>> $rows
 */
function import_rows_record_index_for_row(array $rows, int $headerRowIdx, int $targetRowIdx): ?int
{
    $clean = import_prepare_clean_rows($rows);
    if ($clean === []) {
        return null;
    }

    $built = import_build_records_from_clean($clean, true);
    $recordIndex = -1;
    foreach ($built['entries'] as $entry) {
        if (!$entry['empty']) {
            $recordIndex++;
            if ($entry['orig'] === $targetRowIdx) {
                return $recordIndex;
            }
        } elseif ($entry['orig'] === $targetRowIdx) {
            return null;
        }
    }

    return null;
}

/**
 * Extract embedded images from an xlsx sheet, mapped by 0-based sheet row index.
 * @return array<int,list<array{bytes:string,name:string}>>
 */
function import_xlsx_extract_row_images(ZipArchive $zip, string $sheetPath): array
{
    $result = [];
    $sheetName = basename($sheetPath); // e.g. sheet1.xml
    // find drawing relationship from sheet rels
    $relsPath = 'xl/worksheets/_rels/' . $sheetName . '.rels';
    $rels = import_read_rels($zip, $relsPath);
    if ($rels === []) return $result;

    $drawingTargets = [];
    foreach ($rels as $rId => $target) {
        if (str_contains($target, 'drawing')) {
            $drawingTargets[] = import_resolve_zip_path('xl/worksheets', $target);
        }
    }
    if ($drawingTargets === []) return $result;

    $drawingNs = 'http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing';
    $aNs = 'http://schemas.openxmlformats.org/drawingml/2006/main';
    $rNs = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $pkgRelNs = 'http://schemas.openxmlformats.org/package/2006/relationships';

    foreach ($drawingTargets as $drawingPath) {
        $drawingDom = import_zip_get_xml($zip, $drawingPath);
        if (!$drawingDom) continue;

        // drawing rels
        $drawingName = basename($drawingPath);
        $drawingDir = dirname($drawingPath);
        $drawingRelsPath = $drawingDir . '/_rels/' . $drawingName . '.rels';
        $drawingRels = import_read_rels($zip, $drawingRelsPath);

        $dxpath = new DOMXPath($drawingDom);
        $dxpath->registerNamespace('xdr', $drawingNs);
        $dxpath->registerNamespace('a', $aNs);
        $dxpath->registerNamespace('r', $rNs);

        // handle oneCellAnchor and twoCellAnchor
        foreach (['//xdr:oneCellAnchor', '//xdr:twoCellAnchor'] as $q) {
            foreach ($dxpath->query($q) as $anchor) {
                if (!$anchor instanceof DOMElement) continue;
                $from = $dxpath->query('xdr:from', $anchor)->item(0);
                if (!$from instanceof DOMElement) continue;
                $rowNode = $dxpath->query('xdr:row', $from)->item(0);
                $rowIdx = $rowNode ? (int)trim($rowNode->textContent) : -1; // 0-based
                if ($rowIdx < 0) continue;

                // find blip embed rId
                $blip = $dxpath->query('.//a:blip', $anchor)->item(0);
                if (!$blip instanceof DOMElement) continue;
                $embed = $blip->getAttributeNS($rNs, 'embed');
                if ($embed === '') $embed = $blip->getAttribute('r:embed');
                if ($embed === '' || !isset($drawingRels[$embed])) continue;

                $target = $drawingRels[$embed];
                $mediaPath = import_resolve_zip_path($drawingDir, $target);
                $bytes = $zip->getFromName($mediaPath);
                if ($bytes === false || $bytes === '') {
                    // try common alternate
                    $bytes = $zip->getFromName(ltrim($target, '/'));
                }
                if ($bytes === false || $bytes === '') continue;

                if (!isset($result[$rowIdx])) $result[$rowIdx] = [];
                $result[$rowIdx][] = ['bytes' => $bytes, 'name' => basename($mediaPath)];
            }
        }
    }
    return $result;
}

/**
 * @return array{0:list<array<string,string>>,1:array<int,list<array{bytes:string,name:string}>>}
 * returns [records, imagesByRowIndex] where row index matches records index
 */
function import_parse_xlsx_with_images(string $path): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('ZIP support is not available on this server.');
    }

    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('Could not open the Excel file.');
    }

    try {
        $mainNs = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $relNs = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $packageRelNs = 'http://schemas.openxmlformats.org/package/2006/relationships';
        $sheetPath = 'xl/worksheets/sheet1.xml';

        $workbookXml = $zip->getFromName('xl/workbook.xml');
        if ($workbookXml !== false) {
            $workbook = import_load_xml($workbookXml, 'workbook');
            $xpath = new DOMXPath($workbook);
            $xpath->registerNamespace('m', $mainNs);
            $xpath->registerNamespace('r', $relNs);
            $sheet = $xpath->query('//m:sheets/m:sheet')->item(0);
            if ($sheet instanceof DOMElement) {
                $relationshipId = $sheet->getAttributeNS($relNs, 'id');
                if ($relationshipId !== '') {
                    $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
                    if ($relsXml !== false) {
                        $rels = import_load_xml($relsXml, 'workbook relationships');
                        $relXpath = new DOMXPath($rels);
                        $relXpath->registerNamespace('r', $packageRelNs);
                        foreach ($relXpath->query('//r:Relationship') as $relationship) {
                            if (!$relationship instanceof DOMElement || $relationship->getAttribute('Id') !== $relationshipId) {
                                continue;
                            }
                            $target = ltrim($relationship->getAttribute('Target'), '/');
                            if ($target === '') {
                                break;
                            }
                            $sheetPath = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                            break;
                        }
                    }
                }
            }
        }

        $sheetXml = $zip->getFromName($sheetPath);
        if ($sheetXml === false) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string)$zip->getNameIndex($i);
                if (preg_match('#^xl/worksheets/[^/]+\.xml$#', $name)) {
                    $sheetXml = $zip->getFromName($name);
                    break;
                }
            }
        }
        if ($sheetXml === false) {
            throw new RuntimeException('The Excel file has no worksheet.');
        }

        $sharedStrings = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false) {
            $shared = import_load_xml($sharedXml, 'shared strings');
            $sharedXpath = new DOMXPath($shared);
            $sharedXpath->registerNamespace('m', $mainNs);
            foreach ($sharedXpath->query('//m:si') as $item) {
                $sharedStrings[] = $item->textContent;
            }
        }

        $sheetDom = import_load_xml($sheetXml, 'worksheet');
        $sheetXpath = new DOMXPath($sheetDom);
        $sheetXpath->registerNamespace('m', $mainNs);

        $rows = [];
        $rowNumbers = []; // parallel array: actual sheet row number (1-based)
        foreach ($sheetXpath->query('//m:sheetData/m:row') as $rowElement) {
            if (!$rowElement instanceof DOMElement) {
                continue;
            }
            $sheetRowNum = (int)$rowElement->getAttribute('r');
            $cells = [];
            foreach ($sheetXpath->query('m:c', $rowElement) as $cell) {
                if (!$cell instanceof DOMElement) {
                    continue;
                }
                $type = $cell->getAttribute('t');
                $value = '';
                if ($type === 'inlineStr') {
                    $inline = $sheetXpath->query('m:is', $cell)->item(0);
                    if ($inline !== null) {
                        $value = $inline->textContent;
                    }
                } else {
                    $raw = $sheetXpath->query('m:v', $cell)->item(0);
                    if ($raw !== null) {
                        $value = $raw->textContent;
                        if ($type === 's') {
                            $value = $sharedStrings[(int)$value] ?? '';
                        } elseif ($type === '' || $type === 'n') {
                            // Numeric/formula cells may carry floating-point noise.
                            $value = import_clean_float_artifacts($value);
                        }
                    }
                }
                $cells[import_column_index($cell->getAttribute('r'))] = import_sanitize_cell((string)$value);
            }

            if ($cells === []) {
                $rows[] = [];
                $rowNumbers[] = $sheetRowNum;
                continue;
            }

            $maxIndex = max(array_keys($cells));
            $line = array_fill(0, $maxIndex + 1, '');
            foreach ($cells as $index => $value) {
                $line[$index] = $value;
            }
            $rows[] = $line;
            $rowNumbers[] = $sheetRowNum;
        }

        // Build map of sheet row number (0-based in drawing) -> extracted image bytes
        $rowImages = import_xlsx_extract_row_images($zip, $sheetPath);

        $imagesByRecord = [];
        $cleanRows = import_prepare_clean_rows($rows);
        $built = import_build_records_from_clean($cleanRows, true);
        $records = [];
        $recordIndex = -1;
        $sheetRowToRecord = [];
        foreach ($built['entries'] as $entry) {
            $origIdx = $entry['orig'];
            $sheetRowNum = $rowNumbers[$origIdx] ?? 0;
            $sheetRowZero = $sheetRowNum > 0 ? $sheetRowNum - 1 : $origIdx;

            if (!$entry['empty']) {
                $recordIndex++;
                $records[] = $entry['record'];
                $sheetRowToRecord[$sheetRowZero] = $recordIndex;
                if (isset($rowImages[$sheetRowZero])) {
                    if (!isset($imagesByRecord[$recordIndex])) {
                        $imagesByRecord[$recordIndex] = [];
                    }
                    foreach ($rowImages[$sheetRowZero] as $img) {
                        $imagesByRecord[$recordIndex][] = $img;
                    }
                    unset($rowImages[$sheetRowZero]);
                }
            } elseif ($recordIndex >= 0) {
                // Row produced no record but may still anchor an image; map it to
                // the most recent record so the nearest-match pass below works.
                $sheetRowToRecord[$sheetRowZero] = $recordIndex;
            }
        }

        // Images anchored to rows that were filtered out entirely (image-only
        // rows) are attached to the nearest record by sheet row number.
        if ($rowImages !== [] && $recordIndex >= 0) {
            foreach ($rowImages as $imgRowZero => $imgs) {
                $bestRec = null;
                $bestDist = PHP_INT_MAX;
                foreach ($sheetRowToRecord as $srz => $ridx) {
                    $dist = abs((int)$srz - (int)$imgRowZero);
                    if ($dist < $bestDist) {
                        $bestDist = $dist;
                        $bestRec = $ridx;
                    }
                }
                if ($bestRec === null) {
                    $bestRec = $recordIndex;
                }
                if (!isset($imagesByRecord[$bestRec])) {
                    $imagesByRecord[$bestRec] = [];
                }
                foreach ($imgs as $img) {
                    $imagesByRecord[$bestRec][] = $img;
                }
            }
        }

        return [$records, $imagesByRecord];
    } finally {
        $zip->close();
    }
}

/**
 * @return list<array<string, string>>
 */
function import_parse_xlsx(string $path): array
{
    [$records] = import_parse_xlsx_with_images($path);
    return $records;
}

/**
 * @return array{0:list<array<string,string>>,1:array<int,list<array{bytes:string,name:string}>>}
 */
function import_parse_docx_with_images(string $path): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('ZIP support is not available on this server.');
    }

    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('Could not open the Word file.');
    }

    try {
        $documentXml = $zip->getFromName('word/document.xml');
        if ($documentXml === false) {
            throw new RuntimeException('The Word file has no document.');
        }

        $wordNs = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $rNs = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $aNs = 'http://schemas.openxmlformats.org/drawingml/2006/main';
        $wpNs = 'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing';
        $picNs = 'http://schemas.openxmlformats.org/drawingml/2006/picture';

        $document = import_load_xml($documentXml, 'Word document');
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('w', $wordNs);
        $xpath->registerNamespace('r', $rNs);
        $xpath->registerNamespace('a', $aNs);
        $xpath->registerNamespace('wp', $wpNs);
        $xpath->registerNamespace('pic', $picNs);

        $docRels = import_read_rels($zip, 'word/_rels/document.xml.rels');

        $extractImagesFromNode = function (DOMElement $node) use ($xpath, $rNs, $docRels, $zip): array {
            $images = [];
            foreach ($xpath->query('.//a:blip', $node) as $blip) {
                if (!$blip instanceof DOMElement) continue;
                $embed = $blip->getAttributeNS($rNs, 'embed');
                if ($embed === '') $embed = $blip->getAttribute('r:embed');
                if ($embed === '' || !isset($docRels[$embed])) continue;
                $target = $docRels[$embed];
                $mediaPath = import_resolve_zip_path('word', $target);
                $bytes = $zip->getFromName($mediaPath);
                if ($bytes === false || $bytes === '') $bytes = $zip->getFromName(ltrim($target, '/'));
                if ($bytes === false || $bytes === '') continue;
                $images[] = ['bytes' => $bytes, 'name' => basename($mediaPath)];
            }
            return $images;
        };

        $records = [];
        $imagesByRecord = [];
        $recordOffset = 0;

        foreach ($xpath->query('//w:tbl') as $table) {
            if (!$table instanceof DOMElement) {
                continue;
            }
            $tableRows = [];
            $tableRowImages = []; // per raw table row index
            $rawIdx = 0;
            foreach ($xpath->query('w:tr', $table) as $row) {
                if (!$row instanceof DOMElement) {
                    continue;
                }
                $cells = [];
                $rowImages = [];
                foreach ($xpath->query('w:tc', $row) as $cell) {
                    if (!$cell instanceof DOMElement) {
                        continue;
                    }
                    $text = '';
                    foreach ($xpath->query('.//w:t', $cell) as $textNode) {
                        $text .= $textNode->textContent;
                    }
                    $cells[] = trim($text);
                    foreach ($extractImagesFromNode($cell) as $img) {
                        $rowImages[] = $img;
                    }
                }
                $tableRows[] = $cells;
                $tableRowImages[$rawIdx] = $rowImages;
                $rawIdx++;
            }

            // Build records with the shared header-layout logic (supports
            // stacked/merged two-row headers) and attach row images.
            $cleanTableRows = import_prepare_clean_rows($tableRows);
            $builtTable = import_build_records_from_clean($cleanTableRows, true);
            $parsed = [];
            $recIdx = -1;
            foreach ($builtTable['entries'] as $entry) {
                if ($entry['empty']) {
                    continue;
                }
                $recIdx++;
                $parsed[] = $entry['record'];
                $origIdx = $entry['orig'];
                if (!empty($tableRowImages[$origIdx])) {
                    $globalIdx = $recordOffset + $recIdx;
                    if (!isset($imagesByRecord[$globalIdx])) $imagesByRecord[$globalIdx] = [];
                    foreach ($tableRowImages[$origIdx] as $img) $imagesByRecord[$globalIdx][] = $img;
                }
            }
            if ($parsed !== []) {
                $records = array_merge($records, $parsed);
                $recordOffset = count($records);
            }
        }

        // Paragraph-based records (key: value blocks)
        $paragraphs = [];
        foreach ($xpath->query('//w:body/w:p') as $paragraph) {
            if (!$paragraph instanceof DOMElement) {
                continue;
            }
            $text = '';
            foreach ($xpath->query('.//w:t', $paragraph) as $textNode) {
                $text .= $textNode->textContent;
            }
            $paragraphs[] = ['text' => trim($text), 'node' => $paragraph];
        }

        $groups = [];
        $current = [];
        $currentImages = [];
        foreach ($paragraphs as $p) {
            $text = $p['text'];
            if ($text === '') {
                // also collect images from empty paragraphs into current group
                $imgs = $extractImagesFromNode($p['node']);
                if ($imgs !== []) {
                    foreach ($imgs as $img) $currentImages[] = $img;
                }
                if ($current !== [] || $currentImages !== []) {
                    $groups[] = ['lines' => $current, 'images' => $currentImages];
                    $current = [];
                    $currentImages = [];
                }
                continue;
            }
            $current[] = $text;
            foreach ($extractImagesFromNode($p['node']) as $img) $currentImages[] = $img;
        }
        if ($current !== [] || $currentImages !== []) {
            $groups[] = ['lines' => $current, 'images' => $currentImages];
        }

        foreach ($groups as $group) {
            $record = [];
            foreach ($group['lines'] as $line) {
                if (!preg_match('/^\s*([^:：]{1,120}?)\s*[:：]\s*(.+)$/u', $line, $matches)) {
                    continue;
                }
                $field = import_match_header($matches[1]);
                if ($field === null || trim($matches[2]) === '') {
                    continue;
                }
                $record[$field] = trim($matches[2]);
            }
            if (!import_record_is_empty($record)) {
                if (!empty($group['images'])) {
                    $imagesByRecord[count($records)] = $group['images'];
                }
                $records[] = $record;
            }
        }

        return [$records, $imagesByRecord];
    } finally {
        $zip->close();
    }
}

/**
 * @return list<array<string, string>>
 */
function import_parse_docx(string $path): array
{
    [$records] = import_parse_docx_with_images($path);
    return $records;
}

/**
 * @return list<array<string, string>>
 */
function import_parse_file(string $path, string $originalName): array
{
    $result = import_parse_file_with_images($path, $originalName);
    return $result['records'];
}

/**
 * Parse a file and also return extracted embedded images per record.
 * @return array{records:list<array<string,string>>,images:array<int,list<array{bytes:string,name:string}>>}
 */
function import_parse_file_with_images(string $path, string $originalName): array
{
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    $imagesByRecord = [];
    if ($extension === 'csv') {
        $records = import_parse_csv($path);
    } elseif ($extension === 'xlsx') {
        [$records, $imagesByRecord] = import_parse_xlsx_with_images($path);
    } elseif ($extension === 'docx') {
        [$records, $imagesByRecord] = import_parse_docx_with_images($path);
    } else {
        throw new RuntimeException('Unsupported file type. Use .csv, .xlsx or .docx.');
    }

    // Treat spreadsheet placeholders ("-", "—") as empty so they are never stored.
    foreach ($records as &$record) {
        foreach ($record as $field => $value) {
            if (is_string($value) && import_is_blank_marker($value)) {
                unset($record[$field]);
            }
        }
    }
    unset($record);

    $records = import_move_myanmar_to_mm($records);

    foreach ($records as &$record) {
        // Preserve measurement values exactly as imported (with Myanmar units).
        // Do not force them into English numeric columns.
        foreach (['length', 'width', 'height', 'diameter', 'weight', 'length_mm', 'width_mm', 'height_mm', 'diameter_mm', 'weight_mm'] as $field) {
            if (isset($record[$field]) && trim((string)$record[$field]) !== '') {
                $record[$field] = import_clean_float_artifacts(trim((string)$record[$field]));
            }
        }

        // Merge _dimensions_full into note if present (safety net)
        if (!empty($record['_dimensions_full'])) {
            $full = trim((string)$record['_dimensions_full']);
            $note = trim((string)($record['note'] ?? ''));
            if ($note === '') $record['note'] = $full;
            elseif (strpos($note, $full) === false) $record['note'] = $note . ' | ' . $full;
            unset($record['_dimensions_full']);
        }
    }
    unset($record);

    return ['records' => $records, 'images' => $imagesByRecord];
}

function import_should_keep_original_measure(string $original, string $normalized): bool
{
    // If original has extra content like parentheses, multiple parts, or Myanmar words beyond a simple unit, keep it.
    if ($original === $normalized) return false;
    // If original contains parens or slashes or multiple tokens beyond "number unit", preserve.
    if (preg_match('/[()\/၊]/u', $original)) return true;
    // If original contains Myanmar letters mixed with the measurement in a complex way, keep.
    // But allow simple "၃၇.၈ စင်တီမီတာ" which normalizes fine.
    // Count non-number, non-unit, non-space, non-dot chars
    $stripped = preg_replace('/[0-9.,\s]/u', '', $original);
    $stripped = preg_replace('/(စင်တီမီတာ|မီလီမီတာ|မီတာ|ကီလိုဂရမ်|ဂရမ်|cm|mm|kg|g|m)/iu', '', (string)$stripped);
    $stripped = trim((string)$stripped);
    if ($stripped !== '') return true; // has extra chars like (ထိပ်ဝ)
    return false;
}

/**
 * Move values that contain Myanmar script out of the English fields and into
 * their matching *_mm column so Myanmar text never lands in an English column.
 *
 * @param list<array<string, string>> $records
 * @return list<array<string, string>>
 */
function import_move_myanmar_to_mm(array $records): array
{
    // Measurement fields (length/width/height/diameter/weight) are intentionally
    // excluded: their free-text values may legitimately contain Myanmar digits or
    // units (e.g. "၅၀၀ ဂရမ်", "၃၇.၈ စင်တီမီတာ") and must be stored exactly in the
    // column they were imported from, not relocated to the *_mm column.
    $fields = [
        'name', 'description', 'category', 'historical_period', 'discovery_period', 'note',
    ];

    foreach ($records as &$record) {
        foreach ($fields as $field) {
            if (!isset($record[$field])) {
                continue;
            }
            $value = trim((string)$record[$field]);
            if ($value === '' || !import_has_myanmar($value)) {
                continue;
            }

            $mmField = $field . '_mm';
            $existing = trim((string)($record[$mmField] ?? ''));
            if ($existing === '') {
                $record[$mmField] = $value;
            } elseif ($existing !== $value && strpos($existing, $value) === false) {
                $record[$mmField] = $existing . ' ' . $value;
            }

            // For name, keep a copy in name as well if name_mm was empty? No.
            // import_records falls back to name_mm when name is empty, so safe to unset.
            // But keep name if there is also non-Myanmar content mixed (rare).
            $withoutMyanmar = preg_replace('/[\x{1000}-\x{109F}\x{A9E0}-\x{A9FF}\x{AA60}-\x{AA7F}\s\p{P}]+/u', '', $value);
            $withoutMyanmar = trim((string)$withoutMyanmar);
            if ($withoutMyanmar === '') {
                unset($record[$field]);
            } else {
                // Mixed content: keep original in English field too (best-effort), but ensure _mm has it.
                $record[$field] = $value;
            }
        }
    }
    unset($record);

    return $records;
}

function import_has_myanmar(string $value): bool
{
    return (bool)preg_match('/[\x{1000}-\x{109F}\x{A9E0}-\x{A9FF}\x{AA60}-\x{AA7F}]/u', $value);
}

/**
 * Read raw rows from an uploaded file (no header mapping) for preview/mapping UI.
 * @return list<list<string>>
 */
function import_read_raw_rows(string $path, string $originalName): array
{
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if ($extension === 'csv') {
        return import_read_csv_rows($path);
    }
    if ($extension === 'xlsx') {
        return import_read_xlsx_rows($path);
    }
    if ($extension === 'docx') {
        return import_read_docx_rows($path);
    }
    throw new RuntimeException('Unsupported file type. Use .csv, .xlsx or .docx.');
}

/** @return list<list<string>> */
function import_read_csv_rows(string $path): array
{
    $data = file_get_contents($path);
    if ($data === false) {
        throw new RuntimeException('Could not read the CSV file.');
    }
    if (str_starts_with($data, "\xEF\xBB\xBF")) {
        $data = substr($data, 3);
    }
    if (!preg_match('//u', $data)) {
        if (function_exists('mb_convert_encoding')) {
            $data = mb_convert_encoding($data, 'UTF-8', 'Windows-1252');
        } elseif (function_exists('iconv')) {
            $data = (string)iconv('Windows-1252', 'UTF-8//IGNORE', $data);
        }
    }
    $sampleLine = '';
    foreach (preg_split('/\r\n|\n|\r/', $data) ?: [] as $line) {
        if (trim($line) !== '') { $sampleLine = $line; break; }
    }
    $delimiter = ',';
    $best = -1;
    foreach ([',', ';', "\t"] as $candidate) {
        $count = substr_count($sampleLine, $candidate);
        if ($count > $best) { $best = $count; $delimiter = $candidate; }
    }
    $handle = fopen('php://temp', 'r+');
    if ($handle === false) throw new RuntimeException('Could not open the CSV file.');
    fwrite($handle, $data);
    rewind($handle);
    $rows = [];
    while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
        $rows[] = array_map(static fn ($v): string => import_sanitize_cell((string)$v), $row);
    }
    fclose($handle);
    return $rows;
}

/** @return list<list<string>> */
function import_read_xlsx_rows(string $path): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('ZIP support is not available on this server.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('Could not open the Excel file.');
    }
    try {
        $mainNs = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $relNs = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $packageRelNs = 'http://schemas.openxmlformats.org/package/2006/relationships';
        $sheetPath = 'xl/worksheets/sheet1.xml';
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        if ($workbookXml !== false) {
            $workbook = import_load_xml($workbookXml, 'workbook');
            $xpath = new DOMXPath($workbook);
            $xpath->registerNamespace('m', $mainNs);
            $xpath->registerNamespace('r', $relNs);
            $sheet = $xpath->query('//m:sheets/m:sheet')->item(0);
            if ($sheet instanceof DOMElement) {
                $relationshipId = $sheet->getAttributeNS($relNs, 'id');
                if ($relationshipId !== '') {
                    $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
                    if ($relsXml !== false) {
                        $rels = import_load_xml($relsXml, 'workbook relationships');
                        $relXpath = new DOMXPath($rels);
                        $relXpath->registerNamespace('r', $packageRelNs);
                        foreach ($relXpath->query('//r:Relationship') as $relationship) {
                            if (!$relationship instanceof DOMElement || $relationship->getAttribute('Id') !== $relationshipId) continue;
                            $target = ltrim($relationship->getAttribute('Target'), '/');
                            if ($target === '') break;
                            $sheetPath = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                            break;
                        }
                    }
                }
            }
        }
        $sheetXml = $zip->getFromName($sheetPath);
        if ($sheetXml === false) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string)$zip->getNameIndex($i);
                if (preg_match('#^xl/worksheets/[^/]+\.xml$#', $name)) { $sheetXml = $zip->getFromName($name); break; }
            }
        }
        if ($sheetXml === false) throw new RuntimeException('The Excel file has no worksheet.');
        $sharedStrings = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false) {
            $shared = import_load_xml($sharedXml, 'shared strings');
            $sharedXpath = new DOMXPath($shared);
            $sharedXpath->registerNamespace('m', $mainNs);
            foreach ($sharedXpath->query('//m:si') as $item) { $sharedStrings[] = $item->textContent; }
        }
        $sheetDom = import_load_xml($sheetXml, 'worksheet');
        $sheetXpath = new DOMXPath($sheetDom);
        $sheetXpath->registerNamespace('m', $mainNs);
        $rows = [];
        foreach ($sheetXpath->query('//m:sheetData/m:row') as $rowElement) {
            if (!$rowElement instanceof DOMElement) continue;
            $cells = [];
            foreach ($sheetXpath->query('m:c', $rowElement) as $cell) {
                if (!$cell instanceof DOMElement) continue;
                $type = $cell->getAttribute('t');
                $value = '';
                if ($type === 'inlineStr') {
                    $inline = $sheetXpath->query('m:is', $cell)->item(0);
                    if ($inline !== null) $value = $inline->textContent;
                } else {
                    $raw = $sheetXpath->query('m:v', $cell)->item(0);
                    if ($raw !== null) {
                        $value = $raw->textContent;
                        if ($type === 's') $value = $sharedStrings[(int)$value] ?? '';
                        elseif ($type === '' || $type === 'n') $value = import_clean_float_artifacts($value);
                    }
                }
                $cells[import_column_index($cell->getAttribute('r'))] = import_sanitize_cell((string)$value);
            }
            if ($cells === []) { $rows[] = []; continue; }
            $maxIndex = max(array_keys($cells));
            $line = array_fill(0, $maxIndex + 1, '');
            foreach ($cells as $index => $value) $line[$index] = $value;
            $rows[] = $line;
        }
        return $rows;
    } finally {
        $zip->close();
    }
}

/** @return list<list<string>> */
function import_read_docx_rows(string $path): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('ZIP support is not available on this server.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException('Could not open the Word file.');
    try {
        $documentXml = $zip->getFromName('word/document.xml');
        if ($documentXml === false) throw new RuntimeException('The Word file has no document.');
        $wordNs = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $document = import_load_xml($documentXml, 'Word document');
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('w', $wordNs);
        $rows = [];
        foreach ($xpath->query('//w:tbl') as $table) {
            if (!$table instanceof DOMElement) continue;
            foreach ($xpath->query('w:tr', $table) as $row) {
                if (!$row instanceof DOMElement) continue;
                $cells = [];
                foreach ($xpath->query('w:tc', $row) as $cell) {
                    if (!$cell instanceof DOMElement) continue;
                    $text = '';
                    foreach ($xpath->query('.//w:t', $cell) as $textNode) $text .= $textNode->textContent;
                    $cells[] = import_sanitize_cell($text);
                }
                $rows[] = $cells;
            }
            if ($rows !== []) break; // first table is the data table
        }
        if ($rows === []) {
            // fallback: paragraphs as single column
            foreach ($xpath->query('//w:body/w:p') as $p) {
                if (!$p instanceof DOMElement) continue;
                $text = '';
                foreach ($xpath->query('.//w:t', $p) as $tn) $text .= $tn->textContent;
                $text = import_sanitize_cell($text);
                if ($text !== '') $rows[] = [$text];
            }
        }
        return $rows;
    } finally { $zip->close(); }
}

/**
 * Build a preview structure for the mapping UI.
 * @param list<list<string>> $rows
 * @return array{headers:list<string>, header_row_index:int, data_start:int, sample_rows:list<list<string>>, total_data_rows:int, suggested_map:array<int,string>}
 */
function import_preview_from_rows(array $rows): array
{
    $clean = import_prepare_clean_rows($rows);
    if ($clean === []) {
        throw new RuntimeException('The uploaded file is empty or has no readable rows.');
    }
    $layout = import_detect_header_layout(array_map(static fn(array $r): array => $r['line'], $clean));
    $headerPos = max(0, (int)$layout['dataStart'] - 1);
    $headerLine = $clean[$headerPos]['line'] ?? [];
    // If detection fell back to defaults with recognized 0, still use first row as header for display
    if (($layout['recognized'] ?? 0) === 0) {
        $headerPos = 0;
        $headerLine = $clean[0]['line'] ?? [];
        $layout['dataStart'] = 1;
    }
    $maxCols = count($headerLine);
    foreach ($clean as $c) { $maxCols = max($maxCols, count($c['line'])); }
    // pad header
    for ($i = 0; $i < $maxCols; $i++) {
        if (!isset($headerLine[$i])) $headerLine[$i] = '';
    }
    // suggested mapping per column index
    $suggested = [];
    $fields = $layout['fields'] ?? [];
    for ($i = 0; $i < $maxCols; $i++) {
        $f = $fields[$i] ?? null;
        if ($f === null || $f === '') {
            // try matching header text directly
            $f = import_match_header((string)($headerLine[$i] ?? ''));
        }
        // normalize combined dimensions to a note-friendly ignore? keep as null; user can map
        if ($f === 'dimensions_combined') $f = '__ignore__';
        $suggested[$i] = $f ?? '__ignore__';
    }
    // data rows
    $dataRows = [];
    for ($i = (int)$layout['dataStart']; $i < count($clean); $i++) {
        $line = $clean[$i]['line'];
        // pad
        $padded = [];
        for ($c = 0; $c < $maxCols; $c++) $padded[$c] = (string)($line[$c] ?? '');
        // skip fully empty
        $allEmpty = true;
        foreach ($padded as $v) { if (trim($v) !== '') { $allEmpty = false; break; } }
        if ($allEmpty) continue;
        $dataRows[] = $padded;
    }
    $sample = array_slice($dataRows, 0, 5);
    return [
        'headers' => array_values($headerLine),
        'header_row_index' => $clean[$headerPos]['orig'] ?? $headerPos,
        'data_start' => (int)$layout['dataStart'],
        'sample_rows' => $sample,
        'total_data_rows' => count($dataRows),
        'suggested_map' => $suggested,
    ];
}

/**
 * Apply an explicit column mapping to raw rows and build records.
 * @param list<list<string>> $rows
 * @param array<int,string> $map colIndex => field name or __ignore__
 * @return list<array<string,string>>
 */
function import_apply_mapping(array $rows, array $map): array
{
    $clean = import_prepare_clean_rows($rows);
    if ($clean === []) return [];
    $layout = import_detect_header_layout(array_map(static fn(array $r): array => $r['line'], $clean));
    // if mapping was provided by user, use detected data_start but fall back safely
    $dataStart = (int)($layout['dataStart'] ?? 1);
    if (($layout['recognized'] ?? 0) === 0) $dataStart = 1;

    $maxCols = 0;
    foreach ($clean as $c) $maxCols = max($maxCols, count($c['line']));
    // normalize map
    $normMap = [];
    for ($i = 0; $i < $maxCols; $i++) {
        $f = isset($map[$i]) ? (string)$map[$i] : '__ignore__';
        $normMap[$i] = ($f === '' || $f === '__ignore__') ? null : $f;
    }

    $records = [];
    $lastValues = [];
    $dimensionFields = ['length', 'width', 'height', 'diameter', 'weight', 'length_mm','width_mm','height_mm','diameter_mm','weight_mm'];
    for ($i = $dataStart; $i < count($clean); $i++) {
        $line = $clean[$i]['line'];
        $record = [];
        $rowHasAny = false;
        foreach ($normMap as $index => $field) {
            if ($field === null) continue;
            $raw = trim((string)($line[$index] ?? ''));
            $explicitBlank = import_is_blank_marker($raw);
            $value = $explicitBlank ? '' : $raw;
            if ($value !== '') $rowHasAny = true;
            if ($value === '' && !$explicitBlank && !in_array($field, $dimensionFields, true) && isset($lastValues[$field]) && $lastValues[$field] !== '') {
                $value = $lastValues[$field];
            }
            if ($value === '') continue;
            $value = import_clean_float_artifacts($value);
            if (isset($record[$field]) && $record[$field] !== '') $record[$field] .= ' ' . $value;
            else $record[$field] = $value;
        }
        if (!$rowHasAny && $record === []) continue;

        // measurements normalization (keep mm fields as-is with units)
        foreach (['length','width','height','diameter','weight'] as $dimField) {
            $mmKey = $dimField . '_mm';
            $raw = trim((string)($record[$mmKey] ?? $record[$dimField] ?? ''));
            if ($raw === '' || import_is_blank_marker($raw)) { unset($record[$dimField], $record[$mmKey]); continue; }
            $raw = import_clean_float_artifacts($raw);
            $defaultUnit = $dimField === 'weight' ? 'g' : 'cm';
            $raw = import_apply_default_unit($raw, $defaultUnit);
            $record[$mmKey] = import_ascii_to_myanmar_digits($raw);
            unset($record[$dimField]);
        }

        $name = trim((string)($record['name'] ?? ''));
        $nameMm = trim((string)($record['name_mm'] ?? ''));
        if ($name !== '' && $nameMm === '') $record['name_mm'] = $name;
        elseif ($nameMm !== '' && $name === '') $record['name'] = $nameMm;
        if (!empty($record['name']) && !empty($record['name_mm']) && preg_match('/[\x{1000}-\x{109F}]/u', (string)$record['name'])) {
            $record['name_mm'] = (string)$record['name'];
        }
        $inventoryNo = trim((string)($record['inventory_no'] ?? ''));
        if ($inventoryNo !== '' && !import_is_blank_marker($inventoryNo)) {
            $record['extra_attributes'] = ['တိုက်ပိုင်အမှတ်' => $inventoryNo];
        }
        unset($record['inventory_no'], $record['serial_no'], $record['photo']);

        if (import_record_is_empty($record)) continue;

        foreach ($record as $k => $v) {
            if (!is_string($v)) continue;
            if (trim($v) !== '' && !import_is_blank_marker($v)) $lastValues[$k] = $v;
        }
        $records[] = $record;
    }
    return $records;
}

/**
 * Enforce DB column length limits to prevent SQL "data too long" errors.
 * @param array<string,mixed> $record
 * @return array<string,mixed>
 */
function import_clamp_record_lengths(array $record): array
{
    $limits = [
        'name' => 255, 'name_mm' => 255,
        'historical_period' => 100, 'historical_period_mm' => 100,
        'material' => 255, 'material_mm' => 255,
        'category' => 255, 'category_mm' => 255,
        'discovery_period' => 255, 'discovery_period_mm' => 255,
        'length' => 255, 'length_mm' => 255,
        'width' => 255, 'width_mm' => 255,
        'height' => 255, 'height_mm' => 255,
        'diameter' => 255, 'diameter_mm' => 255,
        'weight' => 255, 'weight_mm' => 255,
        'origin' => 100,
        'note' => 255, 'note_mm' => 255,
    ];
    foreach ($limits as $field => $max) {
        if (!isset($record[$field]) || !is_string($record[$field])) continue;
        $v = trim($record[$field]);
        if ($v === '') { $record[$field] = $v; continue; }
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            if (mb_strlen($v, 'UTF-8') > $max) $v = mb_substr($v, 0, $max, 'UTF-8');
        } else {
            if (strlen($v) > $max) $v = substr($v, 0, $max);
        }
        $record[$field] = trim($v);
    }
    // description TEXT columns - cap generously
    foreach (['description','description_mm'] as $df) {
        if (isset($record[$df]) && is_string($record[$df]) && strlen($record[$df]) > 65000) {
            $record[$df] = substr($record[$df], 0, 65000);
        }
    }
    return $record;
}
