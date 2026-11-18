<?php declare(strict_types=1);
if (count(get_included_files()) === 1) { http_response_code(403); exit; }

const ADMIN_LANGS = ['mm', 'en'];
const ADMIN_DEFAULT_LANG = 'mm';
const ADMIN_LANG_COOKIE = 'admin_lang';

function admin_lang(): string
{
    static $lang = null;
    if ($lang === null) {
        $candidate = $_COOKIE[ADMIN_LANG_COOKIE] ?? '';
        $lang = in_array($candidate, ADMIN_LANGS, true) ? (string)$candidate : ADMIN_DEFAULT_LANG;
    }
    return $lang;
}

/**
 * @return array<string, array<string, string>>
 */
function admin_strings(): array
{
    static $strings = null;
    if ($strings !== null) {
        return $strings;
    }

    $strings = [
        'en' => [
            'app.title' => 'Museum Admin',
            'nav.dashboard' => 'Dashboard',
            'nav.exhibits' => 'Exhibits',
            'nav.add' => 'Add exhibit',
            'nav.logout' => 'Log out',
            'nav.language' => 'Language',

            'dash.welcome' => 'Welcome back, :name',
            'dash.exhibits' => 'Exhibits',
            'dash.exhibits_note' => 'in the catalogue',
            'dash.images' => 'Images',
            'dash.images_note' => 'across all exhibits',
            'dash.last_change' => 'Last change',
            'dash.last_change_note' => 'most recent edit',
            'dash.recent' => 'Recent activity',
            'dash.no_activity' => 'No activity yet.',
            'dash.by' => 'by :name',

            'action.create' => 'Created',
            'action.update' => 'Updated',
            'action.delete' => 'Deleted',

            'time.just_now' => 'just now',
            'time.minutes' => ':n min ago',
            'time.hours' => ':n h ago',
            'time.days' => ':n d ago',

            'ex.title' => 'Exhibits',
            'ex.total' => ':count total',
            'ex.add' => 'Add exhibit',
            'ex.search' => 'Search exhibits by name, period…',
            'ex.col_name' => 'Name',
            'ex.col_mm' => 'မြန်မာ',
            'ex.col_period' => 'Period',
            'ex.col_actions' => 'Actions',
            'ex.empty' => 'No exhibits yet. Add the first one.',
            'ex.edit' => 'Edit',
            'ex.qr' => 'QR',
            'ex.delete' => 'Delete',
            'ex.delete_title' => 'Delete exhibit',
            'ex.delete_message' => 'Delete ":name"? This cannot be undone.',

            'msg.created' => 'Exhibit created.',
            'msg.updated' => 'Exhibit updated.',
            'msg.deleted' => 'Exhibit deleted.',
            'msg.invalid' => 'Name is required.',
            'msg.upload' => 'Save failed. Use a JPEG, PNG, WebP or GIF up to 2 MB.',
            'msg.required' => 'Title and description are required in both languages.',
            'msg.image_required' => 'At least one image is required.',
            'msg.missing' => 'That exhibit no longer exists.',

            'form.name_en' => 'Name (English)',
            'form.name_mm' => 'Name (မြန်မာ)',
            'form.section_details' => 'Object details / အရာဝတ္တု အချက်အလက်',
            'form.material_en' => 'Material (English)',
            'form.category_en' => 'Type / category (English)',
            'form.period_en' => 'Period (English)',
            'form.discovery_en' => 'Discovery period (English)',
            'form.material_mm' => 'Material (မြန်မာ)',
            'form.category_mm' => 'Type / category (မြန်မာ)',
            'form.period_mm' => 'Period (မြန်မာ)',
            'form.discovery_mm' => 'Discovery period (မြန်မာ)',
            'form.length' => 'Length',
            'form.length_mm' => 'အလျား',
            'form.width' => 'Width',
            'form.width_mm' => 'အနံ',
            'form.height' => 'Height',
            'form.height_mm' => 'အမြင့်',
            'form.diameter' => 'Diameter',
            'form.diameter_mm' => 'အချင်း',
            'form.weight' => 'Weight',
            'form.weight_mm' => 'အလေးချိန်',
            'form.origin' => 'Origin (English)',
            'form.origin_mm' => 'Origin (မြန်မာ)',
            'form.free_text_hint' => 'Free text — write the value with its unit, e.g. "12 cm".',
            'form.free_text_hint_mm' => 'စာသား လွတ်နေရာ — ယူနစ် ပါဝင်အောင် ရေးပါ၊ ဥပမာ "၁၂ စင်တီမီတာ"။',
            'form.custom_hint' => 'Shown on the visitor page under object details. Leave the key blank to skip a row.',
            'form.section_desc' => 'Description',
            'form.description_en' => 'Description (English)',
            'form.description_mm' => 'Description (မြန်မာ)',
            'form.images' => 'Images',
            'form.images_hint' => 'Drag a thumbnail to reorder. The first image is the cover.',
            'form.no_images' => 'No images yet.',
            'form.add_images' => 'Add images',
            'form.images_note' => 'First image becomes the cover. JPEG, PNG, WebP or GIF up to 2 MB.',
            'form.remove' => 'Remove',
            'form.custom' => 'Custom attributes',
            'form.key' => 'Key',
            'form.note' => 'Note (English)',
            'form.note_mm' => 'Note (မြန်မာ)',
            'form.value_en' => 'Value (English)',
            'form.value_mm' => 'Value (မြန်မာ)',
            'form.add_attr' => 'Add another attribute',
            'form.info' => 'Info',
            'form.id' => 'ID',
            'form.created' => 'Created',
            'form.updated' => 'Updated',
            'form.create' => 'Create exhibit',
            'form.save' => 'Save changes',
            'form.cancel' => 'Cancel',
            'form.not_found' => 'That exhibit no longer exists.',
            'form.load_error' => 'Could not load the form. Please try again.',

            'confirm.title' => 'Please confirm',
            'confirm.ok' => 'Confirm',
            'confirm.logout_title' => 'Log out',
            'confirm.logout_message' => 'Log out of the admin panel?',

            'login.title' => 'Museum Admin',
            'login.subtitle' => 'Sign in to manage exhibits.',
            'login.username' => 'Username',
            'login.password' => 'Password',
            'login.submit' => 'Log in',
            'login.error_invalid' => 'Invalid credentials',
            'login.error_role' => 'This account does not have admin access.',
            'login.error_locked' => 'Too many failed attempts. Try again in :minutes minute(s).',

            'qr.title' => 'QR code for exhibit #:id',
            'qr.url' => 'Encoded URL:',
            'qr.download' => 'Download PNG',
            'qr.back' => 'Back to list',
            'qr.printed' => 'Print job sent to the default printer.',
            'qr.invalid' => 'Invalid exhibit ID.',
        ],
        'mm' => [
            'app.title' => 'ပြတိုက် စီမံခန့်ခွဲမှု',
            'nav.dashboard' => 'ပင်မစာမျက်နှာ',
            'nav.exhibits' => 'ပြပွဲပစ္စည်းများ',
            'nav.add' => 'ပစ္စည်းအသစ် ထည့်ရန်',
            'nav.logout' => 'ထွက်ရန်',
            'nav.language' => 'ဘာသာစကား',

            'dash.welcome' => 'ပြန်လည်ကြိုဆိုပါသည်၊ :name',
            'dash.exhibits' => 'ပြပွဲပစ္စည်းများ',
            'dash.exhibits_note' => 'စာရင်းတွင် ရှိသည်',
            'dash.images' => 'ဓာတ်ပုံများ',
            'dash.images_note' => 'ပစ္စည်းအားလုံးအတွက်',
            'dash.last_change' => 'နောက်ဆုံး ပြောင်းလဲမှု',
            'dash.last_change_note' => 'နောက်ဆုံး ပြင်ဆင်ချိန်',
            'dash.recent' => 'လတ်တလော လုပ်ဆောင်ချက်များ',
            'dash.no_activity' => 'လုပ်ဆောင်ချက် မရှိသေးပါ။',
            'dash.by' => ':name မှ',

            'action.create' => 'ဖန်တီးခဲ့သည်',
            'action.update' => 'ပြင်ဆင်ခဲ့သည်',
            'action.delete' => 'ဖျက်ခဲ့သည်',

            'time.just_now' => 'ယခုလေးတင်',
            'time.minutes' => ':n မိနစ်က',
            'time.hours' => ':n နာရီက',
            'time.days' => ':n ရက်က',

            'ex.title' => 'ပြပွဲပစ္စည်းများ',
            'ex.total' => 'စုစုပေါင်း :count',
            'ex.add' => 'ပစ္စည်းအသစ် ထည့်ရန်',
            'ex.search' => 'အမည်၊ ကာလဖြင့် ရှာဖွေပါ…',
            'ex.col_name' => 'အမည်',
            'ex.col_mm' => 'မြန်မာ',
            'ex.col_period' => 'ကာလ',
            'ex.col_actions' => 'လုပ်ဆောင်ချက်များ',
            'ex.empty' => 'ပြပွဲပစ္စည်း မရှိသေးပါ။ ပထမဆုံးတစ်ခု ထည့်ပါ။',
            'ex.edit' => 'ပြင်ဆင်',
            'ex.qr' => 'QR',
            'ex.delete' => 'ဖျက်',
            'ex.delete_title' => 'ပစ္စည်း ဖျက်ရန်',
            'ex.delete_message' => '":name" ကို ဖျက်မှာလား။ ပြန်လည် ရယူ၍ မရနိုင်ပါ။',

            'msg.created' => 'ပစ္စည်းကို ဖန်တီးပြီးပါပြီ။',
            'msg.updated' => 'ပစ္စည်းကို ပြင်ဆင်ပြီးပါပြီ။',
            'msg.deleted' => 'ပစ္စည်းကို ဖျက်ပြီးပါပြီ။',
            'msg.invalid' => 'အမည် ထည့်ရန် လိုအပ်ပါသည်။',
            'msg.upload' => 'သိမ်းဆည်းမှု မအောင်မြင်ပါ။ JPEG၊ PNG၊ WebP သို့မဟုတ် GIF (2 MB အောက်) ကို အသုံးပြုပါ။',
            'msg.required' => 'ခေါင်းစဉ်နှင့် အကြောင်းအရာကို ဘာသာစုံ ဖြည့်ရန် လိုအပ်သည်။',
            'msg.image_required' => 'ဓာတ်ပုံ အနည်းဆုံး ၁ ပုံ ထည့်ရန် လိုအပ်သည်။',
            'msg.missing' => 'ထိုပစ္စည်း မရှိတော့ပါ။',

            'form.name_en' => 'အမည် (English)',
            'form.name_mm' => 'အမည် (မြန်မာ)',
            'form.section_details' => 'အရာဝတ္တု အချက်အလက်',
            'form.material_en' => 'ပစ္စည်း (English)',
            'form.category_en' => 'အမျိုးအစား (English)',
            'form.period_en' => 'ကာလ (English)',
            'form.discovery_en' => 'တွေ့ရှိကာလ (English)',
            'form.material_mm' => 'ပစ္စည်း (မြန်မာ)',
            'form.category_mm' => 'အမျိုးအစား (မြန်မာ)',
            'form.period_mm' => 'ကာလ (မြန်မာ)',
            'form.discovery_mm' => 'တွေ့ရှိကာလ (မြန်မာ)',
            'form.length' => 'Length',
            'form.length_mm' => 'အလျား',
            'form.width' => 'Width',
            'form.width_mm' => 'အနံ',
            'form.height' => 'Height',
            'form.height_mm' => 'အမြင့်',
            'form.diameter' => 'Diameter',
            'form.diameter_mm' => 'အချင်း',
            'form.weight' => 'Weight',
            'form.weight_mm' => 'အလေးချိန်',
            'form.origin' => 'မူရင်းဒေသ (English)',
            'form.origin_mm' => 'မူရင်းဒေသ (မြန်မာ)',
            'form.free_text_hint' => 'Free text — write the value with its unit, e.g. "12 cm".',
            'form.free_text_hint_mm' => 'စာသား လွတ်နေရာ — ယူနစ် ပါဝင်အောင် ရေးပါ၊ ဥပမာ "၁၂ စင်တီမီတာ"။',
            'form.custom_hint' => 'ဝင်ရောက်ကြည့်ရှုသူ စာမျက်နှာရှိ အရာဝတ္တု အချက်အလက် အောက်တွင် ပြသမည်။ ကျော်လွှားရန် အမည်ကို ဗလာထားပါ။',            'form.section_desc' => 'ဖော်ပြချက်',
            'form.description_en' => 'ဖော်ပြချက် (English)',
            'form.description_mm' => 'ဖော်ပြချက် (မြန်မာ)',
            'form.images' => 'ဓာတ်ပုံများ',
            'form.images_hint' => 'အစီအစဉ် ပြောင်းရန် ဓာတ်ပုံကို ဆွဲယူပါ။ ပထမဓာတ်ပုံသည် မျက်နှာဖုံး ဖြစ်သည်။',
            'form.no_images' => 'ဓာတ်ပုံ မရှိသေးပါ။',
            'form.add_images' => 'ဓာတ်ပုံများ ထည့်ရန်',
            'form.images_note' => 'ပထမဓာတ်ပုံသည် မျက်နှာဖုံး ဖြစ်သည်။ JPEG၊ PNG၊ WebP သို့မဟုတ် GIF (2 MB အောက်)။',
            'form.remove' => 'ဖယ်ရှား',
            'form.custom' => 'အပိုဆောင်း အချက်အလက်များ',
            'form.key' => 'အမည်',
            'form.note' => 'မှတ်ချက် (English)',
            'form.note_mm' => 'မှတ်ချက် (မြန်မာ)',
            'form.value_en' => 'တန်ဖိုး (English)',
            'form.value_mm' => 'တန်ဖိုး (မြန်မာ)',
            'form.add_attr' => 'အချက်အလက် ထပ်ထည့်ရန်',
            'form.info' => 'အချက်အလက်',
            'form.id' => 'ID',
            'form.created' => 'ဖန်တီးချိန်',
            'form.updated' => 'ပြင်ဆင်ချိန်',
            'form.create' => 'ပစ္စည်း ဖန်တီးရန်',
            'form.save' => 'ပြောင်းလဲမှုများ သိမ်းရန်',
            'form.cancel' => 'ပယ်ဖျက်',
            'form.not_found' => 'ထိုပစ္စည်း မရှိတော့ပါ။',
            'form.load_error' => 'ဖောင်ကို မရယူနိုင်ပါ။ ထပ်မံ ကြိုးစားပါ။',

            'confirm.title' => 'အတည်ပြုပါ',
            'confirm.ok' => 'အတည်ပြု',
            'confirm.logout_title' => 'ထွက်ရန်',
            'confirm.logout_message' => 'စီမံခန့်ခွဲမှု စနစ်မှ ထွက်မှာလား။',

            'login.title' => 'ပြတိုက် စီမံခန့်ခွဲမှု',
            'login.subtitle' => 'ပြပွဲပစ္စည်းများ စီမံရန် ဝင်ရောက်ပါ။',
            'login.username' => 'အသုံးပြုသူအမည်',
            'login.password' => 'စကားဝှက်',
            'login.submit' => 'ဝင်ရောက်ရန်',
            'login.error_invalid' => 'အသုံးပြုသူအမည် သို့မဟုတ် စကားဝှက် မှားနေသည်။',
            'login.error_role' => 'ဤအကောင့်တွင် စီမံခန့်ခွဲသူ အခွင့်အရေး မရှိပါ။',
            'login.error_locked' => 'မအောင်မြင်သော ကြိုးစားမှု များလွန်းသည်။ :minutes မိနစ်အကြာ ထပ်မံ ကြိုးစားပါ။',

            'qr.title' => 'ပစ္စည်း #:id အတွက် QR ကုဒ်',
            'qr.url' => 'ကုဒ်ဖြစ်သော URL:',
            'qr.download' => 'PNG ဒေါင်းလုဒ်',
            'qr.back' => 'စာရင်းသို့ ပြန်သွား',
            'qr.printed' => 'ပုံနှိပ်လုပ်ငန်း ပုံနှိပ်စက်သို့ ပို့ပြီးပါပြီ။',
            'qr.invalid' => 'ပစ္စည်း ID မမှန်ပါ။',
        ],
    ];

    return $strings;
}

/**
 * @param array<string, string|int> $replace
 */
function t(string $key, array $replace = []): string
{
    $strings = admin_strings();
    $lang = admin_lang();
    $text = $strings[$lang][$key] ?? $strings['en'][$key] ?? $key;

    foreach ($replace as $name => $value) {
        $text = str_replace(':' . $name, (string)$value, $text);
    }

    return $text;
}
