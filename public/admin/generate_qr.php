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

$pdo = new PDO(
    "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER,
    $DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+06:30'"]
);

// Build visitor URL for QR code
$visitorUrl = $BASE_URL . '/?id=' . $exhibitId;

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel\ErrorCorrectionLevelMedium;

$qr = (new QrCode($visitorUrl))
    ->setSize(300)
    ->setMargin(10)
    ->setErrorCorrectionLevel(new ErrorCorrectionLevelMedium())
    ->setEncoding(new Encoding('UTF-8'));

$writer = new PngWriter();
$result = $writer->write($qr);
$qrDir = $UPLOAD_DIR . '/qr';
if (!is_dir($qrDir) && !mkdir($qrDir, 0775, true) && !is_dir($qrDir)) {
    http_response_code(500);
    exit('Could not create QR output directory.');
}
$qrPath = $qrDir . '/' . $exhibitId . '.png';
$result->saveToFile($qrPath);

// Optional printer step
if ($enablePrinting) {
    if (PHP_OS_FAMILY === 'Linux') {
        exec('lp ' . escapeshellarg($qrPath));
    } elseif (PHP_OS_FAMILY === 'Windows') {
        exec('powershell -Command "Start-Process -FilePath ' . escapeshellarg($qrPath) . ' -Verb Print"');
    }
}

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
            <p><?= htmlspecialchars(t('qr.url')) ?> <code><?= htmlspecialchars($visitorUrl) ?></code></p>
            <p><img src="/uploads/qr/<?= (int)$exhibitId ?>.png" alt="QR code" width="300" height="300"></p>
            <p><a class="btn btn-primary" href="/uploads/qr/<?= (int)$exhibitId ?>.png" download><?= htmlspecialchars(t('qr.download')) ?></a></p>
            <?php if ($enablePrinting): ?>
                <p class="muted mb-0"><?= htmlspecialchars(t('qr.printed')) ?></p>
            <?php endif; ?>
        </div>
    </div>
    <?php
    require __DIR__ . '/lib/_footer.php';
}
?>