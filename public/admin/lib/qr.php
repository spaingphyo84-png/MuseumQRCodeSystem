<?php declare(strict_types=1);
if (count(get_included_files()) === 1) { http_response_code(403); exit; }

require_once __DIR__ . '/../../../vendor/autoload.php';

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel\ErrorCorrectionLevelMedium;

function qr_exhibit_url(string $baseUrl, int $exhibitId): string
{
    return rtrim($baseUrl, '/') . '/?id=' . $exhibitId;
}

function qr_download_filename(string $name, int $id): string
{
    $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($name)) ?? '';
    $slug = rtrim(substr(trim($slug, '-'), 0, 60), '-');
    if ($slug === '') {
        $slug = 'exhibit';
    }

    return 'qr-' . $id . '-' . $slug . '.png';
}

function qr_render_label_line(string $text, string $fontFamily, int $fontSize, int $maxWidth): GdImage
{
    $tempPath = sys_get_temp_dir() . '/qrlabel_' . bin2hex(random_bytes(8)) . '.png';

    $command = sprintf(
        'LANG=C.utf8 XDG_CACHE_HOME=/tmp pango-view -q --pixels --font=%s --foreground=#2c2c2c --background=#ffffff --margin=0 --text=%s --output=%s',
        escapeshellarg($fontFamily . ' ' . $fontSize),
        escapeshellarg($text),
        escapeshellarg($tempPath)
    );
    exec($command, $output, $status);
    $image = $status === 0 ? imagecreatefrompng($tempPath) : false;
    unlink($tempPath);

    if ($image === false) {
        throw new RuntimeException('Could not render QR label text.');
    }

    $width = imagesx($image);
    $height = imagesy($image);
    if ($width <= $maxWidth) {
        return $image;
    }

    $scaledWidth = $maxWidth;
    $scaledHeight = max(1, (int)round($height * $maxWidth / $width));
    $scaled = imagecreatetruecolor($scaledWidth, $scaledHeight);
    imagefill($scaled, 0, 0, imagecolorallocate($scaled, 255, 255, 255));
    imagecopyresampled($scaled, $image, 0, 0, 0, 0, $scaledWidth, $scaledHeight, $width, $height);
    imagedestroy($image);

    return $scaled;
}

/**
 * Generate the QR label PNG for one exhibit and return useful metadata.
 *
 * @return array{path:string, visitor_url:string, download_name:string}
 */
function generate_exhibit_qr(PDO $pdo, string $uploadDir, string $baseUrl, int $exhibitId): array
{
    if ($exhibitId <= 0) {
        throw new RuntimeException('Invalid exhibit ID.');
    }

    $visitorUrl = qr_exhibit_url($baseUrl, $exhibitId);

    $exhibitStmt = $pdo->prepare('SELECT name, name_mm FROM exhibits WHERE id = ?');
    $exhibitStmt->execute([$exhibitId]);
    $exhibit = $exhibitStmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $englishName = trim((string)($exhibit['name'] ?? ''));
    $myanmarName = trim((string)($exhibit['name_mm'] ?? ''));
    $labelName = $englishName;
    $labelFont = 'Open Sans';
    if ($englishName === '') {
        $labelName = $myanmarName !== '' ? $myanmarName : 'Exhibit #' . $exhibitId;
        $labelFont = $myanmarName !== '' ? 'Noto Sans Myanmar' : 'Open Sans';
    }

    $downloadName = qr_download_filename($englishName !== '' ? $englishName : 'Exhibit #' . $exhibitId, $exhibitId);

    $labelLines = [];
    if ($myanmarName !== '' && $myanmarName !== $labelName) {
        $labelLines[] = ['text' => $myanmarName, 'font' => 'Noto Sans Myanmar'];
    }
    $labelLines[] = ['text' => $labelName, 'font' => $labelFont];
    $labelFontSize = 16;
    $labelSpacing = 4;
    $labelPadding = 10;

    $qr = (new QrCode($visitorUrl))
        ->setSize(300)
        ->setMargin(10)
        ->setErrorCorrectionLevel(new ErrorCorrectionLevelMedium())
        ->setEncoding(new Encoding('UTF-8'));

    $writer = new PngWriter();
    $result = $writer->write($qr);
    $qrImage = imagecreatefromstring($result->getString());
    if ($qrImage === false) {
        throw new RuntimeException('Could not read generated QR image.');
    }

    $qrWidth = imagesx($qrImage);
    $qrHeight = imagesy($qrImage);

    $renderedLines = [];
    foreach ($labelLines as $labelLine) {
        $renderedLines[] = qr_render_label_line($labelLine['text'], $labelLine['font'], $labelFontSize, $qrWidth - 20);
    }

    $labelHeight = $labelPadding * 2;
    foreach ($renderedLines as $index => $lineImage) {
        $labelHeight += imagesy($lineImage);
        if ($index > 0) {
            $labelHeight += $labelSpacing;
        }
    }

    $canvas = imagecreatetruecolor($qrWidth, $qrHeight + $labelHeight);
    if ($canvas === false) {
        imagedestroy($qrImage);
        foreach ($renderedLines as $lineImage) {
            imagedestroy($lineImage);
        }
        throw new RuntimeException('Could not create QR label canvas.');
    }

    $white = imagecolorallocate($canvas, 255, 255, 255);
    imagefill($canvas, 0, 0, $white);
    imagecopy($canvas, $qrImage, 0, 0, 0, 0, $qrWidth, $qrHeight);

    $y = $qrHeight + $labelPadding;
    foreach ($renderedLines as $lineImage) {
        $x = (int)round(($qrWidth - imagesx($lineImage)) / 2);
        imagecopy($canvas, $lineImage, $x, $y, 0, 0, imagesx($lineImage), imagesy($lineImage));
        $y += imagesy($lineImage) + $labelSpacing;
        imagedestroy($lineImage);
    }

    $qrDir = rtrim($uploadDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'qr';
    if (!is_dir($qrDir) && !mkdir($qrDir, 0775, true) && !is_dir($qrDir)) {
        imagedestroy($qrImage);
        imagedestroy($canvas);
        throw new RuntimeException('Could not create QR output directory.');
    }
    $qrPath = $qrDir . DIRECTORY_SEPARATOR . $exhibitId . '.png';
    if (is_file($qrPath) && !@unlink($qrPath)) {
        imagedestroy($qrImage);
        imagedestroy($canvas);
        throw new RuntimeException('Could not replace existing QR image.');
    }
    if (!imagepng($canvas, $qrPath)) {
        imagedestroy($qrImage);
        imagedestroy($canvas);
        throw new RuntimeException('Could not write QR image.');
    }
    imagedestroy($qrImage);
    imagedestroy($canvas);

    return [
        'path' => $qrPath,
        'visitor_url' => $visitorUrl,
        'download_name' => $downloadName,
    ];
}
