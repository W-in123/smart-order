<?php
// menu_management.php — メニュー編集（SQLを書かずに商品・カテゴリ・写真を変更できる）
require_once 'auth.php';
require_admin();
require_once 'pdo.php';

$imageDir = __DIR__ . '/images';

function flash($msg) { $_SESSION['flash'] = $msg; }
function back() { header('Location: menu_management.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    try {
        // ---- カテゴリを追加 ----
        if ($action === 'add_category') {
            $name = trim($_POST['categoryName'] ?? '');
            if ($name === '') { flash('カテゴリ名を入力してください'); back(); }
            $stmt = $pdo->prepare("INSERT INTO sCategory (categoryName, state) VALUES (:n, 1)");
            $stmt->execute([':n' => $name]);
            flash('カテゴリ「' . $name . '」を追加しました');
            back();
        }

        // ---- カテゴリを変更 ----
        if ($action === 'update_category') {
            $id    = (int)($_POST['categoryId'] ?? 0);
            $name  = trim($_POST['categoryName'] ?? '');
            $state = isset($_POST['state']) ? 1 : 0;
            if ($id <= 0 || $name === '') { flash('カテゴリ名を入力してください'); back(); }
            $stmt = $pdo->prepare("UPDATE sCategory SET categoryName = :n, state = :s WHERE categoryId = :id");
            $stmt->execute([':n' => $name, ':s' => $state, ':id' => $id]);
            flash('カテゴリを保存しました');
            back();
        }

        // ---- セットの設定 ----
        if ($action === 'set_settings') {
            setting_set($pdo, 'set_large_extra', (string)max(0, min(1000, (int)($_POST['set_large_extra'] ?? 100))));
            flash('セットの設定を保存しました');
            back();
        }

        // ---- 商品を追加 / 変更 ----
        if ($action === 'add_item' || $action === 'update_item') {
            $name     = trim($_POST['name'] ?? '');
            $price    = (int)($_POST['price'] ?? 0);
            $category = (int)($_POST['category'] ?? 0);
            $ingredients = mb_substr(trim($_POST['ingredients'] ?? ''), 0, 500);
            // アレルゲンは「、」や空白でも区切れるようにして、カンマ区切りにそろえる
            $allergens = implode(',', array_filter(array_map('trim', preg_split('/[,、，\s]+/u', $_POST['allergens'] ?? ''))));
            // サイズ（通常の価格がM）とセット
            $priceS   = max(0, (int)($_POST['priceS'] ?? 0));
            $priceL   = max(0, (int)($_POST['priceL'] ?? 0));
            $setPrice = max(0, (int)($_POST['setPrice'] ?? 0));
            $setRole  = in_array($_POST['setRole'] ?? '', ['side', 'drink'], true) ? $_POST['setRole'] : '';
            if ($name === '' || $price <= 0 || $category <= 0) {
                flash('商品名・価格・カテゴリを正しく入力してください');
                back();
            }

            if ($action === 'add_item') {
                $stmt = $pdo->prepare("INSERT INTO sItem (name, price, category, state, featured, ingredients, allergens, priceS, priceL, setPrice, setRole) VALUES (:n, :p, :c, 1, 0, :ing, :al, :ps, :pl, :sp, :sr)");
                $stmt->execute([':n' => $name, ':p' => $price, ':c' => $category, ':ing' => $ingredients, ':al' => $allergens, ':ps' => $priceS, ':pl' => $priceL, ':sp' => $setPrice, ':sr' => $setRole]);
                $itemId = (int)$pdo->lastInsertId();
                $msg = '商品「' . $name . '」を追加しました';
            } else {
                $itemId = (int)($_POST['id'] ?? 0);
                $state  = isset($_POST['state']) ? 1 : 0;
                $stmt = $pdo->prepare("UPDATE sItem SET name = :n, price = :p, category = :c, state = :s, ingredients = :ing, allergens = :al, priceS = :ps, priceL = :pl, setPrice = :sp, setRole = :sr WHERE id = :id");
                $stmt->execute([':n' => $name, ':p' => $price, ':c' => $category, ':s' => $state, ':ing' => $ingredients, ':al' => $allergens, ':ps' => $priceS, ':pl' => $priceL, ':sp' => $setPrice, ':sr' => $setRole, ':id' => $itemId]);
                $msg = '商品「' . $name . '」を保存しました';
            }

            // 写真（任意）
            if (!empty($_FILES['image']['tmp_name']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                $info = @getimagesize($_FILES['image']['tmp_name']);
                $allowed = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP];
                if (!$info || !in_array($info[2], $allowed, true)) {
                    $msg .= '（写真は JPG / PNG / GIF / WebP のみです）';
                } elseif ($_FILES['image']['size'] > 5 * 1024 * 1024) {
                    $msg .= '（写真は5MBまでです）';
                } else {
                    if (!is_dir($imageDir)) mkdir($imageDir, 0755, true);
                    move_uploaded_file($_FILES['image']['tmp_name'], $imageDir . '/' . $itemId . '.jpg');
                    $msg .= '（写真も更新）';
                }
            }

            flash($msg);
            back();
        }
    } catch (Exception $e) {
        flash('エラー: ' . $e->getMessage());
        back();
    }
}

$categories = $pdo->query("SELECT * FROM sCategory ORDER BY categoryId ASC")->fetchAll(PDO::FETCH_ASSOC);
$items      = $pdo->query("SELECT * FROM sItem ORDER BY category ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);

$message = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

// サイズ・セットの入力欄
function optionFields($item = []) {
    $v = fn($k) => (int)($item[$k] ?? 0) ?: '';
    $role = $item['setRole'] ?? '';
    ob_start(); ?>
    <div class="opt-fields">
        <label>Sサイズ ¥<input type="number" name="priceS" min="0" value="<?php echo $v('priceS'); ?>" placeholder="なし"></label>
        <label>Lサイズ ¥<input type="number" name="priceL" min="0" value="<?php echo $v('priceL'); ?>" placeholder="なし"></label>
        <label>セット追加料金 +¥<input type="number" name="setPrice" min="0" value="<?php echo $v('setPrice'); ?>" placeholder="なし"></label>
        <label>セットの選択肢
            <select name="setRole">
                <option value="" <?php echo $role === '' ? 'selected' : ''; ?>>なし</option>
                <option value="side" <?php echo $role === 'side' ? 'selected' : ''; ?>>🍟 サイド</option>
                <option value="drink" <?php echo $role === 'drink' ? 'selected' : ''; ?>>🥤 ドリンク</option>
            </select>
        </label>
    </div>
    <?php return ob_get_clean();
}

function imageUrl($id, $dir) {
    foreach (['jpg', 'png', 'webp', 'svg'] as $ext) {
        $file = $dir . '/' . (int)$id . '.' . $ext;
        if (file_exists($file)) return 'images/' . (int)$id . '.' . $ext . '?v=' . filemtime($file);
    }
    return '';
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>メニュー編集 - Burger Queen's Smart Order</title>
    <link rel="icon" href="images/favicon.png">
    <link rel="stylesheet" href="style.css?v=<?php echo filemtime(__DIR__ . '/style.css'); ?>">
    <style>
        .panel { padding: 20px; margin-bottom: 25px; background: #fdf8f3; border: 3px solid #f5bd41; border-radius: 12px; }
        .panel h2 { margin: 0 0 15px; font-size: 1.3rem; }
        .row { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
        .row input[type=text], .row input[type=number], .row select {
            padding: 10px 14px; border: 2px solid #502314; border-radius: 10px; font-size: 1rem; font-family: inherit;
        }
        .row input[type=text] { min-width: 180px; flex: 1; }
        .row input[type=number] { width: 110px; }
        .row input[type=file] { font-size: 0.85rem; max-width: 220px; }
        .btn-small { padding: 10px 18px; font-size: 0.9rem; }
        .item-row { padding: 14px; background: #fff; border-radius: 12px; margin-bottom: 10px; box-shadow: 0 2px 8px rgba(80,35,20,0.08); }
        .item-row.hidden-item { opacity: 0.55; }
        .thumb { width: 64px; height: 64px; object-fit: cover; border-radius: 10px; background: #f5ebdc; border: 2px solid #f5bd41; display: flex; align-items: center; justify-content: center; font-size: 0.7rem; color: #999; }
        .flash { padding: 14px 18px; background: #e8f5ea; border: 2px solid #2d7a3e; color: #2d7a3e; border-radius: 12px; font-weight: 900; margin-bottom: 20px; }
        label.check { font-weight: 900; display: flex; align-items: center; gap: 6px; }
        .opt-fields { flex-basis: 100%; display: flex; flex-wrap: wrap; gap: 8px 14px; font-size: 0.85rem; font-weight: 700; color: #5a4336; }
        .opt-fields label { display: flex; align-items: center; gap: 4px; }
        .row .opt-fields input[type=number] { width: 86px; padding: 6px 8px; font-size: 0.9rem; }
        .row .opt-fields select { padding: 6px 8px; font-size: 0.9rem; }
    </style>
</head>
<body>
<div class="container">
    <div style="background: #502314; color: #f5bd41; padding: 30px; border-radius: 16px; margin-bottom: 25px; text-align: center;">
        <h1 style="color: #f5bd41; margin: 0; text-align: center;">🍔 メニュー編集</h1>
        <p style="margin: 10px 0 0; color: white; font-weight: 600;">商品の追加・価格の変更・写真の登録ができます</p>
    </div>

    <div style="margin-bottom: 20px;">
        <a href="management.php" class="btn">← 注文管理に戻る</a>
    </div>

    <?php if ($message): ?>
        <div class="flash"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <!-- 商品を追加 -->
    <div class="panel">
        <h2>➕ 商品を追加</h2>
        <form method="POST" enctype="multipart/form-data" class="row">
            <input type="hidden" name="action" value="add_item">
            <input type="text" name="name" placeholder="商品名" required>
            <input type="number" name="price" placeholder="価格" min="1" required>
            <select name="category" required>
                <?php foreach ($categories as $c): ?>
                    <option value="<?php echo (int)$c['categoryId']; ?>"><?php echo htmlspecialchars($c['categoryName']); ?></option>
                <?php endforeach; ?>
            </select>
            <input type="file" name="image" accept="image/*">
            <input type="text" name="ingredients" placeholder="原材料（例: ビーフパティ、チーズ、バンズ）" style="flex-basis:100%;">
            <input type="text" name="allergens" placeholder="アレルゲン（例: 小麦,卵,乳,大豆）" style="flex-basis:100%;">
            <?php echo optionFields(); ?>
            <button type="submit" class="btn btn-small">追加</button>
        </form>
    </div>

    <!-- サイズ・セットの説明と設定 -->
    <div class="panel">
        <h2>🍟🥤 サイズ・セット</h2>
        <p style="margin-top: 0; font-size: 0.9rem;">
            ・<b>サイズ</b>：通常の価格が <b>M</b> です。S・Lの価格を入れるとお客様がサイズを選べます（空欄ならそのサイズなし）。<br>
            ・<b>セット</b>：「セット追加料金」を入れた商品は、サイド（M）＋ドリンク（M）付きのセットにできます。<br>
            ・セットで選べるサイド・ドリンクは、各商品の「セットの選択肢」で決めます。<br>
            ・キャンペーンの値引きは商品の価格に適用されます（セット追加料金は値引きなし）。
        </p>
        <form method="POST" class="row">
            <input type="hidden" name="action" value="set_settings">
            <label class="check">Lセットにする追加料金 +¥<input type="number" name="set_large_extra" min="0" max="1000" value="<?php echo (int)setting_get($pdo, 'set_large_extra', '100'); ?>"></label>
            <button type="submit" class="btn btn-small">保存</button>
        </form>
    </div>

    <!-- 商品一覧 -->
    <div class="panel">
        <h2>📋 商品一覧</h2>
        <p style="margin-top: 0; font-size: 0.9rem;">「販売中」のチェックを外すと、お客様のメニューに表示されなくなります。<br>
            原材料とアレルゲンは、お客様の画面とAIアシスタントがアレルギーの質問に答えるときに使います。正確に入力してください。</p>
        <?php foreach ($items as $item):
            $img = imageUrl($item['id'], $imageDir);
        ?>
        <form method="POST" enctype="multipart/form-data" class="item-row row <?php echo $item['state'] ? '' : 'hidden-item'; ?>">
            <input type="hidden" name="action" value="update_item">
            <input type="hidden" name="id" value="<?php echo (int)$item['id']; ?>">
            <?php if ($img): ?>
                <img src="<?php echo htmlspecialchars($img); ?>" class="thumb" alt="">
            <?php else: ?>
                <div class="thumb">写真なし</div>
            <?php endif; ?>
            <input type="text" name="name" value="<?php echo htmlspecialchars($item['name']); ?>" required>
            <input type="number" name="price" value="<?php echo (int)$item['price']; ?>" min="1" required>
            <select name="category">
                <?php foreach ($categories as $c): ?>
                    <option value="<?php echo (int)$c['categoryId']; ?>" <?php echo $c['categoryId'] == $item['category'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($c['categoryName']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <label class="check"><input type="checkbox" name="state" <?php echo $item['state'] ? 'checked' : ''; ?>> 販売中</label>
            <input type="file" name="image" accept="image/*" title="写真を変更">
            <button type="submit" class="btn btn-small">保存</button>
            <input type="text" name="ingredients" value="<?php echo htmlspecialchars($item['ingredients'] ?? ''); ?>" placeholder="原材料" style="flex-basis:100%;">
            <input type="text" name="allergens" value="<?php echo htmlspecialchars($item['allergens'] ?? ''); ?>" placeholder="アレルゲン（カンマ区切り）" style="flex-basis:100%;">
            <?php echo optionFields($item); ?>
        </form>
        <?php endforeach; ?>
    </div>

    <!-- カテゴリ -->
    <div class="panel">
        <h2>🗂 カテゴリ</h2>
        <p style="margin-top: 0; font-size: 0.9rem;">名前に「ランチ」を含むカテゴリは11〜15時だけ、「ディナー」を含むカテゴリは17〜23時だけ表示されます。</p>
        <?php foreach ($categories as $c): ?>
        <form method="POST" class="item-row row <?php echo $c['state'] ? '' : 'hidden-item'; ?>">
            <input type="hidden" name="action" value="update_category">
            <input type="hidden" name="categoryId" value="<?php echo (int)$c['categoryId']; ?>">
            <input type="text" name="categoryName" value="<?php echo htmlspecialchars($c['categoryName']); ?>" required>
            <label class="check"><input type="checkbox" name="state" <?php echo $c['state'] ? 'checked' : ''; ?>> 表示</label>
            <button type="submit" class="btn btn-small">保存</button>
        </form>
        <?php endforeach; ?>

        <form method="POST" class="row" style="margin-top: 15px;">
            <input type="hidden" name="action" value="add_category">
            <input type="text" name="categoryName" placeholder="新しいカテゴリ名（例: ランチセット）" required>
            <button type="submit" class="btn btn-small">カテゴリを追加</button>
        </form>
    </div>
</div>
</body>
</html>
