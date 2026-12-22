<?php
// promotions.php — キャンペーン管理（クリスマス・お正月・セールなど）
require_once 'auth.php';
require_admin();
require_once 'pdo.php';

function flash($msg) { $_SESSION['flash'] = $msg; }
function back($q = '') { header('Location: promotions.php' . $q); exit; }
function to_db_time($v) { $v = str_replace('T', ' ', trim((string)$v)); return preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $v) ? $v : ''; }
function to_input_time($v) { return str_replace(' ', 'T', (string)$v); }

$items = $pdo->query("SELECT id, name, price, category FROM sItem WHERE state = 1 ORDER BY category, id")->fetchAll(PDO::FETCH_ASSOC);
$itemIds = array_map(fn($i) => (int)$i['id'], $items);

$THEMES = [
    'none'      => 'なし',
    'christmas' => '🎄 クリスマス',
    'newyear'   => '🎍 お正月',
    'sale'      => '🏷 セール',
];

// ---------- 保存・停止・削除 ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'save') {
        $title    = mb_substr(trim($_POST['title'] ?? ''), 0, 60);
        $message  = mb_substr(trim($_POST['message'] ?? ''), 0, 200);
        $theme    = array_key_exists($_POST['theme'] ?? '', $THEMES) ? $_POST['theme'] : 'none';
        $discount = max(0, min(90, (int)($_POST['discountPercent'] ?? 0)));
        $selected = array_values(array_intersect(array_map('intval', (array)($_POST['items'] ?? [])), $itemIds));
        $startAt  = to_db_time($_POST['startAt'] ?? '');
        $endAt    = to_db_time($_POST['endAt'] ?? '');
        $active   = isset($_POST['active']) ? 1 : 0;

        if ($title === '' || $startAt === '' || $endAt === '') { flash('タイトルと期間を入力してください'); back($id ? "?edit=$id" : '?new=1'); }
        if ($endAt <= $startAt) { flash('終了日時は開始日時より後にしてください'); back($id ? "?edit=$id" : '?new=1'); }
        if ($discount > 0 && !$selected) { flash('値引きする場合は、対象の商品を選んでください'); back($id ? "?edit=$id" : '?new=1'); }

        $params = [':t' => $title, ':m' => $message, ':th' => $theme, ':d' => $discount, ':i' => implode(',', $selected), ':s' => $startAt, ':e' => $endAt, ':a' => $active];
        if ($id) {
            $stmt = $pdo->prepare("UPDATE sPromotion SET title=:t, message=:m, theme=:th, discountPercent=:d, itemIds=:i, startAt=:s, endAt=:e, active=:a WHERE id=:id");
            $stmt->execute($params + [':id' => $id]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO sPromotion (title, message, theme, discountPercent, itemIds, startAt, endAt, active, createdAt) VALUES (:t,:m,:th,:d,:i,:s,:e,:a,:now)");
            $stmt->execute($params + [':now' => date('Y-m-d H:i:s')]);
        }
        flash('キャンペーン「' . $title . '」を保存しました');
        back();
    }
    if ($action === 'toggle' && $id) {
        $pdo->prepare("UPDATE sPromotion SET active = 1 - active WHERE id = :id")->execute([':id' => $id]);
        flash('キャンペーンの状態を切り替えました');
        back();
    }
    if ($action === 'delete' && $id) {
        $pdo->prepare("DELETE FROM sPromotion WHERE id = :id")->execute([':id' => $id]);
        flash('キャンペーンを削除しました');
        back();
    }
}

// ---------- 入力フォームの初期値 ----------
$form = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM sPromotion WHERE id = :id");
    $stmt->execute([':id' => (int)$_GET['edit']]);
    $form = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
if (!$form && (isset($_GET['new']) || isset($_GET['preset']))) {
    $year = (int)date('Y');
    $findIds = function ($words) use ($items) {
        return array_map(fn($i) => (int)$i['id'], array_filter($items, function ($i) use ($words) {
            foreach ($words as $w) if (mb_strpos($i['name'], $w) !== false) return true;
            return false;
        }));
    };
    $preset = $_GET['preset'] ?? '';
    if ($preset === 'christmas') {
        $y = (date('m-d') > '12-25') ? $year + 1 : $year;
        $form = ['title' => 'クリスマス限定キャンペーン', 'message' => 'チキンとデザートが期間限定でお得！素敵なクリスマスをお過ごしください。',
                 'theme' => 'christmas', 'discountPercent' => 15, 'itemIds' => implode(',', $findIds(['チキン', 'サンデー'])),
                 'startAt' => "$y-12-18 00:00", 'endAt' => "$y-12-25 23:59", 'active' => 1];
    } elseif ($preset === 'newyear') {
        $y = (int)date('m') === 12 ? $year + 1 : $year;
        $form = ['title' => '新春セール', 'message' => '新年あけましておめでとうございます！バーガー全品が期間限定でお得です。',
                 'theme' => 'newyear', 'discountPercent' => 10, 'itemIds' => implode(',', $findIds(['バーガー', 'ワッパー', 'チキンクリスプ'])),
                 'startAt' => "$y-01-01 00:00", 'endAt' => "$y-01-07 23:59", 'active' => 1];
    } else {
        $form = ['title' => '', 'message' => '', 'theme' => 'none', 'discountPercent' => 0, 'itemIds' => '',
                 'startAt' => date('Y-m-d') . ' 00:00', 'endAt' => date('Y-m-d', strtotime('+7 days')) . ' 23:59', 'active' => 1];
    }
}

$promos = $pdo->query("SELECT * FROM sPromotion ORDER BY startAt DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
$now = date('Y-m-d H:i');
$names = array_column($items, 'name', 'id');

$message = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

function status_of($p, $now) {
    if (!(int)$p['active']) return ['停止中', 'st-off'];
    if ($p['endAt'] < $now)  return ['終了', 'st-end'];
    if ($p['startAt'] > $now) return ['予定', 'st-plan'];
    return ['開催中', 'st-on'];
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>キャンペーン管理 - Burger Queen's Smart Order</title>
    <link rel="icon" href="images/favicon.png">
    <link rel="stylesheet" href="style.css?v=<?php echo filemtime(__DIR__ . '/style.css'); ?>">
    <style>
        .panel { padding: 22px; margin-bottom: 22px; background: #fdf8f3; border: 2px solid #f5bd41; border-radius: 12px; }
        .panel h2 { margin: 0 0 14px; font-size: 1.25rem; }
        .flash { padding: 14px 18px; background: #e8f5ea; border: 2px solid #2d7a3e; color: #2d7a3e; border-radius: 12px; font-weight: 900; margin-bottom: 20px; }
        .preset-row { display: flex; gap: 10px; flex-wrap: wrap; }
        .promo-row { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; padding: 14px 16px; margin-bottom: 10px; background: #fff; border: 1px solid #ece3da; border-radius: 12px; }
        .promo-main { flex: 1; min-width: 220px; }
        .promo-title { font-weight: 900; font-size: 1.05rem; }
        .promo-meta { font-size: 0.85rem; color: #7a6558; margin-top: 4px; line-height: 1.6; }
        .st { display: inline-block; padding: 4px 12px; border-radius: 999px; font-size: 0.8rem; font-weight: 900; }
        .st-on { background: #e8f5ea; color: #2d7a3e; border: 2px solid #2d7a3e; }
        .st-plan { background: #fff4d6; color: #8a5a00; border: 2px solid #f5bd41; }
        .st-end, .st-off { background: #f3ede6; color: #7a6558; border: 2px solid #d8cdc2; }
        .btn-small { padding: 8px 16px; font-size: 0.85rem; }
        .btn-ghost { background: #fff; color: #502314; border: 2px solid #502314; }
        .field { margin-bottom: 16px; }
        .field label { display: block; font-weight: 900; margin-bottom: 6px; }
        .field input[type=text], .field input[type=number], .field input[type=datetime-local], .field select, .field textarea {
            width: 100%; box-sizing: border-box; padding: 11px 14px; border: 2px solid #502314; border-radius: 10px; font-size: 1rem; font-family: inherit; background: #fff; }
        .field input[type=number] { width: 120px; }
        .two { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .item-checks { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 6px 14px; }
        .item-checks label { font-weight: 600; display: flex; gap: 8px; align-items: center; }
        .hint { font-size: 0.85rem; color: #7a6558; margin-top: 6px; }
        @media (max-width: 640px) { .two { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="container">
    <div style="background: #502314; color: #f5bd41; padding: 30px; border-radius: 16px; margin-bottom: 25px; text-align: center;">
        <h1 style="color: #f5bd41; margin: 0; text-align: center;">🎉 キャンペーン管理</h1>
        <p style="margin: 10px 0 0; color: white; font-weight: 600;">期間限定の値引き・お知らせと、クリスマスなどの季節の飾りを設定できます</p>
    </div>

    <div style="margin-bottom: 20px;"><a href="management.php" class="btn">← 注文管理に戻る</a></div>

    <?php if ($message): ?><div class="flash"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>

    <?php if ($form !== null):
        $sel = array_map('intval', array_filter(explode(',', (string)$form['itemIds']))); ?>
    <form method="POST" class="panel">
        <h2><?php echo !empty($form['id']) ? '✏️ キャンペーンを編集' : '➕ 新しいキャンペーン'; ?></h2>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?php echo (int)($form['id'] ?? 0); ?>">

        <div class="field">
            <label>タイトル（お客様の画面に表示）</label>
            <input type="text" name="title" maxlength="60" required value="<?php echo htmlspecialchars($form['title']); ?>" placeholder="例: 🎄 クリスマス限定キャンペーン">
        </div>
        <div class="field">
            <label>メッセージ</label>
            <textarea name="message" rows="2" maxlength="200" placeholder="例: チキンとデザートが期間限定でお得！"><?php echo htmlspecialchars($form['message']); ?></textarea>
        </div>
        <div class="two">
            <div class="field">
                <label>開始日時</label>
                <input type="datetime-local" name="startAt" required value="<?php echo htmlspecialchars(to_input_time($form['startAt'])); ?>">
            </div>
            <div class="field">
                <label>終了日時</label>
                <input type="datetime-local" name="endAt" required value="<?php echo htmlspecialchars(to_input_time($form['endAt'])); ?>">
            </div>
        </div>
        <div class="two">
            <div class="field">
                <label>画面の飾り（テーマ）</label>
                <select name="theme">
                    <?php foreach ($THEMES as $k => $label): ?>
                        <option value="<?php echo $k; ?>" <?php echo $form['theme'] === $k ? 'selected' : ''; ?>><?php echo $label; ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="hint">開催中だけ、お客様の画面に季節の飾りが付きます。</p>
            </div>
            <div class="field">
                <label>値引き（%）</label>
                <input type="number" name="discountPercent" min="0" max="90" value="<?php echo (int)$form['discountPercent']; ?>">
                <p class="hint">0 = 値引きなし（お知らせだけ）</p>
            </div>
        </div>
        <div class="field">
            <label>値引きの対象商品</label>
            <div class="item-checks">
                <?php foreach ($items as $i): ?>
                    <label><input type="checkbox" name="items[]" value="<?php echo (int)$i['id']; ?>" <?php echo in_array((int)$i['id'], $sel, true) ? 'checked' : ''; ?>>
                        <?php echo htmlspecialchars($i['name']); ?>（¥<?php echo number_format($i['price']); ?>）</label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="field">
            <label style="font-weight:600;"><input type="checkbox" name="active" value="1" <?php echo (int)$form['active'] ? 'checked' : ''; ?>> 有効にする（チェックを外すと一時停止）</label>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <button type="submit" class="btn">保存</button>
            <a href="promotions.php" class="btn btn-ghost">キャンセル</a>
        </div>
    </form>
    <?php else: ?>
    <div class="panel">
        <h2>➕ キャンペーンを作る</h2>
        <div class="preset-row">
            <a href="?preset=christmas" class="btn">🎄 クリスマス企画</a>
            <a href="?preset=newyear" class="btn">🎍 お正月企画</a>
            <a href="?new=1" class="btn btn-ghost">白紙から作る</a>
        </div>
        <p class="hint">テンプレートを選ぶと、期間・値引き・対象商品が入った状態で編集画面が開きます。</p>
    </div>
    <?php endif; ?>

    <div class="panel" style="background:#fff;">
        <h2>📋 キャンペーン一覧</h2>
        <?php if (!$promos): ?><p class="hint" style="margin:0;">まだキャンペーンはありません。</p><?php endif; ?>
        <?php foreach ($promos as $p):
            [$label, $cls] = status_of($p, $now);
            $targets = array_filter(array_map(fn($id) => $names[(int)$id] ?? null, explode(',', (string)$p['itemIds']))); ?>
            <div class="promo-row">
                <span class="st <?php echo $cls; ?>"><?php echo $label; ?></span>
                <div class="promo-main">
                    <div class="promo-title"><?php echo htmlspecialchars($p['title']); ?></div>
                    <div class="promo-meta">
                        📅 <?php echo htmlspecialchars($p['startAt']); ?> 〜 <?php echo htmlspecialchars($p['endAt']); ?>
                        ・飾り: <?php echo $THEMES[$p['theme']] ?? 'なし'; ?>
                        <?php if ((int)$p['discountPercent'] > 0): ?>
                            <br>🏷 <?php echo (int)$p['discountPercent']; ?>%OFF: <?php echo htmlspecialchars(implode('、', $targets) ?: '（対象なし）'); ?>
                        <?php endif; ?>
                    </div>
                </div>
                <a href="?edit=<?php echo (int)$p['id']; ?>" class="btn btn-small">編集</a>
                <form method="POST" style="margin:0;">
                    <input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                    <button type="submit" class="btn btn-small btn-ghost"><?php echo (int)$p['active'] ? '一時停止' : '再開'; ?></button>
                </form>
                <form method="POST" style="margin:0;" onsubmit="return confirm('このキャンペーンを削除しますか？');">
                    <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                    <button type="submit" class="btn btn-small btn-ghost">削除</button>
                </form>
            </div>
        <?php endforeach; ?>
    </div>
</div>
</body>
</html>
