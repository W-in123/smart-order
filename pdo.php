<?php
// ============================================================
// pdo.php — データベース接続（SQLite版）
//
// MySQL も XAMPP も phpMyAdmin も不要です。
// データベースは data/smartorder.sqlite という1つのファイルで、
// 初めてサイトを開いたときに自動で作られます（サンプルメニュー入り）。
// 新しい機能に必要な項目も、ここで自動的に追加されます。
// ============================================================

date_default_timezone_set('Asia/Tokyo');

$dataDir = __DIR__ . '/data';
$dbFile  = $dataDir . '/smartorder.sqlite';

try {
    if (!is_dir($dataDir)) {
        mkdir($dataDir, 0755, true);
    }
    // データベースファイルをブラウザからダウンロードできないようにする
    if (!file_exists($dataDir . '/.htaccess')) {
        file_put_contents($dataDir . '/.htaccess',
            "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n" .
            "<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
    }

    $pdo = new PDO('sqlite:' . $dbFile, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec('PRAGMA busy_timeout = 5000');

    smartorder_migrate($pdo);
}
catch (Exception $e) {
    header('Content-Type: text/plain; charset=UTF-8', true, 500);
    exit("データベースを開けません。data フォルダに書き込みできるか確認してください。\n" . $e->getMessage());
}

/**
 * テーブル作成と、新機能用の列・テーブルの追加（何度実行しても安全）
 */
function smartorder_migrate(PDO $pdo) {
    $version = (int)$pdo->query('PRAGMA user_version')->fetchColumn();
    if ($version >= 4) return; // 最新

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS sCategory (
            categoryId   INTEGER PRIMARY KEY AUTOINCREMENT,
            categoryName TEXT NOT NULL,
            state        INTEGER DEFAULT 1
        );
        CREATE TABLE IF NOT EXISTS sItem (
            id       INTEGER PRIMARY KEY AUTOINCREMENT,
            name     TEXT NOT NULL,
            price    INTEGER NOT NULL,
            category INTEGER NOT NULL,
            state    INTEGER DEFAULT 1,
            featured INTEGER DEFAULT 0
        );
        CREATE TABLE IF NOT EXISTS sManagement (
            orderNo TEXT PRIMARY KEY,
            tableNo INTEGER NOT NULL,
            state   INTEGER DEFAULT 1,   -- 1=食事中, 2=会計済
            dateA   TEXT,
            dateB   TEXT
        );
        CREATE TABLE IF NOT EXISTS sOrder (
            id       INTEGER PRIMARY KEY AUTOINCREMENT,
            orderNo  TEXT NOT NULL,
            itemNo   INTEGER NOT NULL,
            amount   INTEGER NOT NULL DEFAULT 1,
            price    INTEGER,
            subtotal INTEGER
        );
        CREATE INDEX IF NOT EXISTS idx_sOrder_orderNo ON sOrder(orderNo);

        -- 店員呼び出し
        CREATE TABLE IF NOT EXISTS sCall (
            id        INTEGER PRIMARY KEY AUTOINCREMENT,
            tableNo   INTEGER NOT NULL,
            type      TEXT NOT NULL DEFAULT 'staff',  -- staff / water / bill / allergy
            message   TEXT DEFAULT '',
            state     INTEGER DEFAULT 0,               -- 0=未対応, 1=対応済
            createdAt TEXT,
            handledAt TEXT
        );
        CREATE INDEX IF NOT EXISTS idx_sCall_state ON sCall(state);

        -- 設定（AIのキーなど）
        CREATE TABLE IF NOT EXISTS sSetting (
            key   TEXT PRIMARY KEY,
            value TEXT
        );

        -- キャンペーン（クリスマス・お正月など）
        CREATE TABLE IF NOT EXISTS sPromotion (
            id              INTEGER PRIMARY KEY AUTOINCREMENT,
            title           TEXT NOT NULL,
            message         TEXT DEFAULT '',
            theme           TEXT DEFAULT 'none',   -- none / christmas / newyear / sale
            discountPercent INTEGER DEFAULT 0,      -- 0〜90（0なら値引きなし）
            itemIds         TEXT DEFAULT '',        -- 対象商品のID（カンマ区切り）
            startAt         TEXT NOT NULL,          -- 'YYYY-MM-DD HH:MM'
            endAt           TEXT NOT NULL,
            active          INTEGER DEFAULT 1,      -- 0=停止中
            createdAt       TEXT
        );

        -- 翻訳メニューのキャッシュ（同じ言語を何度もAIに聞かないため）
        CREATE TABLE IF NOT EXISTS sTranslation (
            cacheKey  TEXT PRIMARY KEY,
            json      TEXT NOT NULL,
            createdAt TEXT
        );
    ");

    // 既存のテーブルに列を追加
    $addColumn = function ($table, $column, $definition) use ($pdo) {
        $cols = $pdo->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($cols as $c) {
            if ($c['name'] === $column) return;
        }
        $pdo->exec("ALTER TABLE $table ADD COLUMN $column $definition");
    };
    $addColumn('sItem', 'ingredients', "TEXT DEFAULT ''");
    $addColumn('sItem', 'allergens', "TEXT DEFAULT ''");
    $addColumn('sOrder', 'createdAt', "TEXT");
    // サイズ（S/M/L）とセット
    $addColumn('sItem', 'priceS', "INTEGER DEFAULT 0");    // Sサイズの価格（0ならSなし）。通常の価格がM
    $addColumn('sItem', 'priceL', "INTEGER DEFAULT 0");    // Lサイズの価格（0ならLなし）
    $addColumn('sItem', 'setPrice', "INTEGER DEFAULT 0");  // セットにする追加料金（0ならセットなし）
    $addColumn('sItem', 'setRole', "TEXT DEFAULT ''");     // セットの選択肢: '' / side / drink
    $addColumn('sOrder', 'options', "TEXT DEFAULT ''");    // 例「Lセット（フライドポテト・コーラ）」

    // 初回のみサンプルメニュー
    if ((int)$pdo->query("SELECT COUNT(*) FROM sItem")->fetchColumn() === 0) {
        $pdo->exec("
            INSERT INTO sCategory (categoryName, state) VALUES
                ('メインディッシュ', 1), ('ドリンク', 1), ('デザート', 1);
            INSERT INTO sItem (name, price, category, state, featured) VALUES
                ('ワッパーチーズ', 690, 1, 1, 1),
                ('チキンクリスプ', 390, 1, 1, 1),
                ('フィッシュバーガー', 450, 1, 1, 0),
                ('オニオンリング', 290, 1, 1, 0),
                ('フライドポテト', 250, 1, 1, 0),
                ('コーラ', 200, 2, 1, 0),
                ('アイスティー', 200, 2, 1, 0),
                ('ミルクシェイク', 350, 3, 1, 0),
                ('サンデー', 300, 3, 1, 0);
        ");
    }

    // サンプル商品の原材料・アレルゲン（デモ用の参考情報。空のときだけ入れる）
    $samples = [
        'ワッパーチーズ'     => ['ビーフパティ、チェダーチーズ、ごま付きバンズ、トマト、レタス、玉ねぎ、ピクルス、マヨネーズ、ケチャップ', '小麦,卵,乳,大豆,ごま,牛肉'],
        'チキンクリスプ'     => ['チキンパティ（衣付き）、バンズ、レタス、マヨネーズ', '小麦,卵,乳,大豆,鶏肉'],
        'フィッシュバーガー' => ['白身魚フライ、チェダーチーズ、タルタルソース、バンズ', '小麦,卵,乳,大豆,魚'],
        'オニオンリング'     => ['玉ねぎ、衣（小麦粉・パン粉）、植物油', '小麦,乳,大豆'],
        'フライドポテト'     => ['じゃがいも、植物油、食塩（揚げ油は他の揚げ物と共用）', ''],
        'コーラ'             => ['炭酸水、糖類、カラメル色素、香料、氷', ''],
        'アイスティー'       => ['紅茶、氷、レモン', ''],
        'ミルクシェイク'     => ['牛乳、バニラアイスクリーム、ホイップクリーム、さくらんぼ', '乳,卵'],
        'サンデー'           => ['バニラ・チョコアイス、チョコソース、ホイップクリーム、ナッツ、ワッフル、さくらんぼ', '乳,卵,小麦,大豆,落花生,アーモンド'],
    ];
    $stmt = $pdo->prepare("UPDATE sItem SET ingredients = :i, allergens = :a WHERE name = :n AND (ingredients IS NULL OR ingredients = '')");
    foreach ($samples as $name => $data) {
        $stmt->execute([':i' => $data[0], ':a' => $data[1], ':n' => $name]);
    }

    // サンプル商品のサイズ・セット（まだ何も設定されていない商品だけ）
    if ($version < 4) {
        $defaults = [
            'ワッパーチーズ'     => [0, 0, 300, ''],
            'チキンクリスプ'     => [0, 0, 300, ''],
            'フィッシュバーガー' => [0, 0, 300, ''],
            'フライドポテト'     => [190, 330, 0, 'side'],
            'オニオンリング'     => [0, 0, 0, 'side'],
            'コーラ'             => [150, 250, 0, 'drink'],
            'アイスティー'       => [150, 250, 0, 'drink'],
        ];
        $stmt = $pdo->prepare("UPDATE sItem SET priceS = :s, priceL = :l, setPrice = :sp, setRole = :r
            WHERE name = :n AND COALESCE(priceS,0) = 0 AND COALESCE(priceL,0) = 0 AND COALESCE(setPrice,0) = 0 AND COALESCE(setRole,'') = ''");
        foreach ($defaults as $name => $d) {
            $stmt->execute([':s' => $d[0], ':l' => $d[1], ':sp' => $d[2], ':r' => $d[3], ':n' => $name]);
        }
    }

    $pdo->exec('PRAGMA user_version = 4');
}

// ---------- 設定の読み書き ----------
function setting_get(PDO $pdo, $key, $default = '') {
    $stmt = $pdo->prepare("SELECT value FROM sSetting WHERE key = :k");
    $stmt->execute([':k' => $key]);
    $v = $stmt->fetchColumn();
    return ($v === false || $v === null) ? $default : $v;
}
function setting_set(PDO $pdo, $key, $value) {
    $stmt = $pdo->prepare("INSERT INTO sSetting (key, value) VALUES (:k, :v) ON CONFLICT(key) DO UPDATE SET value = excluded.value");
    $stmt->execute([':k' => $key, ':v' => $value]);
}

// ---------- キッチンの混雑状況 ----------
// 直近15分の注文明細数が「混雑の基準」より多いと混雑中
function kitchen_status(PDO $pdo) {
    $threshold = (int)setting_get($pdo, 'busy_threshold', '5');
    if ($threshold < 1) $threshold = 5;
    $since = date('Y-m-d H:i:s', time() - 15 * 60);
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM sOrder WHERE createdAt >= :since");
    $stmt->execute([':since' => $since]);
    $recent = (int)$stmt->fetchColumn();
    $busy = $recent > $threshold;
    // 目安の待ち時間：基本10分＋基準を超えた1件ごとに2分（最大40分）
    $wait = $busy ? min(40, 10 + ($recent - $threshold) * 2) : 0;
    return ['busy' => $busy, 'recentOrders' => $recent, 'threshold' => $threshold, 'waitMinutes' => $wait];
}

// ---------- キャンペーン ----------
// いま開催中のキャンペーン（新しい順）
function active_promotions(PDO $pdo) {
    static $cache = null;
    if ($cache !== null) return $cache;
    $now = date('Y-m-d H:i');
    $stmt = $pdo->prepare("SELECT * FROM sPromotion WHERE active = 1 AND startAt <= :now AND endAt >= :now ORDER BY id DESC");
    $stmt->execute([':now' => $now]);
    $cache = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $p['id'] = (int)$p['id'];
        $p['discountPercent'] = max(0, min(90, (int)$p['discountPercent']));
        $p['items'] = array_values(array_filter(array_map('intval', explode(',', (string)$p['itemIds']))));
        $cache[] = $p;
    }
    return $cache;
}

// 商品ID → 値引き率（%）。複数のキャンペーンに入っていれば一番大きい値引き
function item_discounts(PDO $pdo) {
    $map = [];
    foreach (active_promotions($pdo) as $p) {
        if ($p['discountPercent'] <= 0) continue;
        foreach ($p['items'] as $id) $map[$id] = max($map[$id] ?? 0, $p['discountPercent']);
    }
    return $map;
}

// 値引き後の価格（1円未満は切り捨て）
function promo_price($price, $percent) {
    return $percent > 0 ? (int)floor($price * (100 - $percent) / 100) : (int)$price;
}

// 画面の飾りに使うテーマ（開催中の、いちばん新しいテーマ付きキャンペーン）
function active_theme(PDO $pdo) {
    foreach (active_promotions($pdo) as $p) {
        if (in_array($p['theme'], ['christmas', 'newyear', 'sale'], true)) return $p['theme'];
    }
    return 'none';
}

// ---------- サイズ・セット ----------
// セットで選べるサイドとドリンク（販売中の商品だけ）
function set_choices(PDO $pdo) {
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = ['side' => [], 'drink' => []];
    foreach ($pdo->query("SELECT id, name, setRole FROM sItem WHERE state = 1 AND setRole IN ('side', 'drink') ORDER BY price, id") as $r) {
        $cache[$r['setRole']][(int)$r['id']] = $r['name'];
    }
    return $cache;
}

// Lセットにするときの追加料金
function set_large_extra(PDO $pdo) {
    return max(0, (int)setting_get($pdo, 'set_large_extra', '100'));
}

/**
 * 注文1行の単価と、キッチン向けの説明を決める（価格は必ずサーバー側で計算）
 * $item: sItem の行 / $opt: ['size' => 'S'|'M'|'L', 'set' => 0|1, 'setSize' => 'M'|'L', 'side' => id, 'drink' => id]
 * 返す: ['price' => 単価, 'label' => '例: Lセット（フライドポテト・コーラ）']
 */
function line_price(PDO $pdo, array $item, array $opt) {
    $id  = (int)$item['id'];
    $off = item_discounts($pdo)[$id] ?? 0;
    $pS = (int)($item['priceS'] ?? 0);
    $pL = (int)($item['priceL'] ?? 0);
    $size = strtoupper((string)($opt['size'] ?? ''));
    $base = (int)$item['price'];
    $label = [];
    if ($pS > 0 || $pL > 0) {             // サイズのある商品（指定がなければM）
        if ($size === 'S' && $pS > 0)      { $base = $pS; $label[] = 'Sサイズ'; }
        elseif ($size === 'L' && $pL > 0)  { $base = $pL; $label[] = 'Lサイズ'; }
        else                               { $label[] = 'Mサイズ'; }
    }
    $price = promo_price($base, $off);

    if (!empty($opt['set']) && (int)($item['setPrice'] ?? 0) > 0) {
        $choices = set_choices($pdo);
        if (!$choices['side'] || !$choices['drink']) throw new Exception('セットのサイド・ドリンクが登録されていません');
        $side  = (int)($opt['side'] ?? 0);
        $drink = (int)($opt['drink'] ?? 0);
        if (!isset($choices['side'][$side]))   $side  = array_key_first($choices['side']);
        if (!isset($choices['drink'][$drink])) $drink = array_key_first($choices['drink']);
        $large = strtoupper((string)($opt['setSize'] ?? 'M')) === 'L';
        $price += (int)$item['setPrice'] + ($large ? set_large_extra($pdo) : 0);
        $label[] = ($large ? 'Lセット' : 'セット') . '（' . $choices['side'][$side] . '・' . $choices['drink'][$drink] . '）';
    }
    return ['price' => $price, 'label' => implode(' ', $label)];
}

return $pdo;
