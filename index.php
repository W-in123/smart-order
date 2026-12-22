<?php
require_once 'pdo.php';
$UI = require __DIR__ . '/ui_strings.php';

// テーブル番号取得 (デフォルト1)
$tableNo = isset($_GET['tableNo']) ? (int)$_GET['tableNo'] : 1;
if ($tableNo < 1) $tableNo = 1;

// カテゴリ取得
$categories = $pdo->query("SELECT * FROM sCategory WHERE state = 1 ORDER BY categoryId ASC")->fetchAll(PDO::FETCH_ASSOC);

// 商品取得
$items = $pdo->query("SELECT * FROM sItem WHERE state = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);

// 商品をカテゴリIDでグループ化する
$itemsByCategory = [];
foreach ($items as $item) {
    $itemsByCategory[$item['category']][] = $item;
}

// おすすめ商品
$recommendedItems = array_values(array_filter($items, fn($i) => (int)$i['featured'] === 1));

// 現在のテーブルの合計金額
$stmtTotal = $pdo->prepare("
    SELECT SUM(COALESCE(o.price, i.price) * o.amount) as total
    FROM sManagement m
    JOIN sOrder o ON m.orderNo = o.orderNo
    JOIN sItem i ON o.itemNo = i.id
    WHERE m.tableNo = :tableNo AND m.state = 1
");
$stmtTotal->bindValue(':tableNo', $tableNo, PDO::PARAM_INT);
$stmtTotal->execute();
$currentTotal = (int)($stmtTotal->fetchColumn() ?: 0);

// 時間帯によるメッセージ
$hour = (int)date('G');
$timeKey = '';
if ($hour >= 11 && $hour < 15) $timeKey = 'lunch_msg';
elseif ($hour >= 17 && $hour < 23) $timeKey = 'dinner_msg';

function isCategoryVisible($name, $hour) {
    if ($hour >= 11 && $hour < 15 && mb_strpos($name, 'ディナー') !== false) return false;
    if ($hour >= 17 && $hour < 23 && mb_strpos($name, 'ランチ') !== false) return false;
    return true;
}

// 商品写真（アップロードした写真 → イラスト(svg) の順に探す）
function itemImage($id) {
    foreach (['jpg', 'png', 'webp', 'svg'] as $ext) {
        $file = __DIR__ . '/images/' . (int)$id . '.' . $ext;
        if (file_exists($file)) return 'images/' . (int)$id . '.' . $ext . '?v=' . filemtime($file);
    }
    return '';
}

function catIcon($name) {
    if (mb_strpos($name, 'メイン') !== false) return '🍽';
    if (mb_strpos($name, 'ドリンク') !== false) return '🥤';
    if (mb_strpos($name, 'デザート') !== false) return '🍰';
    return '';
}

$kitchen = kitchen_status($pdo);

// キャンペーン（値引き・お知らせ・季節の飾り）
$DISC   = item_discounts($pdo);
$PROMOS = active_promotions($pdo);
$THEME  = active_theme($pdo);
$THEME_ICON = ['christmas' => '🎄', 'newyear' => '🎍', 'sale' => '🏷', 'none' => '🎉'];

// 画面のJavaScriptに渡すデータ
$menuForJs = [];
foreach ($items as $i) {
    $menuForJs[(int)$i['id']] = [
        'id' => (int)$i['id'], 'name' => $i['name'],
        'price' => promo_price((int)$i['price'], $DISC[(int)$i['id']] ?? 0), // キャンペーン価格
        'basePrice' => (int)$i['price'], 'discount' => $DISC[(int)$i['id']] ?? 0,
        // サイズ（0ならなし。キャンペーン値引き後）とセットの追加料金
        'priceS' => (int)$i['priceS'] > 0 ? promo_price((int)$i['priceS'], $DISC[(int)$i['id']] ?? 0) : 0,
        'priceL' => (int)$i['priceL'] > 0 ? promo_price((int)$i['priceL'], $DISC[(int)$i['id']] ?? 0) : 0,
        'setPrice' => (int)$i['setPrice'],
        'ingredients' => (string)($i['ingredients'] ?? ''), 'allergens' => (string)($i['allergens'] ?? ''),
    ];
}
$SETS = set_choices($pdo);
$canSet = $SETS['side'] && $SETS['drink'];
$app = ['sets' => ['side' => array_keys($SETS['side']), 'drink' => array_keys($SETS['drink']), 'largeExtra' => set_large_extra($pdo), 'enabled' => (bool)$canSet],
        'tableNo' => $tableNo, 'ui' => $UI, 'menu' => $menuForJs, 'kitchen' => $kitchen, 'theme' => $THEME,
        'promos' => array_map(fn($p) => ['id' => $p['id'], 'title' => $p['title'], 'message' => $p['message'], 'endAt' => $p['endAt']], $PROMOS)];

function card($item) {
    global $DISC, $canSet;
    $img = itemImage($item['id']);
    $id = (int)$item['id'];
    $off = $DISC[$id] ?? 0;
    ob_start(); ?>
    <div class="item-card" onclick="confirmOrder(<?php echo $id; ?>)" style="position: relative;">
        <?php if ((int)$item['featured'] === 1): ?><span class="featured-badge" data-i18n="recommended">おすすめ</span><?php endif; ?>
        <?php if ($img): ?>
            <img src="<?php echo htmlspecialchars($img); ?>" alt="<?php echo htmlspecialchars($item['name']); ?>" class="item-image" loading="lazy">
        <?php endif; ?>
        <div class="item-info">
            <?php if ($off): ?><span class="promo-badge"><span data-i18n="limited">期間限定</span> <span data-off="<?php echo $off; ?>"><?php echo $off; ?>%OFF</span></span><?php endif; ?>
            <span class="item-name" data-item-name="<?php echo $id; ?>"><?php echo htmlspecialchars($item['name']); ?></span>
            <span class="item-name-ja" data-item-ja="<?php echo $id; ?>"><?php echo htmlspecialchars($item['name']); ?></span>
            <?php if ($off): ?>
                <span class="item-price"><s class="price-was">¥<?php echo number_format($item['price']); ?></s> ¥<?php echo number_format(promo_price((int)$item['price'], $off)); ?></span>
            <?php else: ?>
                <span class="item-price">¥<?php echo number_format($item['price']); ?></span>
            <?php endif; ?>
            <?php if ($canSet && (int)$item['setPrice'] > 0): ?>
                <span class="opt-tag">🍟🥤 <span data-i18n="set_label">セット</span> ¥<?php echo number_format(promo_price((int)$item['price'], $off) + (int)$item['setPrice']); ?></span>
            <?php elseif ((int)$item['priceS'] > 0 || (int)$item['priceL'] > 0): ?>
                <span class="opt-tag"><?php echo implode(' / ', array_filter([(int)$item['priceS'] > 0 ? 'S' : '', 'M', (int)$item['priceL'] > 0 ? 'L' : ''])); ?></span>
            <?php endif; ?>
        </div>
    </div>
    <?php return ob_get_clean();
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Burger Queen's Smart Order - Table <?php echo $tableNo; ?></title>
    <link rel="icon" href="images/favicon.png">
    <link rel="apple-touch-icon" href="images/apple-touch-icon.png">
    <link rel="stylesheet" href="style.css?v=<?php echo filemtime(__DIR__ . '/style.css'); ?>">
</head>
<body class="theme-<?php echo htmlspecialchars($THEME); ?>">

<?php if ($THEME === 'christmas'): ?>
<!-- クリスマスの雪（飾りだけ。操作の邪魔をしない） -->
<div class="snow" aria-hidden="true"><?php for ($i = 0; $i < 14; $i++) echo '<span>❄</span>'; ?></div>
<?php endif; ?>

<!-- Toast Notification -->
<div id="toast" class="toast" style="display:none;"></div>

<div class="container">
    <!-- Top bar -->
    <div class="top-bar">
        <div class="brand">
            <span class="logo-wrap"><img src="images/logo.png" alt="Burger Queen's Smart Order" class="logo"></span>
            <div style="display:flex; flex-direction:column; gap:4px;">
                <span style="font-size: 0.75em; letter-spacing: 0.15em; color: #f5bd41; font-weight: 900;">BURGER QUEEN'S SMART ORDER</span>
                <span style="font-size: 2em; font-weight: 900; letter-spacing: 0.05em;">TABLE <?php echo $tableNo; ?></span>
            </div>
        </div>
        <div class="top-actions">
            <label class="lang-select" title="Language">
                🌐
                <select id="langSelect" aria-label="Language">
                    <option value="ja">日本語</option>
                    <option value="en">English</option>
                    <option value="zh-CN">简体中文</option>
                    <option value="zh-TW">繁體中文</option>
                    <option value="ko">한국어</option>
                    <option value="vi">Tiếng Việt</option>
                    <option value="th">ไทย</option>
                    <option value="es">Español</option>
                    <option value="fr">Français</option>
                    <option value="my">မြန်မာ</option>
                </select>
            </label>
            <a href="management.php" class="admin-link" data-i18n="admin">管理画面</a>
        </div>
    </div>

    <!-- 混雑のお知らせ -->
    <div id="busyBanner" class="busy-banner" style="<?php echo $kitchen['busy'] ? '' : 'display:none;'; ?>">
        ⏳ <span id="busyText"><?php echo htmlspecialchars(str_replace('{min}', (string)$kitchen['waitMinutes'], $UI['busy_msg'])); ?></span>
    </div>

    <!-- キャンペーンのお知らせ -->
    <?php foreach ($PROMOS as $p): ?>
    <div class="promo-banner promo-<?php echo htmlspecialchars($p['theme']); ?>">
        <span class="promo-icon"><?php echo $THEME_ICON[$p['theme']] ?? '🎉'; ?></span>
        <div class="promo-text">
            <div class="promo-title" data-promo-title="<?php echo (int)$p['id']; ?>"><?php echo htmlspecialchars($p['title']); ?></div>
            <?php if ($p['message'] !== ''): ?><div class="promo-msg" data-promo-msg="<?php echo (int)$p['id']; ?>"><?php echo htmlspecialchars($p['message']); ?></div><?php endif; ?>
            <div class="promo-until">⏰ <span data-until="<?php echo htmlspecialchars(date('n/j H:i', strtotime($p['endAt']))); ?>"><?php echo htmlspecialchars(str_replace('{date}', date('n/j H:i', strtotime($p['endAt'])), $UI['promo_until'])); ?></span></div>
        </div>
    </div>
    <?php endforeach; ?>

    <?php if ($timeKey): ?>
    <div class="time-message">
        <?php echo $timeKey === 'lunch_msg' ? '🍔' : '🍟'; ?> <span data-i18n="<?php echo $timeKey; ?>"><?php echo htmlspecialchars($UI[$timeKey]); ?></span>
    </div>
    <?php endif; ?>

    <h1 data-i18n="menu">メニュー</h1>
    <p class="tax-note" data-i18n="tax_note">表示価格はすべて税込です</p>

    <!-- Category Navigation -->
    <div class="category-nav">
        <?php if ($recommendedItems): ?>
            <a href="#cat-recommended">⭐ <span data-i18n="recommended">おすすめ</span></a>
        <?php endif; ?>
        <?php foreach ($categories as $cat):
            if (!isCategoryVisible($cat['categoryName'], $hour) || empty($itemsByCategory[$cat['categoryId']])) continue;
            $icon = catIcon($cat['categoryName']); ?>
            <a href="#cat-<?php echo (int)$cat['categoryId']; ?>"><?php echo $icon ? $icon . ' ' : ''; ?><span data-cat-name="<?php echo (int)$cat['categoryId']; ?>"><?php echo htmlspecialchars($cat['categoryName']); ?></span></a>
        <?php endforeach; ?>
    </div>

    <?php if ($recommendedItems): ?>
    <div class="category-section" id="cat-recommended">
        <h2 class="category-title">⭐ <span data-i18n="recommended">おすすめ</span></h2>
        <div class="item-list">
            <?php foreach ($recommendedItems as $item) echo card($item); ?>
        </div>
    </div>
    <?php endif; ?>

    <?php foreach ($categories as $cat):
        if (!isCategoryVisible($cat['categoryName'], $hour)) continue;
        $catItems = $itemsByCategory[$cat['categoryId']] ?? [];
        if (!$catItems) continue; ?>
        <div class="category-section" id="cat-<?php echo (int)$cat['categoryId']; ?>">
            <h2 class="category-title" data-cat-name="<?php echo (int)$cat['categoryId']; ?>"><?php echo htmlspecialchars($cat['categoryName']); ?></h2>
            <div class="item-list">
                <?php foreach ($catItems as $item) echo card($item); ?>
            </div>
        </div>
    <?php endforeach; ?>

    <div style="height: 120px;"></div>
</div>

<!-- 画面下に固定：注文済みの合計 ＋ カート -->
<div class="bottom-bar">
    <div class="bottom-bar-inner">
        <div class="bb-ordered">
            <span class="bb-label" data-i18n="total_label">現在の合計金額</span>
            <span class="bb-amount">¥<?php echo number_format($currentTotal); ?></span>
        </div>
        <button type="button" id="cartBar" class="bb-cart is-empty" onclick="openCartModal()">
            <span class="bb-cart-icon">🛒<span id="cartBadge" class="cart-badge">0</span></span>
            <span class="bb-cart-text" data-i18n="cart">カート</span>
            <span id="cartBarTotal" class="bb-cart-total">¥0</span>
            <span class="bb-cart-arrow">›</span>
        </button>
    </div>
</div>

<!-- 右下のボタン（店員呼び出し・AI） -->
<div class="fab-stack">
    <button type="button" class="fab fab-call" onclick="openCallSheet()">🔔<span data-i18n="call_staff">店員呼び出し</span></button>
    <button type="button" class="fab fab-ai" onclick="openChat()">🤖<span data-i18n="ai_assistant">AIアシスタント</span></button>
</div>

<!-- 商品のモーダル -->
<div id="orderModal" class="modal-overlay" style="display: none;" onclick="if(event.target===this)closeModal()">
    <div class="modal-content">
        <h3 id="modalItemName">商品名</h3>
        <div id="modalItemJa" class="modal-item-ja"></div>
        <div id="modalOptions" class="item-options"></div>
        <div id="modalItemInfo" class="item-detail"></div>
        <p style="color: #502314; font-weight: 600;" data-i18n="order_question">この商品を注文しますか?</p>

        <div class="quantity-selector">
            <p data-i18n="qty">個数を選択:</p>
            <div style="display: flex; align-items: center; justify-content: center;">
                <button type="button" class="btn-qty" onclick="changeQuantity(-1)">-</button>
                <span id="qty-display" style="font-size: 1.8em; font-weight: 900; margin: 0 25px; min-width: 40px; text-align: center;">1</span>
                <button type="button" class="btn-qty" onclick="changeQuantity(1)">+</button>
            </div>
        </div>

        <div class="modal-total"><span data-i18n="cart_total">合計:</span> <b id="modalTotal">¥0</b></div>

        <div class="modal-buttons">
            <button class="btn-cancel" onclick="closeModal()" data-i18n="cancel">キャンセル</button>
            <button class="btn-order" onclick="addToCartFromModal()" data-i18n="add_to_cart">カートに追加</button>
        </div>
    </div>
</div>

<!-- カートのモーダル -->
<div id="cartModal" class="modal-overlay" style="display: none;" onclick="if(event.target===this)closeCartModal()">
    <div class="modal-content" style="max-width: 600px; max-height: 85vh; overflow-y: auto;">
        <h3 style="margin-top: 0; color: #502314;">🛒 <span data-i18n="cart">カート</span></h3>
        <div id="cartItems" style="max-height: 450px; overflow-y: auto; margin: 20px 0;"></div>
        <div style="border-top: 3px solid #f5bd41; padding-top: 20px; margin-top: 25px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
                <span style="font-size: 1.3em; font-weight: 900; color: #502314;" data-i18n="cart_total">合計:</span>
                <span id="cartTotal" style="font-size: 1.8em; font-weight: 900; color: #d62300;">¥0</span>
            </div>
        </div>
        <div class="modal-buttons">
            <button class="btn-cancel" onclick="closeCartModal()" data-i18n="close">閉じる</button>
            <button class="btn-order" onclick="checkoutCart()" data-i18n="order_now">注文する</button>
        </div>
    </div>
</div>

<!-- 店員呼び出し -->
<div id="callSheet" class="modal-overlay" style="display: none;" onclick="if(event.target===this)closeCallSheet()">
    <div class="modal-content call-sheet">
        <h3 data-i18n="call_title">スタッフをお呼びしますか？</h3>
        <button type="button" class="call-option" onclick="callStaff('staff')">🙋 <span data-i18n="call_staff_btn">店員を呼ぶ</span></button>
        <button type="button" class="call-option" onclick="callStaff('water')">💧 <span data-i18n="call_water">お水をください</span></button>
        <button type="button" class="call-option" onclick="callStaff('bill')">💴 <span data-i18n="call_bill">お会計</span></button>
        <button type="button" class="btn-cancel" style="width:100%; margin-top:10px;" onclick="closeCallSheet()" data-i18n="cancel">キャンセル</button>
    </div>
</div>

<!-- AIアシスタント -->
<div id="chatPanel" class="chat-panel" style="display:none;" role="dialog" aria-label="AI assistant">
    <div class="chat-head">
        <span>🤖 <span data-i18n="ai_assistant">AIアシスタント</span></span>
        <button type="button" class="chat-close" onclick="closeChat()" aria-label="Close">✕</button>
    </div>
    <div id="chatLog" class="chat-log"></div>
    <div id="chatChips" class="chat-chips">
        <button type="button" data-chip="chip_recommend">おすすめは？</button>
        <button type="button" data-chip="chip_allergy">アレルギーについて</button>
        <button type="button" data-chip="chip_english">English menu please</button>
        <button type="button" data-chip="chip_order">チーズバーガーを1つください</button>
    </div>
    <form id="chatForm" class="chat-form" autocomplete="off">
        <input id="chatInput" type="text" maxlength="500" placeholder="メッセージを入力…" data-i18n-placeholder="ai_placeholder">
        <button type="submit" id="chatSend" aria-label="Send">➤</button>
    </form>
</div>

<script>window.APP = <?php echo json_encode($app, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;</script>
<script src="script.js?v=<?php echo filemtime(__DIR__ . '/script.js'); ?>"></script>
</body>
</html>
