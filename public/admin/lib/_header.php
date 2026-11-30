<?php declare(strict_types=1);
if (count(get_included_files()) === 1) { http_response_code(403); exit; }

$pageTitle = $pageTitle ?? t('nav.dashboard');
$active = $active ?? '';
$showNav = $showNav ?? true;

if (!function_exists('nav_icon')) {
    function nav_icon(string $name): string
    {
        $icons = [
            'dashboard' => '<path d="M3 3h7v7H3zM14 3h7v7h-7zM14 14h7v7h-7zM3 14h7v7H3z"/>',
            'analytics' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
            'exhibits'  => '<path d="M12 3 3 7l9 4 9-4-9-4zM3 12l9 4 9-4M3 17l9 4 9-4"/>',
            'rooms'     => '<path d="M3 21V7a2 2 0 0 1 2-2h5v16M14 21V3h5a2 2 0 0 1 2 2v16M3 21h18M7 10h1M7 14h1M17 8h1M17 12h1M17 16h1"/>',
            'add'       => '<path d="M12 5v14M5 12h14"/>',
        ];
        $path = $icons[$name] ?? '';
        return '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" '
            . 'stroke="currentColor" stroke-width="1.8" stroke-linecap="round" '
            . 'stroke-linejoin="round">' . $path . '</svg>';
    }
}

$lang = admin_lang();
?>
<!doctype html>
<html lang="<?= htmlspecialchars($lang) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($pageTitle) ?> – <?= htmlspecialchars(t('app.title')) ?></title>
    <link rel="stylesheet" href="/admin/assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="/admin/assets/admin.css?v=<?= (int)(filemtime(__DIR__ . '/../assets/admin.css') ?: 1) ?>">
</head>
<body>
<?php if ($showNav): ?>
<div class="app">
    <aside class="sidebar">
        <a class="brand" href="/admin/index.php">
            <img class="brand-logo" src="/admin/assets/img/nm-myanmar-logo.png" alt="<?= htmlspecialchars(t('brand.alt')) ?>" width="300" height="57">
        </a>
        <nav class="side-nav">
            <a href="/admin/index.php"<?= $active === 'dashboard' ? ' class="active"' : '' ?>><?= nav_icon('dashboard') ?> <?= htmlspecialchars(t('nav.dashboard')) ?></a>
            <a href="/admin/analytics.php"<?= $active === 'analytics' ? ' class="active"' : '' ?>><?= nav_icon('analytics') ?> <?= htmlspecialchars(t('nav.analytics')) ?></a>
            <a href="/admin/exhibits.php"<?= $active === 'exhibits' ? ' class="active"' : '' ?>><?= nav_icon('exhibits') ?> <?= htmlspecialchars(t('nav.exhibits')) ?></a>
            <a href="/admin/rooms.php"<?= $active === 'rooms' ? ' class="active"' : '' ?>><?= nav_icon('rooms') ?> <?= htmlspecialchars(t('nav.rooms')) ?></a>
            <button type="button" onclick="openExhibitModal('/admin/exhibit_form.php', <?= htmlspecialchars(json_encode(t('form.create')), ENT_QUOTES) ?>)"><?= nav_icon('add') ?> <?= htmlspecialchars(t('nav.add')) ?></button>
        </nav>
    </aside>
<?php endif; ?>
    <main class="wrap<?= $showNav ? '' : ' wrap-plain' ?>">
<?php if ($showNav): ?>
        <header class="topbar">
            <span class="who-name"><?= htmlspecialchars((string)($_SESSION['username'] ?? '')) ?></span>
            <div class="topbar-actions">
                <a class="btn btn-outline-secondary btn-sm" href="/admin/change_password.php" aria-label="<?= htmlspecialchars(t('nav.password')) ?>" title="<?= htmlspecialchars(t('nav.password')) ?>">
                    <svg class="ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                    <span class="d-none d-sm-inline"><?= htmlspecialchars(t('nav.password')) ?></span>
                </a>
                <div class="dropdown lang-dropdown">
                    <button type="button" class="btn btn-outline-secondary btn-sm dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" aria-label="<?= htmlspecialchars(t('nav.language')) ?>">
                        <svg class="ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.6 2.7 2.6 15.3 0 18M12 3c-2.6 2.7-2.6 15.3 0 18"/></svg>
                        <?= $lang === 'mm' ? 'မြန်မာ' : 'English' ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item<?= $lang === 'mm' ? ' active' : '' ?>" href="/admin/set_lang.php?lang=mm">မြန်မာ</a></li>
                        <li><a class="dropdown-item<?= $lang === 'en' ? ' active' : '' ?>" href="/admin/set_lang.php?lang=en">English</a></li>
                    </ul>
                </div>
                <form method="post" action="/admin/logout.php" class="inline" id="logoutForm">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <button type="button" class="btn btn-outline-danger btn-sm" onclick="return confirmLogout(event)">
                        <svg class="ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h3M16 17l5-5-5-5M21 12H9"/></svg>
                        <?= htmlspecialchars(t('nav.logout')) ?>
                    </button>
                </form>
            </div>
        </header>
<?php endif; ?>
