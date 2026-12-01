<?php declare(strict_types=1);
if (count(get_included_files()) === 1) {
    http_response_code(403);
    exit;
}

const ADMIN_LANGS = ['mm', 'en'];
const ADMIN_DEFAULT_LANG = 'mm';
const ADMIN_LANG_COOKIE = 'admin_lang';

function admin_lang(): string
{
    static $lang = null;
    if ($lang === null) {
        $candidate = $_COOKIE[ADMIN_LANG_COOKIE] ?? '';
        $lang = in_array($candidate, ADMIN_LANGS, true) ? (string) $candidate : ADMIN_DEFAULT_LANG;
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
            'brand.alt' => 'National Museum of Myanmar Yangon',
            'nav.dashboard' => 'Dashboard',
            'nav.exhibits' => 'Exhibits',
            'nav.rooms' => 'Rooms',
            'nav.add' => 'Add',
            'nav.logout' => 'Log out',
            'nav.language' => 'Language',
            'nav.analytics' => 'Analytics',
            'nav.password' => 'Password',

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
            'app.footer' => 'In collaboration with University of Computer Studies (Pyay).',

            'an.title' => 'Visitor analytics',
            'an.subtitle' => 'QR scans and exhibit views',
            'an.range' => 'Date range',
            'an.days_7' => '7 days',
            'an.days_30' => '30 days',
            'an.days_90' => '90 days',
            'an.month_1' => 'January',
            'an.month_2' => 'February',
            'an.month_3' => 'March',
            'an.month_4' => 'April',
            'an.month_5' => 'May',
            'an.month_6' => 'June',
            'an.month_7' => 'July',
            'an.month_8' => 'August',
            'an.month_9' => 'September',
            'an.month_10' => 'October',
            'an.month_11' => 'November',
            'an.month_12' => 'December',
            'an.month_short_1' => 'Jan',
            'an.month_short_2' => 'Feb',
            'an.month_short_3' => 'Mar',
            'an.month_short_4' => 'Apr',
            'an.month_short_5' => 'May',
            'an.month_short_6' => 'Jun',
            'an.month_short_7' => 'Jul',
            'an.month_short_8' => 'Aug',
            'an.month_short_9' => 'Sep',
            'an.month_short_10' => 'Oct',
            'an.month_short_11' => 'Nov',
            'an.month_short_12' => 'Dec',
            'an.views' => 'Views',
            'an.views_note' => 'recorded scans in range',
            'an.exhibits' => 'Exhibits viewed',
            'an.exhibits_note' => 'distinct objects scanned',
            'an.daily' => 'Views per day',
            'an.top' => 'Most viewed exhibits',
            'an.rooms' => 'Views by room',
            'an.col_exhibit' => 'Exhibit',
            'an.col_room' => 'Room',
            'an.col_views' => 'Views',
            'an.unassigned' => 'Unassigned',
            'an.empty' => 'No views recorded yet.',
            'dash.views' => 'Views this week',
            'dash.views_note' => 'QR scans in the last 7 days',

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
            'ex.col_room' => 'Room',
            'ex.room_filter' => 'Filter by room',
            'ex.room_search' => 'Search rooms…',
            'ex.show_more_rooms' => 'Show more rooms',
            'ex.show_fewer_rooms' => 'Show fewer rooms',
            'ex.filter_all' => 'All exhibits',
            'ex.filter_unassigned' => 'Unassigned',
            'ex.col_actions' => 'Actions',
            'ex.empty' => 'No exhibits yet. Add the first one.',
            'ex.empty_filtered' => 'No exhibits found for this filter.',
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
            'msg.required' => 'Required data is missing. Please fill at least one language.',
            'msg.image_required' => 'At least one image is required.',
            'msg.missing' => 'That exhibit no longer exists.',

            'room.title' => 'Rooms',
            'room.total' => ':count total',
            'room.add' => 'Add room',
            'room.search' => 'Search rooms by name…',
            'room.exhibit_count' => 'Exhibits: :count',
            'room.view_exhibits' => 'View exhibits',
            'room.col_name' => 'Name',
            'room.col_mm' => 'မြန်မာ',
            'room.col_actions' => 'Actions',
            'room.empty' => 'No rooms yet. Add the first one.',
            'room.edit' => 'Edit',
            'room.delete' => 'Delete',
            'room.delete_message' => 'Delete ":name"? Exhibits in this room will become unassigned.',
            'room.msg.created' => 'Room created.',
            'room.msg.updated' => 'Room updated.',
            'room.msg.deleted' => 'Room deleted.',
            'room.msg.required' => 'Required data is missing. Please fill at least one language.',
            'room.msg.missing' => 'That room no longer exists.',
            'room.form.name_en' => 'Room name (English)',
            'room.form.name_mm' => 'Room name (မြန်မာ)',
            'room.form.description_en' => 'Room description (English)',
            'room.form.description_mm' => 'Room description (မြန်မာ)',
            'room.form.description_en_placeholder' => 'Briefly describe what visitors will see in this room.',
            'room.form.description_mm_placeholder' => 'ဤအခန်းတွင် ဧည့်သည်များ မြင်ရမည့်အရာကို အကျဉ်း ဖော်ပြပါ။',
            'room.form.create' => 'Create room',
            'room.form.save' => 'Save changes',
            'room.form.not_found' => 'That room no longer exists.',

            'form.name_en' => 'Name',
            'form.name_mm' => 'အမည်',
            'form.section_details' => 'Object details',
            'form.category_en' => 'Type / category',
            'form.period_en' => 'Period',
            'form.material_en' => 'Material',
            'form.discovery_en' => 'Discovery period',
            'form.category_mm' => 'အမျိုးအစား',
            'form.period_mm' => 'ခေတ်ကာလ',
            'form.material_mm' => 'ပြုလုပ်ထားသည့် ပစ္စည်း',
            'form.discovery_mm' => 'တွေ့ရှိကာလ',
            'form.unit' => 'Unit',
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
            'form.origin' => 'Origin',
            'form.origin_mm' => 'မူရင်းဒေသ',
            'form.free_text_hint' => 'Enter the number and choose a unit.',
            'form.free_text_hint_mm' => 'တန်ဖိုး ထည့်ပြီး ယူနစ် ရွေးပါ။',
            'form.required_data' => 'Required data is missing. Please fill at least one language.',
            'form.lang_hint' => 'Add both languages when possible. If one is blank, the other language will be used.',
            'form.custom_hint' => 'Shown on the visitor page under object details. Leave the key blank to skip a row.',
            'form.section_desc' => 'Description',
            'form.description_en' => 'Description',
            'form.description_mm' => 'ဖော်ပြချက်',
            'form.images' => 'Images',
            'form.images_hint' => 'Drag a thumbnail to reorder. The first image is the cover.',
            'form.no_images' => 'No images yet.',
            'form.add_images' => 'Add images',
            'form.images_note' => 'First image becomes the cover. JPEG, PNG, WebP or GIF up to 2 MB.',
            'form.remove' => 'Remove',
            'form.custom' => 'Custom attributes',
            'form.key' => 'Key',
            'form.note' => 'Note',
            'form.note_mm' => 'မှတ်ချက်',
            'form.value_en' => 'Value',
            'form.value_mm' => 'တန်ဖိုး',
            'form.add_attr' => 'Add another attribute',
            'form.room' => 'Room',
            'form.room_none' => 'Unassigned',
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

            'pwd.title' => 'Change password',
            'pwd.subtitle' => 'Update the password for :name.',
            'pwd.current' => 'Current password',
            'pwd.new' => 'New password',
            'pwd.confirm' => 'Confirm new password',
            'pwd.hint' => 'Use at least 8 characters.',
            'pwd.submit' => 'Change password',
            'pwd.changed' => 'Password changed successfully.',
            'pwd.audit' => 'Password changed',
            'pwd.error_required' => 'Enter your current password and the new password twice.',
            'pwd.error_length' => 'The new password must be at least 8 characters.',
            'pwd.error_match' => 'The new passwords do not match.',
            'pwd.error_same' => 'Choose a new password different from the current one.',
            'pwd.error_current' => 'The current password is incorrect.',
            'pwd.error_generic' => 'Could not change the password. Please try again.',

            'qr.title' => 'QR code for exhibit #:id',
            'qr.url' => 'Encoded URL:',
            'qr.copy' => 'Copy URL',
            'qr.copied' => 'Copied',
            'qr.copy_failed' => 'Could not copy. Select the URL and copy it manually.',
            'qr.download' => 'Download PNG',
            'qr.back' => 'Back to list',
            'qr.printed' => 'Print job sent to the default printer.',
            'qr.print' => 'Print QR',
            'qr.print_disabled' => 'Printing is disabled. Enable $enablePrinting in config/config.php when a printer is available.',
            'qr.print_blocked' => 'Allow pop-ups to print the QR code.',
            'qr.invalid' => 'Invalid exhibit ID.',
        ],
        'mm' => [
            'app.title' => 'ပြတိုက် စီမံခန့်ခွဲမှု',
            'brand.alt' => 'မြန်မာနိုင်ငံ အမျိုးသားပြတိုက် (ရန်ကုန်)',
            'nav.dashboard' => 'ပင်မစာမျက်နှာ',
            'nav.exhibits' => 'ပြတိုက်ပစ္စည်းများ',
            'nav.rooms' => 'အခန်းများ',
            'nav.add' => 'ထည့်ရန်',
            'nav.logout' => 'ထွက်ရန်',
            'nav.language' => 'ဘာသာစကား',
            'nav.analytics' => 'ခွဲခြမ်းစိတ်ဖြာမှု',
            'nav.password' => 'စကားဝှက်',

            'dash.welcome' => 'ပြန်လည်ကြိုဆိုပါသည်၊ :name',
            'dash.exhibits' => 'ပြတိုက်ပစ္စည်းများ',
            'dash.exhibits_note' => 'စာရင်းတွင် ရှိသည်',
            'dash.images' => 'ဓာတ်ပုံများ',
            'dash.images_note' => 'ပြတိုက်ပစ္စည်းအားလုံးအတွက်',
            'dash.last_change' => 'နောက်ဆုံး ပြောင်းလဲမှု',
            'dash.last_change_note' => 'နောက်ဆုံး ပြင်ဆင်ချိန်',
            'dash.recent' => 'လတ်တလော လုပ်ဆောင်ချက်များ',
            'dash.no_activity' => 'လုပ်ဆောင်ချက် မရှိသေးပါ။',
            'dash.by' => ':name မှ',
            'app.footer' => 'ကွန်ပျူတာ တက္ကသိုလ် (ပြည်)မှ ပူးပေါင်းဆောင်ရွက်ထားသည်။',

            'an.title' => 'လည်ပတ်သူ ခွဲခြမ်းစိတ်ဖြာမှု',
            'an.subtitle' => 'QR စကင်ဖတ်မှုနှင့် ပစ္စည်းကြည့်ရှုမှုများ',
            'an.range' => 'ရက်စွဲအတိုင်းအတာ',
            'an.days_7' => '၇ ရက်',
            'an.days_30' => '၃၀ ရက်',
            'an.days_90' => '၉၀ ရက်',
            'an.month_1' => 'ဇန်နဝါရီ',
            'an.month_2' => 'ဖေဖော်ဝါရီ',
            'an.month_3' => 'မတ်',
            'an.month_4' => 'ဧပြီ',
            'an.month_5' => 'မေ',
            'an.month_6' => 'ဇွန်',
            'an.month_7' => 'ဇူလိုင်',
            'an.month_8' => 'ဩဂုတ်',
            'an.month_9' => 'စက်တင်ဘာ',
            'an.month_10' => 'အောက်တိုဘာ',
            'an.month_11' => 'နိုဝင်ဘာ',
            'an.month_12' => 'ဒီဇင်ဘာ',
            'an.month_short_1' => 'ဇန်',
            'an.month_short_2' => 'ဖေ',
            'an.month_short_3' => 'မတ်',
            'an.month_short_4' => 'ဧပြီ',
            'an.month_short_5' => 'မေ',
            'an.month_short_6' => 'ဇွန်',
            'an.month_short_7' => 'ဇူ',
            'an.month_short_8' => 'ဩဂု',
            'an.month_short_9' => 'စက်',
            'an.month_short_10' => 'အောက်',
            'an.month_short_11' => 'နို',
            'an.month_short_12' => 'ဒီ',
            'an.views' => 'ကြည့်ရှုမှု',
            'an.views_note' => 'ကာလအတွင်း မှတ်တမ်းတင်ထားသော စကင်ဖတ်မှု',
            'an.exhibits' => 'ကြည့်ရှုထားသော ပြတိုက်ပစ္စည်း',
            'an.exhibits_note' => 'စကင်ဖတ်ထားသော ပစ္စည်းအရေအတွက်',
            'an.daily' => 'နေ့စဉ် ကြည့်ရှုမှု',
            'an.top' => 'အများဆုံး ကြည့်ရှုခံရသော ပြတိုက်ပစ္စည်းများ',
            'an.rooms' => 'အခန်းအလိုက် ကြည့်ရှုမှု',
            'an.col_exhibit' => 'ပြတိုက်ပစ္စည်း',
            'an.col_room' => 'အခန်း',
            'an.col_views' => 'ကြည့်ရှုမှု',
            'an.unassigned' => 'အခန်းမသတ်မှတ်ထားသည်',
            'an.empty' => 'မှတ်တမ်းတင်ထားသော ကြည့်ရှုမှု မရှိသေးပါ။',
            'dash.views' => 'ဤအပတ်အတွင်း ကြည့်ရှုမှု',
            'dash.views_note' => 'ပြီးခဲ့သည့် ၇ ရက်အတွင်း QR စကင်ဖတ်မှု',

            'action.create' => 'ဖန်တီးခဲ့သည်',
            'action.update' => 'ပြင်ဆင်ခဲ့သည်',
            'action.delete' => 'ဖျက်ခဲ့သည်',

            'time.just_now' => 'ယခုလေးတင်',
            'time.minutes' => ':n မိနစ်က',
            'time.hours' => ':n နာရီက',
            'time.days' => ':n ရက်က',

            'ex.title' => 'ပြတိုက်ပစ္စည်းများ',
            'ex.total' => 'စုစုပေါင်း :count',
            'ex.add' => 'ပြတိုက်ပစ္စည်းအသစ် ထည့်ရန်',
            'ex.search' => 'အမည်၊ ခေတ်ကာလဖြင့် ရှာဖွေပါ…',
            'ex.col_name' => 'အမည်',
            'ex.col_mm' => 'မြန်မာ',
            'ex.col_period' => 'ခေတ်ကာလ',
            'ex.col_room' => 'အခန်း',
            'ex.room_filter' => 'အခန်းအလိုက် စစ်ထုတ်ရန်',
            'ex.room_search' => 'အခန်းများ ရှာဖွေပါ…',
            'ex.show_more_rooms' => 'အခန်းများ ထပ်ပြရန်',
            'ex.show_fewer_rooms' => 'အခန်းများ လျှော့ပြရန်',
            'ex.filter_all' => 'ပြတိုက်ပစ္စည်းအားလုံး',
            'ex.filter_unassigned' => 'အခန်းမသတ်မှတ်ထားသည်',
            'ex.col_actions' => 'လုပ်ဆောင်ချက်များ',
            'ex.empty' => 'ပြတိုက်ပစ္စည်း မရှိသေးပါ။ ပထမဆုံးတစ်ခု ထည့်ပါ။',
            'ex.empty_filtered' => 'ဤစစ်ထုတ်မှုတွင် ပြတိုက်ပစ္စည်း မရှိပါ။',
            'ex.edit' => 'ပြင်ဆင်',
            'ex.qr' => 'QR',
            'ex.delete' => 'ဖျက်',
            'ex.delete_title' => 'ပြတိုက်ပစ္စည်း ဖျက်ရန်',
            'ex.delete_message' => '":name" ကို ဖျက်မှာလား။ ပြန်လည် ရယူ၍ မရနိုင်ပါ။',

            'msg.created' => 'ပြတိုက်ပစ္စည်းကို ဖန်တီးပြီးပါပြီ။',
            'msg.updated' => 'ပြတိုက်ပစ္စည်းကို ပြင်ဆင်ပြီးပါပြီ။',
            'msg.deleted' => 'ပြတိုက်ပစ္စည်းကို ဖျက်ပြီးပါပြီ။',
            'msg.invalid' => 'အမည် ထည့်ရန် လိုအပ်ပါသည်။',
            'msg.upload' => 'သိမ်းဆည်းမှု မအောင်မြင်ပါ။ JPEG၊ PNG၊ WebP သို့မဟုတ် GIF (2 MB အောက်) ကို အသုံးပြုပါ။',
            'msg.required' => 'လိုအပ်သော အချက်အလက် ပျောက်နေပါသည်။ ဘာသာတစ်ခုခု ဖြည့်ပါ။',
            'msg.image_required' => 'ဓာတ်ပုံ အနည်းဆုံး ၁ ပုံ ထည့်ရန် လိုအပ်သည်။',
            'msg.missing' => 'ထိုပြတိုက်ပစ္စည်း မရှိတော့ပါ။',

            'room.title' => 'အခန်းများ',
            'room.total' => 'စုစုပေါင်း :count',
            'room.add' => 'အခန်းအသစ် ထည့်ရန်',
            'room.search' => 'အခန်းအမည်ဖြင့် ရှာဖွေပါ…',
            'room.exhibit_count' => 'ပြတိုက်ပစ္စည်း :count ခု',
            'room.view_exhibits' => 'ပြတိုက်ပစ္စည်းများ ကြည့်ရန်',
            'room.col_name' => 'အမည်',
            'room.col_mm' => 'မြန်မာ',
            'room.col_actions' => 'လုပ်ဆောင်ချက်များ',
            'room.empty' => 'အခန်း မရှိသေးပါ။ ပထမဆုံးတစ်ခု ထည့်ပါ။',
            'room.edit' => 'ပြင်ဆင်',
            'room.delete' => 'ဖျက်',
            'room.delete_message' => '":name" ကို ဖျက်မှာလား။ ဤအခန်းရှိ ပြတိုက်ပစ္စည်းများကို ချိတ်ဆက်မှု ဖယ်ရှားမည်။',
            'room.msg.created' => 'အခန်းကို ဖန်တီးပြီးပါပြီ။',
            'room.msg.updated' => 'အခန်းကို ပြင်ဆင်ပြီးပါပြီ။',
            'room.msg.deleted' => 'အခန်းကို ဖျက်ပြီးပါပြီ။',
            'room.msg.required' => 'လိုအပ်သော အချက်အလက် ပျောက်နေပါသည်။ ဘာသာတစ်ခုခု ဖြည့်ပါ။',
            'room.msg.missing' => 'ထိုအခန်း မရှိတော့ပါ။',
            'room.form.name_en' => 'အခန်းအမည် (English)',
            'room.form.name_mm' => 'အခန်းအမည် (မြန်မာ)',
            'room.form.description_en' => 'အခန်း ဖော်ပြချက် (English)',
            'room.form.description_mm' => 'အခန်း ဖော်ပြချက် (မြန်မာ)',
            'room.form.description_en_placeholder' => 'Briefly describe what visitors will see in this room.',
            'room.form.description_mm_placeholder' => 'ဤအခန်းတွင် ဧည့်သည်များ မြင်ရမည့်အရာကို အကျဉ်း ဖော်ပြပါ။',
            'room.form.create' => 'အခန်း ဖန်တီးရန်',
            'room.form.save' => 'ပြောင်းလဲမှုများ သိမ်းရန်',
            'room.form.not_found' => 'ထိုအခန်း မရှိတော့ပါ။',

            'form.name_en' => 'Name',
            'form.name_mm' => 'အမည်',
            'form.section_details' => 'အရာဝတ္တု အချက်အလက်',
            'form.category_en' => 'Type / category',
            'form.period_en' => 'Period',
            'form.material_en' => 'Material',
            'form.discovery_en' => 'Discovery period',
            'form.category_mm' => 'အမျိုးအစား',
            'form.period_mm' => 'ခေတ်ကာလ',
            'form.material_mm' => 'ပြုလုပ်ထားသည့် ပစ္စည်း',
            'form.discovery_mm' => 'တွေ့ရှိကာလ',
            'form.unit' => 'Unit',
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
            'form.origin' => 'Origin',
            'form.origin_mm' => 'မူရင်းဒေသ',
            'form.free_text_hint' => 'Enter the number and choose a unit.',
            'form.free_text_hint_mm' => 'တန်ဖိုး ထည့်ပြီး ယူနစ် ရွေးပါ။',
            'form.required_data' => 'လိုအပ်သော အချက်အလက် ပျောက်နေပါသည်။ ဘာသာတစ်ခုခု ဖြည့်ပါ။',
            'form.lang_hint' => 'နှစ်ဘာသာစလုံး ထည့်ရန် အားပေးပါ။ တစ်ဘာသာ ဗလာဖြစ်ပါက အခြားဘာသာကို အသုံးပြုမည်။',
            'form.custom_hint' => 'ဝင်ရောက်ကြည့်ရှုသူ စာမျက်နှာရှိ ပြတိုက်ပစ္စည်း အချက်အလက်အောက်တွင် ပြသမည်။ ကျော်လွှားရန် ကီးကို ဗလာထားပါ။',
            'form.section_desc' => 'ဖော်ပြချက်',
            'form.description_en' => 'Description',
            'form.description_mm' => 'ဖော်ပြချက်',
            'form.images' => 'ဓာတ်ပုံများ',
            'form.images_hint' => 'အစီအစဉ် ပြောင်းရန် ဓာတ်ပုံကို ဆွဲယူပါ။ ပထမဓာတ်ပုံသည် မျက်နှာဖုံး ဖြစ်သည်။',
            'form.no_images' => 'ဓာတ်ပုံ မရှိသေးပါ။',
            'form.add_images' => 'ဓာတ်ပုံများ ထည့်ရန်',
            'form.images_note' => 'ပထမဓာတ်ပုံသည် မျက်နှာဖုံး ဖြစ်သည်။ JPEG၊ PNG၊ WebP သို့မဟုတ် GIF (2 MB အောက်)။',
            'form.remove' => 'ဖယ်ရှား',
            'form.custom' => 'အပိုဆောင်း အချက်အလက်များ',
            'form.key' => 'ကီး',
            'form.note' => 'Note',
            'form.note_mm' => 'မှတ်ချက်',
            'form.value_en' => 'Value',
            'form.value_mm' => 'တန်ဖိုး',
            'form.add_attr' => 'အချက်အလက် ထပ်ထည့်ရန်',
            'form.room' => 'အခန်း',
            'form.room_none' => 'အခန်းမသတ်မှတ်ထားသည်',
            'form.info' => 'အချက်အလက်',
            'form.id' => 'ID',
            'form.created' => 'ဖန်တီးချိန်',
            'form.updated' => 'ပြင်ဆင်ချိန်',
            'form.create' => 'ပြတိုက်ပစ္စည်း ဖန်တီးရန်',
            'form.save' => 'ပြောင်းလဲမှုများ သိမ်းရန်',
            'form.cancel' => 'ပယ်ဖျက်',
            'form.not_found' => 'ထိုပြတိုက်ပစ္စည်း မရှိတော့ပါ။',
            'form.load_error' => 'ဖောင်ကို မရယူနိုင်ပါ။ ထပ်မံ ကြိုးစားပါ။',

            'confirm.title' => 'အတည်ပြုပါ',
            'confirm.ok' => 'အတည်ပြု',
            'confirm.logout_title' => 'ထွက်ရန်',
            'confirm.logout_message' => 'စီမံခန့်ခွဲမှု စနစ်မှ ထွက်မှာလား။',

            'login.title' => 'ပြတိုက် စီမံခန့်ခွဲမှု',
            'login.subtitle' => 'ပြတိုက်ပစ္စည်းများ စီမံရန် ဝင်ရောက်ပါ။',
            'login.username' => 'အသုံးပြုသူအမည်',
            'login.password' => 'စကားဝှက်',
            'login.submit' => 'ဝင်ရောက်ရန်',
            'login.error_invalid' => 'အသုံးပြုသူအမည် သို့မဟုတ် စကားဝှက် မှားနေသည်။',
            'login.error_role' => 'ဤအကောင့်တွင် စီမံခန့်ခွဲသူ အခွင့်အရေး မရှိပါ။',
            'login.error_locked' => 'မအောင်မြင်သော ကြိုးစားမှု များလွန်းသည်။ :minutes မိနစ်အကြာ ထပ်မံ ကြိုးစားပါ။',

            'pwd.title' => 'စကားဝှက် ပြောင်းလဲရန်',
            'pwd.subtitle' => ':name အတွက် စကားဝှက်ကို ပြောင်းလဲပါ။',
            'pwd.current' => 'လက်ရှိ စကားဝှက်',
            'pwd.new' => 'စကားဝှက်အသစ်',
            'pwd.confirm' => 'စကားဝှက်အသစ် ပြန်လည်အတည်ပြုပါ',
            'pwd.hint' => 'အနည်းဆုံး စာလုံး ၈ လုံး သုံးပါ။',
            'pwd.submit' => 'စကားဝှက် ပြောင်းလဲရန်',
            'pwd.changed' => 'စကားဝှက် အောင်မြင်စွာ ပြောင်းလဲပြီးပါသည်။',
            'pwd.audit' => 'စကားဝှက် ပြောင်းလဲပြီး',
            'pwd.error_required' => 'လက်ရှိ စကားဝှက်နှင့် စကားဝှက်အသစ်ကို နှစ်ကြိမ် ထည့်ပါ။',
            'pwd.error_length' => 'စကားဝှက်အသစ်သည် အနည်းဆုံး စာလုံး ၈ လုံး ရှိရပါမည်။',
            'pwd.error_match' => 'စကားဝှက်အသစ်များ မကိုက်ညီပါ။',
            'pwd.error_same' => 'လက်ရှိ စကားဝှက်နှင့် မတူသော အသစ်တစ်ခု ရွေးပါ။',
            'pwd.error_current' => 'လက်ရှိ စကားဝှက် မမှန်ပါ။',
            'pwd.error_generic' => 'စကားဝှက် မပြောင်းလဲနိုင်ပါ။ ထပ်မံကြိုးစားပါ။',

            'qr.title' => 'ပြတိုက်ပစ္စည်း #:id အတွက် QR ကုဒ်',
            'qr.url' => 'ကုဒ်ဖြစ်သော URL:',
            'qr.copy' => 'URL ကူးယူရန်',
            'qr.copied' => 'ကူးယူပြီး',
            'qr.copy_failed' => 'ကူးယူမရပါ။ URL ကို ကိုယ်တိုင်ရွေး၍ ကူးယူပါ။',
            'qr.download' => 'PNG ဒေါင်းလုဒ်',
            'qr.back' => 'စာရင်းသို့ ပြန်သွား',
            'qr.printed' => 'ပုံနှိပ်လုပ်ငန်း ပုံနှိပ်စက်သို့ ပို့ပြီးပါပြီ။',
            'qr.print' => 'QR ပုံနှိပ်ရန်',
            'qr.print_disabled' => 'ပုံနှိပ်ခြင်း ပိတ်ထားသည်။ ပုံနှိပ်စက်ရရှိပါက config/config.php တွင် $enablePrinting ကို ဖွင့်ပါ။',
            'qr.print_blocked' => 'QR ကုဒ်ပုံနှိပ်ရန် pop-up များကို ခွင့်ပြုပါ။',
            'qr.invalid' => 'ပြတိုက်ပစ္စည်း ID မမှန်ပါ။',
        ],
    ];

    return $strings;
}

function t_for(string $lang, string $key, array $replace = []): string
{
    $strings = admin_strings();
    if (!in_array($lang, ADMIN_LANGS, true)) {
        $lang = ADMIN_DEFAULT_LANG;
    }
    $text = $strings[$lang][$key] ?? $strings['en'][$key] ?? $key;

    foreach ($replace as $name => $value) {
        $text = str_replace(':' . $name, (string) $value, $text);
    }

    return $text;
}

/**
 * @param array<string, string|int> $replace
 */
function t(string $key, array $replace = []): string
{
    return t_for(admin_lang(), $key, $replace);
}

function localized_digits(string $value): string
{
    if (admin_lang() !== 'mm') {
        return $value;
    }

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
    ]);
}

function localized_date(string $date, bool $withYear = false, bool $shortMonth = false): string
{
    $timestamp = strtotime($date);
    if ($timestamp === false) {
        return localized_digits($date);
    }

    $monthKey = $shortMonth ? 'an.month_short_' : 'an.month_';
    $text = localized_digits((string) (int) date('j', $timestamp)) . ' ' . t($monthKey . (int) date('n', $timestamp));

    return $withYear ? $text . ' ' . localized_digits((string) (int) date('Y', $timestamp)) : $text;
}

function localized_name(string $name, ?string $nameMm): string
{
    $en = trim($name);
    $mm = trim((string) $nameMm);

    if (admin_lang() === 'mm' && $mm !== '') {
        return $mm;
    }

    return $en !== '' ? $en : $mm;
}

function localized_room_name(string $name, ?string $nameMm): string
{
    return localized_name($name, $nameMm);
}
