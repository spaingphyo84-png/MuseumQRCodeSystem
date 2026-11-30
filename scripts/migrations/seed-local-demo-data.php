<?php declare(strict_types=1);

require_once __DIR__ . '/../../config/config.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be run from the command line.\n");
}

$pdo = new PDO(
    "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
    $DB_USER,
    $DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

function quote_identifier(string $name): string
{
    return '`' . str_replace('`', '``', $name) . '`';
}

function upsert_row(PDO $pdo, string $table, array $row): int
{
    $columns = array_keys($row);
    $quoted = array_map('quote_identifier', $columns);
    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
    $updates = [];
    foreach ($columns as $column) {
        if ($column === 'id') {
            continue;
        }
        $identifier = quote_identifier($column);
        $updates[] = $identifier . ' = new.' . $identifier;
    }
    $sql = 'INSERT INTO ' . quote_identifier($table)
        . ' (' . implode(', ', $quoted) . ')'
        . ' VALUES (' . $placeholders . ') AS new'
        . ' ON DUPLICATE KEY UPDATE ' . implode(', ', $updates);
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_values($row));
    return $stmt->rowCount();
}

function apply_rows(PDO $pdo, string $table, array $rows): array
{
    $stats = ['inserted' => 0, 'updated' => 0, 'unchanged' => 0];
    foreach ($rows as $row) {
        $result = upsert_row($pdo, $table, $row);
        if ($result === 1) {
            $stats['inserted']++;
        } elseif ($result >= 2) {
            $stats['updated']++;
        } else {
            $stats['unchanged']++;
        }
    }
    return $stats;
}

function print_stats(string $label, array $stats): void
{
    echo $label . ': '
        . $stats['inserted'] . ' inserted, '
        . $stats['updated'] . ' updated, '
        . $stats['unchanged'] . ' unchanged.' . PHP_EOL;
}

$rooms = [
    [
        'id' => 1,
        'name' => 'Min A Khan Taw Pya Khan',
        'name_mm' => 'မင်းခမ်းတော် ပြခန်း',
        'description' => 'A devotional gallery presenting gilded, sandstone, and preaching Buddha images from the Bagan period, with donor records that trace their provenance.',
        'description_mm' => 'ရွှေချထားသော၊ သဲကျောက်ဖြင့် ပြုလုပ်ထားသော နှင့် တရားဟောနေသော ဗုဒ္ဓရုပ်ပွားတော်များကို ပုဂံခေတ်မှ လှူဒါန်းမှုမှတ်တမ်းများနှင့်အတူ ပြသထားပါသည်။',
    ],
    [
        'id' => 2,
        'name' => 'A Sin Ta Sar Pya Khan',
        'name_mm' => 'အဆင်တန်ဆာပြခန်း',
        'description' => 'A decorative arts gallery of standing Buddha sculpture, floral ornament studies, and a gilded lotus offering bowl, highlighting court craftsmanship and ritual objects.',
        'description_mm' => 'ရပ်တော်မူ ဗုဒ္ဓရုပ်ပွားတော်၊ ပန်းပုံအလှဆင်လက်ရာများနှင့် ရွှေချထားသော ပန်းကုံးလှူတော်ခွက်တို့ဖြင့် တန်ဆာဆင်အနုပညာနှင့် ဘာသာရေးသုံးပစ္စည်းများကို ပြသထားပါသည်။',
    ],
];

$exhibits = [
    [
        'id' => 1,
        'name' => 'Golden Buddha',
        'name_mm' => 'ရွှေဗုဒ္ဓရုပ်ပွားတော်',
        'description' => "This gilded seated Buddha image represents the refined devotional sculpture associated with the Bagan period. The calm expression, balanced posture, and gold-covered surface were intended to inspire respect and concentration in a place of worship. Preserved in the royal gallery, it also helps visitors understand how Buddhist imagery continued to shape Myanmar's artistic language across later dynasties.",
        'description_mm' => 'ဤရွှေချထားသော ထိုင်တော်မူ ဗုဒ္ဓရုပ်ပွားတော်သည် ပုဂံခေတ်၏ ချောမွေ့သော ဘာသာရေး ပန်းပုရိုးရာကို ကိုယ်စားပြုသည်။ ငြိမ်းချမ်းသော အမူအရာ၊ မျှတသော ကိုယ်ဟန်နှင့် ရွှေချထားသော မျက်နှာပြင်တို့က ဘုရားကျောင်းတွင် ကိုင်းရှိုင်းမှုနှင့် စိတ်တည်ငြိမ်မှုကို ဖြစ်ပေးရန် ရည်ရွယ်ခဲ့သည်။ မင်းခမ်းတော် ပြခန်းတွင် ထားရှိသော ဤရုပ်တော်က နောက်ပိုင်း မင်းဆက်များတွင်လည်း ဗုဒ္ဓဘာသာ ပုံဖော်မှုက မြန်မာ့အနုပညာကို ဆက်လက်လွှမ်းမိုးခဲ့ပုံကို လေ့လာနိုင်စေသည်။',
        'room_id' => 1,
        'historical_period' => 'Bagan Period',
        'historical_period_mm' => 'ပုဂံခေတ်',
        'material' => 'Gold',
        'material_mm' => 'ရွှေ',
        'category' => 'Sculpture',
        'category_mm' => 'ပန်းပု',
        'discovery_period' => 'Bagan',
        'discovery_period_mm' => 'ပုဂံ',
        'length' => '18 cm',
        'length_mm' => '၁၈ စင်တီမီတာ',
        'width' => '12 cm',
        'width_mm' => '၁၂ စင်တီမီတာ',
        'height' => '32 cm',
        'height_mm' => '၃၂ စင်တီမီတာ',
        'diameter' => null,
        'diameter_mm' => null,
        'weight' => '2.4 kg',
        'weight_mm' => '၂.၄ ကီလိုဂရမ်',
        'origin' => 'Bagan, Myanmar',
        'note' => '_recorded as a royal donation_',
        'note_mm' => 'မင်းမှုတော်မှတ်တမ်းအဖြစ် မှတ်သားထားသည်။',
        'image_path' => 'demo_ex_main_1.jpg',
        'extra_attributes' => null,
    ],
    [
        'id' => 2,
        'name' => 'Sandstone Buddha',
        'name_mm' => 'သဲကျောက်ဗုဒ္ဓရုပ်တော်',
        'description' => "Carved from sandstone, this Buddha image reflects the early sculptural style of the Pyu period. Its restrained modelling and simple outlines show how local artists adapted Buddhist subjects into a distinct regional vocabulary. The object is an important reference point for comparing Pyu craftsmanship with the styles that developed in later Bagan workshops.",
        'description_mm' => 'သဲကျောက်ဖြင့် ထုဆစ်ထားသော ဤဗုဒ္ဓရုပ်တော်သည် ပျူခေတ်၏ စောစီးသော ပန်းပုပုံစံကို ထင်ဟပ်သည်။ ရိုးရှင်းသော မျဉ်းဖြောင့်များနှင့် ထိန်းအုပ်ထားသော ပုံဖော်မှုက ဒေသခံ ပန်းပုဆရာများ ဗုဒ္ဓဘာသာ အကြောင်းအရာများကို မိမိဒေသဆန်သော ပုံစံသို့ ပြောင်းလဲခဲ့ပုံကို ပြသသည်။ နောက်ပိုင်း ပုဂံခေတ် အလုပ်ရုံများ၏ ပုံစံများနှင့် နှိုင်းယှဉ်လေ့လာရန် ဤပစ္စည်းသည် အရေးကြီးသော ကိုးကားချက်တစ်ခု ဖြစ်သည်။',
        'room_id' => 1,
        'historical_period' => 'Pyu Period',
        'historical_period_mm' => 'ပျူခေတ်',
        'material' => 'Sandstone',
        'material_mm' => 'သဲကျောက်',
        'category' => 'Sculpture',
        'category_mm' => 'ပန်းပု',
        'discovery_period' => 'Srikshetra',
        'discovery_period_mm' => 'သရေခေတ္တရာ',
        'length' => '22 cm',
        'length_mm' => '၂၂ စင်တီမီတာ',
        'width' => '15 cm',
        'width_mm' => '၁၅ စင်တီမီတာ',
        'height' => '41 cm',
        'height_mm' => '၄၁ စင်တီမီတာ',
        'diameter' => '',
        'diameter_mm' => '',
        'weight' => '6.1 kg',
        'weight_mm' => '၆.၁ ကီလိုဂရမ်',
        'origin' => 'Srikshetra, Myanmar',
        'note' => 'Found near the ancient city wall.',
        'note_mm' => 'ရှေးမြို့ရိုးအနီးမှ တွေ့ရှိခဲ့သည်။',
        'image_path' => 'demo_rel_1.jpg',
        'extra_attributes' => null,
    ],
    [
        'id' => 3,
        'name' => 'Buddha Preaching',
        'name_mm' => 'တရားဟောတော်မူနေသော ဗုဒ္ဓရုပ်တော်',
        'description' => "This bronze image shows the Buddha teaching the Dhamma to his followers. The gesture of teaching and the attentive assembly are rendered with careful detail, making the scene easy to read even at a distance. Cast metal sculpture of this kind allowed devotional images to be produced, carried, and installed in different sacred settings.",
        'description_mm' => 'ဤကြေးရုပ်တော်သည် မြတ်စွာဘုရား တပည့်သားများအား တရားဟောတော်မူသည့် အခြေအနေကို ဖော်ပြသည်။ ဟောပြောသည့် လက်ဟန်နှင့် နားထောင်နေသော အုပ်စုကို အသေးစိတ် ပုံဖော်ထားသဖြင့် အဝေးမှနေ၍ပင် ဇာတ်လမ်းကို နားလည်နိုင်သည်။ ဤကဲ့သို့ သတ္တုဖြင့် ပြုလုပ်သော ရုပ်တော်များကို ကိုးကွယ်ရန်၊ သယ်ဆောင်ရန်နှင့် သီးခြား ဘာသာရေးနေရာများတွင် တပ်ဆင်ရန် အသုံးပြုနိုင်ခဲ့သည်။',
        'room_id' => 1,
        'historical_period' => 'Inwa Period',
        'historical_period_mm' => 'အင်းဝခေတ်',
        'material' => 'Bronze',
        'material_mm' => 'ကြေး',
        'category' => 'Sculpture',
        'category_mm' => 'ပန်းပု',
        'discovery_period' => 'Inwa',
        'discovery_period_mm' => 'အင်းဝ',
        'length' => '25 cm',
        'length_mm' => '၂၅ စင်တီမီတာ',
        'width' => '18 cm',
        'width_mm' => '၁၈ စင်တီမီတာ',
        'height' => '36 cm',
        'height_mm' => '၃၆ စင်တီမီတာ',
        'diameter' => '',
        'diameter_mm' => '',
        'weight' => '5.8 kg',
        'weight_mm' => '၅.၈ ကီလိုဂရမ်',
        'origin' => 'Inwa, Myanmar',
        'note' => 'Cast in the Ava court workshop.',
        'note_mm' => 'အင်းဝနန်းတွင်း အလုပ်ရုံတွင် သွန်းလုပ်ခဲ့သည်။',
        'image_path' => 'demo_rel_2.jpg',
        'extra_attributes' => null,
    ],
    [
        'id' => 4,
        'name' => 'Standing Buddha',
        'name_mm' => 'ရပ်တော်မူနေသော ဗုဒ္ဓရုပ်တော်',
        'description' => "This teak standing Buddha comes from the late Mandalay period, when woodcarving remained a major medium for Buddhist images. The tall upright form emphasizes discipline and calm, while the warm grain of the teak gives the figure a gentle presence. Its scale and material offer a useful contrast with stone and metal Buddhas displayed elsewhere in the gallery.",
        'description_mm' => 'ဤသစ်ကျားသား ရပ်တော်မူ ဗုဒ္ဓရုပ်တော်သည် မန္တလေးခေတ်နှောင်းပိုင်းမှ ဖြစ်ပြီး ထိုအချိန်က သစ်ထုဆစ်မှုသည် ဗုဒ္ဓရုပ်ပွားတော်များအတွက် အဓိက ကြားခံတစ်ခု ဖြစ်နေဆဲ ဖြစ်သည်။ မတ်တပ်ရပ်နေသော ရုပ်လုံးက စည်းကမ်းနှင့် ငြိမ်းချမ်းမှုကို အလေးပေးထားပြီး သစ်ကျား၏ နွေးထွေးသော အစင်းက ရုပ်တော်အား နူးညံ့သော အထွာကို ပေးသည်။ ၎င်း၏ အရွယ်အစားနှင့် ပစ္စည်းက ပြခန်းတွင်းရှိ ကျောက်နှင့် ကြေးရုပ်တော်များနှင့် ယှဉ်ကြည့်ရန် အသုံးဝင်သော နှိုင်းယှဉ်ချက်တစ်ခု ဖြစ်သည်။',
        'room_id' => 2,
        'historical_period' => 'Mandalay Period',
        'historical_period_mm' => 'မန္တလေးခေတ်',
        'material' => 'Teak wood',
        'material_mm' => 'သစ်ကျား',
        'category' => 'Sculpture',
        'category_mm' => 'ပန်းပု',
        'discovery_period' => 'Mandalay',
        'discovery_period_mm' => 'မန္တလေး',
        'length' => '20 cm',
        'length_mm' => '၂၀ စင်တီမီတာ',
        'width' => '14 cm',
        'width_mm' => '၁၄ စင်တီမီတာ',
        'height' => '58 cm',
        'height_mm' => '၅၈ စင်တီမီတာ',
        'diameter' => '',
        'diameter_mm' => '',
        'weight' => '4.3 kg',
        'weight_mm' => '၄.၃ ကီလိုဂရမ်',
        'origin' => 'Mandalay, Myanmar',
        'note' => 'Traces of original lacquer remain.',
        'note_mm' => 'မူရင်း သားရေသုတ်လွှာ အကြွင်းအကျန် ကျန်ရှိသည်။',
        'image_path' => 'demo_rel_3.jpg',
        'extra_attributes' => null,
    ],
    [
        'id' => 5,
        'name' => 'Traditional ornamental flower design',
        'name_mm' => 'မုနောလင်ပန်း',
        'description' => "This floral ornament reflects the refined decorative tradition of the Konbaung palace. Made with gold leaf, it was used to enrich architectural surfaces and ceremonial objects, where repetition of natural forms suggested prosperity and good fortune. Today it is displayed as evidence of the high level of craftsmanship applied even to elements that served a decorative role.",
        'description_mm' => 'ဤပန်းပုံ အဆင်တန်ဆာသည် ကုန်းဘောင်နန်းတွင်း၏ ချောမွေ့သော အလှဆင်ရိုးရာကို ထင်ဟပ်သည်။ ရွှေပြားဖြင့် ပြုလုပ်ထားသောကြောင့် ဗိသုကာ မျက်နှာပြင်များနှင့် အခမ်းအနားသုံး ပစ္စည်းများကို တန်ဆာဆင်ရာတွင် အသုံးပြုခဲ့ပြီး သဘာဝပုံစံများကို ထပ်ခါတလဲလဲ ဖော်ပြခြင်းက စည်းစိမ်နှင့် ကောင်းမြိတ်ခြင်းကို ရည်ညွှန်းသည်။ အလှဆင်ရုံသာ ဖြစ်သော အစိတ်အပိုင်းများတွင်ပင် လက်ရာမြောက်စွာ ပြုလုပ်ခဲ့သည်ကို ဤပစ္စည်းက ယနေ့ သက်သေပြနေသည်။',
        'room_id' => 2,
        'historical_period' => 'Konbaung Period',
        'historical_period_mm' => 'ကုန်းဘောင်ခေတ်',
        'material' => 'Gold leaf',
        'material_mm' => 'ရွှေပြား',
        'category' => 'Ornament',
        'category_mm' => 'အဆင်တန်ဆာ',
        'discovery_period' => 'Mandalay Palace',
        'discovery_period_mm' => 'မန္တလေးနန်းတော်',
        'length' => '16 cm',
        'length_mm' => '၁၆ စင်တီမီတာ',
        'width' => '16 cm',
        'width_mm' => '၁၆ စင်တီမီတာ',
        'height' => '',
        'height_mm' => '',
        'diameter' => '16 cm',
        'diameter_mm' => '၁၆ စင်တီမီတာ',
        'weight' => '0.4 kg',
        'weight_mm' => '၀.၄ ကီလိုဂရမ်',
        'origin' => 'Mandalay, Myanmar',
        'note' => 'Part of a palace decorative panel set.',
        'note_mm' => 'နန်းတော် အလှဆင်ပြားအုပ်စုမှ တစ်ခုဖြစ်သည်။',
        'image_path' => 'fb6404f86484ebb318f5d6832be03e58.jpg',
        'extra_attributes' => null,
    ],
    [
        'id' => 6,
        'name' => 'Golden Lotus Offering Bowl',
        'name_mm' => 'ရွှေပန်းပွင့် ပူဇော်ခွက်',
        'description' => "This gold lotus-shaped bowl was used for ceremonial donations at the palace. Its open petals and polished surface turn an everyday act of offering into a focused visual statement, linking generosity with purity and respect. As a Konbaung-period object, it also illustrates how royal ceremonies used beautiful vessels to give order and meaning to public religious life.",
        'description_mm' => 'ဤရွှေပြား ပန်းပုံ ပူဇော်ခွက်ကို နန်းတော်တွင် အခမ်းအနား ပူဇော်မှုများအတွက် အသုံးပြုခဲ့သည်။ ပွင့်လန်းသော ပန်းခြာများနှင့် တောက်ပသော မျက်နှာပြင်က ပူဇော်ခြင်းဟူသော နေ့စဉ်လုပ်ရပ်ကို ထင်ရှားသော အမြင်ဆိုင်ရာ အသုံးအနှုန်းအဖြစ် ပြောင်းလဲပေးပြီး ပေးကမ်းခြင်းကို စင်ကြယ်မှုနှင့် ကိုင်းရှိုင်းမှုတို့နှင့် ဆက်စပ်ပေးသည်။ ကုန်းဘောင်ခေတ် ပစ္စည်းတစ်ခုအဖြစ် ၎င်းက နန်းတွင်း အခမ်းအနားများတွင် လှပသော ပူဇော်ရေအိုးများကို အသုံးပြု၍ ပြည်သူ့ဘာသာရေးဘဝကို စနစ်တကျနှင့် အဓိပ္ပာယ်ရှိအောင် ပြုလုပ်ခဲ့ပုံကိုလည်း ဖော်ပြသည်။',
        'room_id' => 2,
        'historical_period' => 'Konbaung Period',
        'historical_period_mm' => 'ကုန်းဘောင်ခေတ်',
        'material' => 'Gold',
        'material_mm' => 'ရွှေ',
        'category' => 'Ritual object',
        'category_mm' => 'ပူဇော်ပစ္စည်း',
        'discovery_period' => 'Mandalay Palace',
        'discovery_period_mm' => 'မန္တလေးနန်းတော်',
        'length' => '',
        'length_mm' => '',
        'width' => '',
        'width_mm' => '',
        'height' => '9 cm',
        'height_mm' => '၉ စင်တီမီတာ',
        'diameter' => '19 cm',
        'diameter_mm' => '၁၉ စင်တီမီတာ',
        'weight' => '1.1 kg',
        'weight_mm' => '၁.၁ ကီလိုဂရမ်',
        'origin' => 'Mandalay, Myanmar',
        'note' => 'Inscribed with a donor name.',
        'note_mm' => 'ဒကာမည်ကို ရေးထိုးထားသည်။',
        'image_path' => 'mock_golden_lotus.svg',
        'extra_attributes' => null,
    ],
];

$images = [
    ['id' => 1, 'exhibit_id' => 1, 'path' => 'demo_ex_main_1.jpg', 'sort_order' => 0],
    ['id' => 2, 'exhibit_id' => 1, 'path' => 'demo_ex_main_2.jpg', 'sort_order' => 1],
    ['id' => 3, 'exhibit_id' => 1, 'path' => 'demo_ex_main_3.jpg', 'sort_order' => 2],
    ['id' => 4, 'exhibit_id' => 2, 'path' => 'demo_rel_1.jpg', 'sort_order' => 0],
    ['id' => 5, 'exhibit_id' => 2, 'path' => 'demo_rel_1_2.jpg', 'sort_order' => 1],
    ['id' => 6, 'exhibit_id' => 2, 'path' => 'demo_rel_1_3.jpg', 'sort_order' => 2],
    ['id' => 7, 'exhibit_id' => 3, 'path' => 'demo_rel_2.jpg', 'sort_order' => 0],
    ['id' => 8, 'exhibit_id' => 3, 'path' => 'demo_rel_2_2.jpg', 'sort_order' => 1],
    ['id' => 9, 'exhibit_id' => 3, 'path' => 'demo_rel_2_3.jpg', 'sort_order' => 2],
    ['id' => 10, 'exhibit_id' => 4, 'path' => 'demo_rel_3.jpg', 'sort_order' => 0],
    ['id' => 11, 'exhibit_id' => 4, 'path' => 'demo_rel_3_2.jpg', 'sort_order' => 1],
    ['id' => 12, 'exhibit_id' => 5, 'path' => 'fb6404f86484ebb318f5d6832be03e58.jpg', 'sort_order' => 0],
    ['id' => 13, 'exhibit_id' => 5, 'path' => 'a85cc05b5f3fd1bafe7240cc5ed4979c.jpg', 'sort_order' => 1],
    ['id' => 14, 'exhibit_id' => 5, 'path' => 'f65ddc64918a10c16cb2b31377d3b5ea.jpg', 'sort_order' => 2],
    ['id' => 15, 'exhibit_id' => 5, 'path' => 'ced23e9ab4bdf99eb7263238dcaaf56c.jpg', 'sort_order' => 3],
    ['id' => 16, 'exhibit_id' => 6, 'path' => 'mock_golden_lotus.svg', 'sort_order' => 0],
    ['id' => 17, 'exhibit_id' => 6, 'path' => 'mock_golden_lotus_detail.svg', 'sort_order' => 1],
];

$pdo->beginTransaction();
try {
    $roomStats = apply_rows($pdo, 'rooms', $rooms);
    $exhibitStats = apply_rows($pdo, 'exhibits', $exhibits);
    $imageStats = apply_rows($pdo, 'exhibit_images', $images);
    $pdo->commit();
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $error;
}

echo "Local demo data upsert complete." . PHP_EOL;
print_stats('rooms', $roomStats);
print_stats('exhibits', $exhibitStats);
print_stats('exhibit_images', $imageStats);
