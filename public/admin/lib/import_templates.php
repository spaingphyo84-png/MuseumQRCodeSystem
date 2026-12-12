<?php declare(strict_types=1);
if (count(get_included_files()) === 1) { http_response_code(403); exit; }

/**
 * Sample template generators for the offline bulk importer.
 */

/**
 * @return list<list<string>>
 */
function import_sample_rows(): array
{
    return [
        [
            'Name', 'Name (Myanmar)', 'Category', 'Period', 'Discovery period',
            'Origin', 'Length (cm)', 'Width (cm)', 'Height (cm)', 'Diameter (cm)',
            'Weight (g)', 'Room', 'Note',
        ],
        [
            'Ancient Bronze Bell', 'ရှေးဟောင်း ကြေးခေါင်းလောင်း', 'Bronze', 'Bagan Period',
            '12th century', 'Bagan', '45', '30', '60', '', '8500',
            'Main Hall', 'Complete and in good condition',
        ],
        [
            'Glazed Earthenware Jar', 'မြေထည် စဉ့်အိုး', 'Ceramic', 'Konbaung Period',
            '19th century', 'Mandalay', '', '28', '35', '28', '2400',
            'Ceramics Gallery', 'Add photos later from the Edit form',
        ],
    ];
}

function import_template_csv(): string
{
    $handle = fopen('php://temp', 'r+');
    if ($handle === false) {
        throw new RuntimeException('Could not build the CSV template.');
    }
    fwrite($handle, "\xEF\xBB\xBF");
    foreach (import_sample_rows() as $row) {
        fputcsv($handle, $row);
    }
    rewind($handle);
    $data = stream_get_contents($handle);
    fclose($handle);

    return is_string($data) ? $data : '';
}

function import_xml_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function import_column_letter(int $index): string
{
    $letters = '';
    $index++;
    while ($index > 0) {
        $remainder = ($index - 1) % 26;
        $letters = chr(65 + $remainder) . $letters;
        $index = intdiv($index - 1, 26);
    }

    return $letters;
}

function import_zip_string(array $files): string
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('ZIP support is not available on this server.');
    }

    $path = tempnam(sys_get_temp_dir(), 'museum-template-');
    if ($path === false) {
        throw new RuntimeException('Could not create a temporary file.');
    }

    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        @unlink($path);
        throw new RuntimeException('Could not create the template archive.');
    }
    foreach ($files as $name => $content) {
        $zip->addFromString((string)$name, (string)$content);
    }
    $zip->close();

    $data = file_get_contents($path);
    @unlink($path);
    if ($data === false) {
        throw new RuntimeException('Could not read the template archive.');
    }

    return $data;
}

function import_template_xlsx(): string
{
    $sheetRows = '';
    foreach (import_sample_rows() as $rowIndex => $row) {
        $rowNumber = $rowIndex + 1;
        $cells = '';
        foreach ($row as $columnIndex => $value) {
            if ($value === '') {
                continue;
            }
            $reference = import_column_letter($columnIndex) . $rowNumber;
            $cells .= '<c r="' . $reference . '" t="inlineStr"><is><t xml:space="preserve">'
                . import_xml_escape((string)$value) . '</t></is></c>';
        }
        $sheetRows .= '<row r="' . $rowNumber . '">' . $cells . '</row>';
    }

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '</Types>';

    $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';

    $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
        . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="Exhibits" sheetId="1" r:id="rId1"/></sheets>'
        . '</workbook>';

    $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>';

    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
        . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs>'
        . '</styleSheet>';

    $worksheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetData>' . $sheetRows . '</sheetData>'
        . '</worksheet>';

    return import_zip_string([
        '[Content_Types].xml' => $contentTypes,
        '_rels/.rels' => $rootRels,
        'xl/workbook.xml' => $workbook,
        'xl/_rels/workbook.xml.rels' => $workbookRels,
        'xl/styles.xml' => $styles,
        'xl/worksheets/sheet1.xml' => $worksheet,
    ]);
}

function import_template_docx(): string
{
    $tableRows = '';
    foreach (import_sample_rows() as $row) {
        $cells = '';
        foreach ($row as $value) {
            $cells .= '<w:tc><w:p><w:r><w:t xml:space="preserve">'
                . import_xml_escape((string)$value) . '</w:t></w:r></w:p></w:tc>';
        }
        $tableRows .= '<w:tr>' . $cells . '</w:tr>';
    }

    $grid = str_repeat('<w:gridCol w:w="1200"/>', count(import_sample_rows()[0]));

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
        . '</Types>';

    $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
        . '</Relationships>';

    $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
        . '<w:body>'
        . '<w:p><w:r><w:t>Museum exhibit import template — one exhibit per table row.</w:t></w:r></w:p>'
        . '<w:tbl><w:tblPr><w:tblW w:w="0" w:type="auto"/></w:tblPr>'
        . '<w:tblGrid>' . $grid . '</w:tblGrid>'
        . $tableRows
        . '</w:tbl>'
        . '<w:p/>'
        . '</w:body></w:document>';

    return import_zip_string([
        '[Content_Types].xml' => $contentTypes,
        '_rels/.rels' => $rootRels,
        'word/document.xml' => $document,
    ]);
}
