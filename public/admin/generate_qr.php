<?php declare(strict_types=1);
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/../../vendor/autoload.php';

// Allow CLI execution (bypass session auth)
if (PHP_SAPI === 'cli') {
    // Expect exhibit ID as first argument
    $exhibitId = (int)($argv[1] ?? 0);
    if ($exhibitId <= 0) {
        echo "Usage: php generate_qr.php <exhibit_id>\n";
        exit(1);
    }
} else {
    require_login('admin');
    csrf_check();
    $exhibitId = (int)($_POST['id'] ?? 0);
    if ($exhibitId <= 0) {
        echo htmlspecialchars(t('qr.invalid'));
        exit;
    }
}

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel\ErrorCorrectionLevelMedium;

function qr_download_filename(string $name, int $id): string
{
    $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($name)) ?? '';
    $slug = rtrim(substr(trim($slug, '-'), 0, 60), '-');
    if ($slug === '') {
        $slug = 'exhibit';
    }

    return 'qr-' . $id . '-' . $slug . '.png';
}

function render_qr_label_line(string $text, string $fontFamily, int $fontSize, int $maxWidth): GdImage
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

$pdo = new PDO(
    "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER,
    $DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+06:30'"]
);

// Build visitor URL for QR code
$visitorUrl = $BASE_URL . '/?id=' . $exhibitId;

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
    http_response_code(500);
    exit('Could not read generated QR image.');
}

$qrWidth = imagesx($qrImage);
$qrHeight = imagesy($qrImage);

try {
    $renderedLines = [];
    foreach ($labelLines as $labelLine) {
        $renderedLines[] = render_qr_label_line($labelLine['text'], $labelLine['font'], $labelFontSize, $qrWidth - 20);
    }
} catch (RuntimeException $e) {
    http_response_code(500);
    exit($e->getMessage());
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
    http_response_code(500);
    exit('Could not create QR label canvas.');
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

$qrDir = $UPLOAD_DIR . '/qr';
if (!is_dir($qrDir) && !mkdir($qrDir, 0775, true) && !is_dir($qrDir)) {
    http_response_code(500);
    exit('Could not create QR output directory.');
}
$qrPath = $qrDir . '/' . $exhibitId . '.png';
if (is_file($qrPath) && !@unlink($qrPath)) {
    http_response_code(500);
    exit('Could not replace existing QR image.');
}
if (!imagepng($canvas, $qrPath)) {
    http_response_code(500);
    exit('Could not write QR image.');
}
imagedestroy($qrImage);
imagedestroy($canvas);

// Output simple result for both web and CLI
if (php_sapi_name() === 'cli') {
    echo "QR generated at $qrPath\n";
} else {
    $pageTitle = t('qr.title', ['id' => $exhibitId]);
    $active = 'exhibits';
    require __DIR__ . '/lib/_header.php';
    ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="mb-0"><?= htmlspecialchars(t('qr.title', ['id' => $exhibitId])) ?></h1>
        <a class="btn btn-outline-secondary btn-sm" href="exhibits.php"><?= htmlspecialchars(t('qr.back')) ?></a>
    </div>
    <div class="card">
        <div class="card-body qr-result text-center">
            <p class="qr-url-line">
                <?= htmlspecialchars(t('qr.url')) ?>
                <code><?= htmlspecialchars($visitorUrl) ?></code>
                <button type="button" class="btn btn-outline-secondary btn-sm copy-url-btn" id="copy-qr-url"
                    data-copy-url="<?= htmlspecialchars($visitorUrl, ENT_QUOTES) ?>"
                    data-copy-label="<?= htmlspecialchars(t('qr.copy'), ENT_QUOTES) ?>"
                    data-copied-label="<?= htmlspecialchars(t('qr.copied'), ENT_QUOTES) ?>"
                    data-copy-failed="<?= htmlspecialchars(t('qr.copy_failed'), ENT_QUOTES) ?>"
                    aria-label="<?= htmlspecialchars(t('qr.copy'), ENT_QUOTES) ?>"
                    title="<?= htmlspecialchars(t('qr.copy'), ENT_QUOTES) ?>">
                    <svg class="ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                </button>
                <span id="copy-url-status" class="visually-hidden" aria-live="polite"></span>
            </p>
            <p><img src="/uploads/qr/<?= (int)$exhibitId ?>.png" alt="QR code" width="300"></p>
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <a class="btn btn-primary" href="/uploads/qr/<?= (int)$exhibitId ?>.png" download="<?= htmlspecialchars($downloadName, ENT_QUOTES) ?>"><?= htmlspecialchars(t('qr.download')) ?></a>
                <?php if ($enablePrinting): ?>
                    <button type="button" class="btn btn-outline-secondary" id="print-qr" data-qr-src="/uploads/qr/<?= (int)$exhibitId ?>.png" data-blocked="<?= htmlspecialchars(t('qr.print_blocked'), ENT_QUOTES) ?>"><?= htmlspecialchars(t('qr.print')) ?></button>
                <?php else: ?>
                    <button type="button" class="btn btn-outline-secondary" disabled><?= htmlspecialchars(t('qr.print')) ?></button>
                <?php endif; ?>
            </div>
            <?php if (!$enablePrinting): ?>
                <p class="muted mb-0 mt-2"><?= htmlspecialchars(t('qr.print_disabled')) ?></p>
            <?php endif; ?>
        </div>
    </div>
    <script>
        (function () {
            const copyButton = document.getElementById('copy-qr-url');
            if (!copyButton) { return; }
            const status = document.getElementById('copy-url-status');
            const copyLabel = copyButton.dataset.copyLabel;
            const copiedLabel = copyButton.dataset.copiedLabel;
            const failedLabel = copyButton.dataset.copyFailed;
            const originalIcon = copyButton.innerHTML;
            const copiedIcon = '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg>';
            let resetTimer;
            const fallbackCopy = function () {
                const textArea = document.createElement('textarea');
                const activeElement = document.activeElement;
                textArea.value = copyButton.dataset.copyUrl;
                textArea.setAttribute('readonly', '');
                textArea.style.position = 'fixed';
                textArea.style.top = '0';
                textArea.style.left = '-9999px';
                document.body.appendChild(textArea);
                textArea.select();
                let copied = false;
                try {
                    copied = document.execCommand('copy');
                } catch (error) {
                    copied = false;
                }
                document.body.removeChild(textArea);
                if (activeElement && typeof activeElement.focus === 'function') {
                    activeElement.focus();
                }
                return copied;
            };
            const showResult = function (message, copied) {
                window.clearTimeout(resetTimer);
                copyButton.setAttribute('aria-label', message);
                copyButton.setAttribute('title', message);
                copyButton.innerHTML = copied ? copiedIcon : originalIcon;
                copyButton.classList.toggle('is-copied', copied);
                if (status) { status.textContent = message; }
                if (!copied) {
                    alert(message);
                    return;
                }
                resetTimer = window.setTimeout(function () {
                    copyButton.setAttribute('aria-label', copyLabel);
                    copyButton.setAttribute('title', copyLabel);
                    copyButton.innerHTML = originalIcon;
                    copyButton.classList.remove('is-copied');
                    if (status) { status.textContent = ''; }
                }, 1600);
            };
            const copyWithFallback = function () {
                const copied = fallbackCopy();
                showResult(copied ? copiedLabel : failedLabel, copied);
            };
            copyButton.addEventListener('click', function () {
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(copyButton.dataset.copyUrl).then(function () {
                        showResult(copiedLabel, true);
                    }).catch(copyWithFallback);
                    return;
                }
                copyWithFallback();
            });
        })();
    </script>
    <?php if ($enablePrinting): ?>
    <script>
        const printQrButton = document.getElementById('print-qr');
        if (printQrButton) {
            printQrButton.addEventListener('click', function () {
                const printWindow = window.open('', '_blank');
                if (!printWindow) {
                    alert(printQrButton.dataset.blocked);
                    return;
                }
                printWindow.document.write('<!doctype html><html><head><meta charset="utf-8"><title>QR</title><style>@page{margin:10mm}html,body{margin:0;height:100%}body{display:flex;align-items:center;justify-content:center;font-family:system-ui,sans-serif}img{width:100%;max-width:80mm;height:auto}</style></head><body><img src="' + printQrButton.dataset.qrSrc + '" alt="QR code"></body></html>');
                printWindow.document.close();
                const qrImage = printWindow.document.querySelector('img');
                if (qrImage) {
                    qrImage.addEventListener('load', function () { printWindow.print(); }, { once: true });
                } else {
                    printWindow.print();
                }
            });
        }
    </script>
    <?php endif; ?>
    <?php
    require __DIR__ . '/lib/_footer.php';
}
?>