<?php declare(strict_types=1);
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Expires: 0');
require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/lib/tracking.php';
require_once __DIR__ . '/lib/visitor_i18n.php';

function render_visitor_landing(): void
{
    $strings = visitor_strings();
    $landing = $strings['landing']['mm'];
    ?><!doctype html>
<html lang="mm">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="theme-color" content="#f5f0e6" />
    <title><?= htmlspecialchars($landing['pageTitle']) ?></title>
    <link rel="preload" href="assets/fonts/noto-serif-myanmar-600-myanmar.woff2" as="font" type="font/woff2" crossorigin />
    <link rel="preload" href="assets/fonts/noto-sans-myanmar-myanmar.woff2" as="font" type="font/woff2" crossorigin />
    <link rel="stylesheet" href="assets/css/visitor.css?v=<?= (int)(filemtime(__DIR__ . '/assets/css/visitor.css') ?: 1) ?>">
  </head>
  <body class="landing-page">
    <main class="landing-shell">
      <div class="lang-toggle">
        <div class="lang-switch" role="group" aria-label="Language">
          <button id="btn-mm" onclick="setLandingLang('mm')" aria-pressed="true">မြန်မာ</button>
          <button id="btn-en" onclick="setLandingLang('en')" aria-pressed="false">English</button>
        </div>
      </div>

      <section class="landing-card">
        <h1 data-landing-i18n="title"><?= htmlspecialchars($landing['title']) ?></h1>
        <p class="landing-lead" data-landing-i18n="lead"><?= htmlspecialchars($landing['lead']) ?></p>
      </section>

      <footer>
        <span class="museum" data-landing-i18n="footer"><?= htmlspecialchars($landing['footer']) ?></span>
        <span class="credit" data-landing-i18n="credit"><?= htmlspecialchars($landing['credit']) ?></span>
      </footer>
    </main>

    <script>
      window.VISITOR_I18N = <?= visitor_i18n_json($strings) ?>;
      const landingUi = window.VISITOR_I18N.landing;

      function setLandingLang(next) {
        const lang = next === "en" ? "en" : "mm";
        const strings = landingUi[lang];
        localStorage.setItem("museum-lang", lang);
        document.documentElement.lang = lang;
        document.title = strings.pageTitle;
        document.querySelectorAll("[data-landing-i18n]").forEach((el) => {
          el.textContent = strings[el.dataset.landingI18n];
        });
        document.getElementById("btn-mm").classList.toggle("active", lang === "mm");
        document.getElementById("btn-en").classList.toggle("active", lang === "en");
        document.getElementById("btn-mm").setAttribute("aria-pressed", String(lang === "mm"));
        document.getElementById("btn-en").setAttribute("aria-pressed", String(lang === "en"));
      }

      setLandingLang(localStorage.getItem("museum-lang") || "mm");
    </script>
  </body>
</html><?php
}

$idParam = (string)($_GET['id'] ?? '');
if ($idParam === '') {
    render_visitor_landing();
    exit;
}
if (filter_var($idParam, FILTER_VALIDATE_INT) === false || (int)$idParam <= 0) {
    header('Location: /');
    exit;
}

$requestedId = (int)$idParam;

$pdo = new PDO(
    "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER,
    $DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+06:30'"]
);

track_exhibit_view($pdo, $requestedId);

$rows = $pdo->query(
    'SELECT id, name, name_mm, description, description_mm,
            room_id,
            historical_period, historical_period_mm,
            material, material_mm,
            category, category_mm,
            discovery_period, discovery_period_mm, note, note_mm,
            length, length_mm, width, width_mm, height, height_mm,
            diameter, diameter_mm, weight, weight_mm, origin, extra_attributes
     FROM exhibits ORDER BY id'
)->fetchAll(PDO::FETCH_ASSOC);

$imagesByExhibit = [];
foreach ($pdo->query('SELECT exhibit_id, path FROM exhibit_images ORDER BY exhibit_id, sort_order, id') as $img) {
    $imagesByExhibit[(int)$img['exhibit_id']][] = basename((string)$img['path']);
}

$matchKeysFor = static function (?string $en, ?string $mm): array {
    $keys = [];
    foreach ([(string)$en, (string)$mm] as $raw) {
        $raw = trim($raw);
        if ($raw === '') {
            continue;
        }
        $normalized = preg_replace('/\s+/u', ' ', $raw);
        if (!is_string($normalized)) {
            $normalized = $raw;
        }
        if (function_exists('mb_strtolower')) {
            $normalized = mb_strtolower($normalized, 'UTF-8');
        } else {
            $normalized = strtolower($normalized);
        }
        $normalized = trim($normalized);
        if ($normalized !== '') {
            $keys[$normalized] = true;
        }
    }
    return $keys;
};
$sharesKey = static function (array $left, array $right): bool {
    foreach ($left as $key => $_) {
        if (isset($right[$key])) {
            return true;
        }
    }
    return false;
};
$matchKeys = [];
foreach ($rows as $row) {
    $matchKeys[(int)$row['id']] = [
        'room' => (int)($row['room_id'] ?? 0),
        'period' => $matchKeysFor($row['historical_period'] ?? null, $row['historical_period_mm'] ?? null),
        'category' => $matchKeysFor($row['category'] ?? null, $row['category_mm'] ?? null),
        'material' => $matchKeysFor($row['material'] ?? null, $row['material_mm'] ?? null),
        'discovery' => $matchKeysFor($row['discovery_period'] ?? null, $row['discovery_period_mm'] ?? null),
        'origin' => $matchKeysFor($row['origin'] ?? null, null),
    ];
}
$relatedScore = static function (int $sourceId, int $targetId) use ($matchKeys, $sharesKey): int {
    if (!isset($matchKeys[$sourceId], $matchKeys[$targetId])) {
        return 0;
    }
    $left = $matchKeys[$sourceId];
    $right = $matchKeys[$targetId];
    $score = 0;
    if ($left['room'] > 0 && $left['room'] === $right['room']) {
        $score += 2;
    }
    if ($sharesKey($left['period'], $right['period'])) {
        $score += 3;
    }
    if ($sharesKey($left['category'], $right['category'])) {
        $score += 2;
    }
    if ($sharesKey($left['material'], $right['material'])) {
        $score += 2;
    }
    if ($sharesKey($left['discovery'], $right['discovery'])) {
        $score += 1;
    }
    if ($sharesKey($left['origin'], $right['origin'])) {
        $score += 1;
    }
    return $score;
};

$exhibits = [];
foreach ($rows as $row) {
    $id = (int)$row['id'];

    $urls = [];
    foreach ($imagesByExhibit[$id] ?? [] as $file) {
        $urls[] = 'uploads/' . rawurlencode($file);
    }
    if ($urls === []) {
        $urls = ['assets/img/placeholder.svg'];
    }

    $relatedScores = [];
    foreach ($rows as $otherRow) {
        $rid = (int)$otherRow['id'];
        if ($rid === $id) {
            continue;
        }
        $score = $relatedScore($id, $rid);
        if ($score >= 4) {
            $relatedScores[$rid] = $score;
        }
    }
    if ($relatedScores === []) {
        foreach ($rows as $otherRow) {
            $rid = (int)$otherRow['id'];
            if ($rid === $id || !isset($matchKeys[$rid])) {
                continue;
            }
            $score = $relatedScore($id, $rid);
            if ($score >= 3 && $sharesKey($matchKeys[$id]['period'], $matchKeys[$rid]['period'])) {
                $relatedScores[$rid] = $score;
            }
        }
    }
    $relatedIds = array_map('intval', array_keys($relatedScores));
    usort($relatedIds, static function (int $a, int $b) use ($relatedScores): int {
        $byScore = $relatedScores[$b] <=> $relatedScores[$a];
        return $byScore !== 0 ? $byScore : $a <=> $b;
    });
    $related = array_slice($relatedIds, 0, 6);

    $enTitle = trim((string)($row['name'] ?? ''));
    $enDesc = trim((string)($row['description'] ?? ''));
    $mmTitle = trim((string)($row['name_mm'] ?? ''));
    $mmDesc = trim((string)($row['description_mm'] ?? ''));

    $specs = [];
    $bilingual = [
        'category' => ['category', 'category_mm'],
        'material' => ['material', 'material_mm'],
        'period' => ['historical_period', 'historical_period_mm'],
        'discovery' => ['discovery_period', 'discovery_period_mm'],
        'note' => ['note', 'note_mm'],
    ];
    foreach ($bilingual as $key => [$enCol, $mmCol]) {
        $en = trim((string)($row[$enCol] ?? ''));
        $mm = trim((string)($row[$mmCol] ?? ''));
        if ($en !== '' || $mm !== '') {
            $specs[$key] = [
                'en' => $en,
                'mm' => $mm !== '' ? $mm : $en,
            ];
        }
    }
    foreach (['length', 'width', 'height', 'diameter', 'weight'] as $key) {
        $en = trim((string)($row[$key] ?? ''));
        $mm = trim((string)($row[$key . '_mm'] ?? ''));
        if ($en !== '' || $mm !== '') {
            $specs[$key] = [
                'en' => $en !== '' ? $en : $mm,
                'mm' => $mm !== '' ? $mm : $en,
            ];
        }
    }
    $origin = trim((string)($row['origin'] ?? ''));
    if ($origin !== '') {
        $specs['origin'] = ['en' => $origin, 'mm' => $origin];
    }

    $extraRaw = trim((string)($row['extra_attributes'] ?? ''));
    if ($extraRaw !== '') {
        $decoded = json_decode($extraRaw, true);
        if (is_array($decoded)) {
            if (array_is_list($decoded)) {
                foreach ($decoded as $attrRow) {
                    if (!is_array($attrRow)) {
                        continue;
                    }
                    $keyEn = trim((string)($attrRow['key_en'] ?? ''));
                    $keyMm = trim((string)($attrRow['key_mm'] ?? ''));
                    $valueEn = trim((string)($attrRow['value_en'] ?? ''));
                    $valueMm = trim((string)($attrRow['value_mm'] ?? ''));
                    if (($keyEn === '' && $keyMm === '') || ($valueEn === '' && $valueMm === '')) {
                        continue;
                    }
                    $specs['custom:' . count($specs)] = [
                        'en' => $valueEn !== '' ? $valueEn : $valueMm,
                        'mm' => $valueMm !== '' ? $valueMm : $valueEn,
                        'label_en' => $keyEn !== '' ? $keyEn : $keyMm,
                        'label_mm' => $keyMm !== '' ? $keyMm : $keyEn,
                    ];
                }
            } else {
                foreach ($decoded as $attrKey => $attrValue) {
                    $attrKey = trim((string)$attrKey);
                    if ($attrKey === '') {
                        continue;
                    }
                    if (is_array($attrValue)) {
                        $en = trim((string)($attrValue['en'] ?? ''));
                        $mm = trim((string)($attrValue['mm'] ?? ''));
                        if ($en === '' && $mm === '') {
                            continue;
                        }
                        $value = ['en' => $en !== '' ? $en : $mm, 'mm' => $mm !== '' ? $mm : $en];
                    } else {
                        $value = trim((string)$attrValue);
                        if ($value === '') {
                            continue;
                        }
                        $value = ['en' => $value, 'mm' => $value];
                    }
                    $specs['custom:' . count($specs)] = $value + ['label_en' => $attrKey, 'label_mm' => $attrKey];
                }
            }
        }
    }

    $exhibits[(string)$id] = [
        'images' => $urls,
        'related' => array_slice($related, 0, 6),
        'specs' => $specs,
        'mm' => [
            'title' => $mmTitle !== '' ? $mmTitle : $enTitle,
            'description' => $mmDesc !== '' ? $mmDesc : $enDesc,
        ],
        'en' => [
            'title' => $enTitle !== '' ? $enTitle : $mmTitle,
            'description' => $enDesc !== '' ? $enDesc : $mmDesc,
        ],
    ];
}

$firstId = $rows ? (int)$rows[0]['id'] : 0;
if ($firstId === 0 || !isset($exhibits[(string)$requestedId])) {
    header('Location: /');
    exit;
}
$pageTitle = $exhibits[(string)$requestedId]['mm']['title'];
$visitorI18n = visitor_strings();
$uiStrings = $visitorI18n['ui']['mm'];
$jsonFlags = JSON_UNESCAPED_UNICODE
    | JSON_HEX_TAG
    | JSON_HEX_AMP
    | JSON_HEX_APOS
    | JSON_HEX_QUOT
    | JSON_INVALID_UTF8_SUBSTITUTE;
try {
    $exhibitsJson = json_encode($exhibits, $jsonFlags | JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    $exhibitsJson = '{}';
}
?>
<!doctype html>
<html lang="mm">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="theme-color" content="#f5f0e6" />
    <meta
      name="description"
      content="Self-guided museum exhibit: images, description and related objects in English and Myanmar."
    />
    <title><?= htmlspecialchars($pageTitle . ' ' . $uiStrings['titleSuffix']) ?></title>
    <link
      rel="preload"
      href="assets/fonts/noto-serif-myanmar-600-myanmar.woff2"
      as="font"
      type="font/woff2"
      crossorigin
    />
    <link
      rel="preload"
      href="assets/fonts/noto-sans-myanmar-myanmar.woff2"
      as="font"
      type="font/woff2"
      crossorigin
    />
    <link rel="stylesheet" href="assets/css/visitor.css?v=<?= (int)(filemtime(__DIR__ . '/assets/css/visitor.css') ?: 1) ?>">
  </head>
  <body>
    <a class="skip-link" href="#exhibit-content" data-i18n="skip"
      ><?= htmlspecialchars($uiStrings['skip']) ?></a
    >

    <main class="container">
      <!-- Language toggle (default: Myanmar) -->
      <div class="lang-toggle">
        <div class="lang-switch" role="group" aria-label="Language">
          <button
            id="btn-mm"
            class="active"
            onclick="setLang('mm')"
            aria-pressed="true"
          >
            မြန်မာ
          </button>
          <button id="btn-en" onclick="setLang('en')" aria-pressed="false">
            English
          </button>
        </div>
      </div>

      <!-- Image carousel -->
      <div class="carousel" id="carousel">
        <div class="carousel-track" id="track"></div>
        <button
          class="carousel-btn prev"
          onclick="move(-1)"
          aria-label="Previous image"
        >
          ‹
        </button>
        <button
          class="carousel-btn next"
          onclick="move(1)"
          aria-label="Next image"
        >
          ›
        </button>
      </div>
      <div class="carousel-bar">
        <div class="carousel-counter" id="counter" aria-hidden="true">
          ၁ / ၁
        </div>
        <div
          class="carousel-dots"
          id="dots"
          role="group"
          aria-label="Choose image"
        ></div>
        <button
          class="carousel-toggle"
          id="autoplay-toggle"
          type="button"
          aria-pressed="false"
          aria-label="Pause slideshow"
        >
          <svg class="icon-pause" viewBox="0 0 24 24" aria-hidden="true">
            <rect x="6" y="5" width="4" height="14" rx="1" />
            <rect x="14" y="5" width="4" height="14" rx="1" />
          </svg>
          <svg class="icon-play" viewBox="0 0 24 24" aria-hidden="true">
            <path d="M8 5v14l11-7z" />
          </svg>
        </button>
      </div>

      <!-- Title + object details + description -->
      <section class="card" id="exhibit-content">
        <h1 id="exhibit-title"></h1>
        <h2 class="details-heading" id="details-heading" data-i18n="details" hidden><?= htmlspecialchars($uiStrings['details']) ?></h2>
        <dl class="specs" id="specs" hidden></dl>
        <p class="description" id="exhibit-desc"></p>
      </section>

      <!-- Related exhibits -->
      <h2 data-i18n="related"><?= htmlspecialchars($uiStrings['related']) ?></h2>
      <div class="related" id="related"></div>

      <footer>
        <span class="museum" data-i18n="footer"><?= htmlspecialchars($uiStrings['footer']) ?></span>
        <span class="credit" data-i18n="credit"
          ><?= htmlspecialchars($uiStrings['credit']) ?></span
        >
      </footer>
    </main>

    <!-- Full-image viewer -->
    <div
      class="lightbox"
      id="lightbox"
      role="dialog"
      aria-modal="true"
      aria-label="<?= htmlspecialchars($uiStrings['lightbox']) ?>"
      hidden
    >
      <div class="lb-top">
        <span
          class="lb-counter"
          id="lightbox-counter"
          aria-hidden="true"
        ></span>
        <button class="lightbox-close" id="lightbox-close" aria-label="Close">
          ×
        </button>
      </div>
      <div class="lb-stage">
        <img id="lightbox-img" alt="" />
      </div>
      <div class="lb-bar">
        <button
          class="lightbox-nav prev"
          id="lightbox-prev"
          aria-label="Previous image"
        >
          ‹
        </button>
        <div class="lightbox-zoom" role="group" aria-label="Zoom">
          <button id="lightbox-zoom-out" aria-label="Zoom out">−</button>
          <button id="lightbox-zoom-in" aria-label="Zoom in">+</button>
          <button id="lightbox-zoom-reset" aria-label="Reset zoom" hidden>
            ↺
          </button>
        </div>
        <button
          class="lightbox-nav next"
          id="lightbox-next"
          aria-label="Next image"
        >
          ›
        </button>
      </div>
    </div>

    <script>
      window.VISITOR_I18N = <?= visitor_i18n_json($visitorI18n) ?>;
      const exhibits = <?= $exhibitsJson ?>;
      const FIRST_ID = <?= $firstId ?>;
    </script>
    <script src="assets/js/visitor.js?v=<?= (int)(filemtime(__DIR__ . '/assets/js/visitor.js') ?: 1) ?>"></script>
  </body>
</html>
