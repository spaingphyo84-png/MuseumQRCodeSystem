<?php declare(strict_types=1);
require __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/qr.php';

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

try {
    $qr = generate_exhibit_qr($pdo, $UPLOAD_DIR, $BASE_URL, $exhibitId);
} catch (Throwable $e) {
    http_response_code(500);
    exit($e->getMessage());
}

$visitorUrl = $qr['visitor_url'];
$downloadName = $qr['download_name'];
$qrPath = $qr['path'];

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
