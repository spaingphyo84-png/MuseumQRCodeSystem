<?php declare(strict_types=1);
if (count(get_included_files()) === 1) {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../admin/lib/i18n.php';

function visitor_strings(): array
{
    static $strings = null;
    if ($strings !== null) {
        return $strings;
    }

    $admin = admin_strings();

    return $strings = [
        'landing' => [
            'mm' => [
                'title' => 'မြန်မာနိုင်ငံ အမျိုးသားပြတိုက် (ရန်ကုန်)',
                'lead' => 'ပြပွဲကို ကြည့်ရှုရန် QR ကုဒ်ကို စကင်ဖတ်ပါ',
                'pageTitle' => 'မြန်မာနိုင်ငံ အမျိုးသားပြတိုက် (ရန်ကုန်)',
                'footer' => $admin['mm']['brand.alt'],
                'credit' => $admin['mm']['app.footer'],
            ],
            'en' => [
                'title' => 'National Museum of Myanmar Yangon',
                'lead' => 'Scan QR to see exhibit',
                'pageTitle' => 'National Museum of Myanmar Yangon',
                'footer' => $admin['en']['brand.alt'],
                'credit' => $admin['en']['app.footer'],
            ],
        ],
        'ui' => [
            'mm' => [
                'related' => 'ဆက်စပ် ပြပွဲပစ္စည်းများ',
                'details' => 'အသေးစိတ်',
                'footer' => $admin['mm']['brand.alt'],
                'titleSuffix' => '– ပြပွဲပစ္စည်း',
                'credit' => $admin['mm']['app.footer'],
                'skip' => 'မူလအကြောင်းအရာသို့',
                'lightbox' => 'ပုံအပြည့်အစုံ',
                'image' => 'ပုံ',
                'pause' => 'ဆလိုက်ရှိုး ခေတ္တရပ်ရန်',
                'play' => 'ဆလိုက်ရှိုး ပြန်ဖွင့်ရန်',
                'spec' => [
                    'category' => 'အမျိုးအစား',
                    'material' => 'ပြုလုပ်ထားသည့် ပစ္စည်း',
                    'period' => 'ခေတ်ကာလ',
                    'discovery' => 'တွေ့ရှိကာလ',
                    'note' => 'မှတ်ချက်',
                    'dimensions' => 'အတိုင်းအတာ',
                    'length' => 'အလျား',
                    'width' => 'အနံ',
                    'height' => 'အမြင့်',
                    'diameter' => 'အချင်း',
                    'weight' => 'အလေးချိန်',
                    'origin' => 'မူလဇာတိ',
                ],
            ],
            'en' => [
                'related' => 'Related exhibits',
                'details' => 'Details',
                'footer' => $admin['en']['brand.alt'],
                'titleSuffix' => '– Exhibit',
                'credit' => $admin['en']['app.footer'],
                'skip' => 'Skip to content',
                'lightbox' => 'Full image',
                'image' => 'Image',
                'pause' => 'Pause slideshow',
                'play' => 'Play slideshow',
                'spec' => [
                    'category' => 'Type',
                    'material' => 'Material',
                    'period' => 'Period',
                    'discovery' => 'Discovery period',
                    'note' => 'Note',
                    'dimensions' => 'Dimensions',
                    'length' => 'Length',
                    'width' => 'Width',
                    'height' => 'Height',
                    'diameter' => 'Diameter',
                    'weight' => 'Weight',
                    'origin' => 'Origin',
                ],
            ],
        ],
    ];
}

function visitor_i18n_json(array $strings): string
{
    $json = json_encode(
        $strings,
        JSON_UNESCAPED_UNICODE
            | JSON_HEX_TAG
            | JSON_HEX_AMP
            | JSON_HEX_APOS
            | JSON_HEX_QUOT
            | JSON_INVALID_UTF8_SUBSTITUTE
    );

    return $json === false ? '{}' : $json;
}
