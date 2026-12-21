<?php
require_once 'auth.php';
require_admin();
require_once 'pdo.php';

// ソートパラメータの取得
$sort = isset($_GET['sort']) ? $_GET['sort'] : 'default';
$order = isset($_GET['order']) && strtoupper($_GET['order']) == 'DESC' ? 'DESC' : 'ASC';

// ソート順の決定
$orderBy = "m.state ASC, m.dateB DESC"; // デフォルト

switch ($sort) {
    case 'dateB':
        $orderBy = "m.dateB $order";
        break;
    case 'tableNo':
        $orderBy = "m.tableNo $order";
        break;
    case 'orderNo':
        $orderBy = "m.orderNo $order";
        break;
    case 'state':
        $orderBy = "m.state $order";
        break;
    case 'totalAmount':
        $orderBy = "totalAmount $order";
        break;
}

$sql = "
    SELECT m.*, SUM(COALESCE(o.price, i.price) * o.amount) as totalAmount
    FROM sManagement m
    LEFT JOIN sOrder o ON m.orderNo = o.orderNo
    LEFT JOIN sItem i ON o.itemNo = i.id
    GROUP BY m.orderNo
    ORDER BY $orderBy
";
$stmt = $pdo->prepare($sql);
$stmt->execute();
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>管理画面 - 注文一覧</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<div class="container">
    <div style="background: linear-gradient(135deg, #502314, #d62300); color: #f5bd41; padding: 30px; border-radius: 16px; margin-bottom: 30px; text-align: center; box-shadow: 0 4px 16px rgba(80, 35, 20, 0.3);">
        <h1 style="color: #f5bd41; margin: 0; text-align: center; text-shadow: 2px 2px 4px rgba(0,0,0,0.3);">注文管理一覧</h1>
    </div>

    <!-- ライブ通知（店員呼び出し・新しい注文・混雑状況） -->
    <div id="livePanel" class="live-panel">
        <div class="live-head">
            <strong>🔔 リアルタイム通知</strong>
            <span id="kitchenChip" class="kitchen-chip">キッチン: 確認中…</span>
            <button type="button" id="soundBtn" class="btn btn-small-live">🔈 通知音をONにする</button>
        </div>
        <div id="newOrderBar" class="new-order-bar" style="display:none;">
            🧾 <span id="newOrderText">新しい注文が入りました</span>
            <button type="button" class="btn btn-small-live" onclick="location.reload()">一覧を更新</button>
        </div>
        <div id="callList"><p class="live-empty">現在、呼び出しはありません</p></div>
    </div>

    <!-- Management Options -->
    <div style="margin-bottom: 25px; padding: 20px; background: linear-gradient(180deg, #fdf8f3, #f5ebdc); border: 3px solid #f5bd41; border-radius: 12px;">
        <div style="margin-bottom: 15px; display: flex; justify-content: space-between; align-items: center;">
            <strong style="color: #502314; font-size: 1.1em; text-transform: uppercase; letter-spacing: 0.05em;">⚙️ 管理メニュー:</strong>
            <a href="logout.php" style="color: #502314; font-weight: 900;">ログアウト</a>
        </div>
        <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 15px;">
            <a href="menu_management.php" class="btn" style="background: linear-gradient(135deg, #d62300, #f5bd41);">🍔 メニュー編集</a>
            <a href="featured_management.php" class="btn" style="background: linear-gradient(135deg, #d62300, #f5bd41);">⭐ おすすめ商品管理</a>
            <a href="qr_generator.php" class="btn" style="background: #502314; color: #f5bd41;">📱 QRコード生成</a>
            <a href="ai_settings.php" class="btn" style="background: #502314; color: #f5bd41;">🤖 AI設定</a>
        </div>

        <div style="border-top: 2px dashed #f5bd41; padding-top: 15px; margin-top: 15px;">
            <strong style="color: #502314; text-transform: uppercase; letter-spacing: 0.05em;">🔍 お客様テーブル表示:</strong>
            <div style="margin-top: 10px; display: flex; gap: 8px; flex-wrap: wrap;">
                <?php for($i=1; $i<=5; $i++): ?>
                    <a href="index.php?tableNo=<?php echo $i; ?>" class="btn" style="padding: 10px 18px; font-size: 0.9em; background: #502314; color: #f5bd41;">Table <?php echo $i; ?></a>
                <?php endfor; ?>
            </div>
        </div>

        <div style="margin-top: 20px; border-top: 2px dashed #d62300; padding-top: 15px;">
            <form action="reset_db.php" method="POST" onsubmit="return confirm('⚠️ 過去のデータを削除しますか？この操作は取り消せません。');" style="display: inline;">
                <button type="submit" class="btn btn-red" style="font-size: 0.9em; padding: 10px 18px;">⚠️ 過去データをリセット</button>
            </form>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>
                    注文日時
                    <a href="?sort=dateB&order=ASC" class="sort-link">▲</a>
                    <a href="?sort=dateB&order=DESC" class="sort-link">▼</a>
                </th>
                <th>
                    テーブル
                    <a href="?sort=tableNo&order=ASC" class="sort-link">▲</a>
                    <a href="?sort=tableNo&order=DESC" class="sort-link">▼</a>
                </th>
                <th>
                    注文番号
                    <a href="?sort=orderNo&order=ASC" class="sort-link">▲</a>
                    <a href="?sort=orderNo&order=DESC" class="sort-link">▼</a>
                </th>
                <th>
                    状態
                    <a href="?sort=state&order=ASC" class="sort-link">▲</a>
                    <a href="?sort=state&order=DESC" class="sort-link">▼</a>
                </th>
                <th>
                    金額
                    <a href="?sort=totalAmount&order=ASC" class="sort-link">▲</a>
                    <a href="?sort=totalAmount&order=DESC" class="sort-link">▼</a>
                </th>
                <th>操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($orders)): ?>
            <tr>
                <td colspan="6" style="text-align: center; padding: 40px; color: #999;">まだ注文はありません</td>
            </tr>
            <?php endif; ?>
            <?php
            $week = ['日', '月', '火', '水', '木', '金', '土'];
            foreach ($orders as $order):
                $ts = strtotime($order['dateB']);
                $dateStr = date('Y年m月d日', $ts) . '（' . $week[date('w', $ts)] . '）<br>' . date('H時i分s秒', $ts);
            ?>
            <tr>
                <td><?php echo $dateStr; ?></td>
                <td style="text-align: center;">
                    <span style="display:inline-block; min-width: 70px; padding: 8px 14px; border-radius: 25px; background: linear-gradient(135deg, #f5bd41, #f5d171); color:#502314; font-size:1.2em; font-weight:900; text-transform: uppercase; box-shadow: 0 2px 8px rgba(245, 189, 65, 0.3);">
                        Table <?php echo htmlspecialchars($order['tableNo']); ?>
                    </span>
                </td>
                <td style="font-family: monospace; font-size: 0.9em;"><?php echo str_replace('-', '<br>-', htmlspecialchars($order['orderNo'])); ?></td>
                <td style="text-align: center;">
                    <?php if ($order['state'] == 1): ?>
                        <span class="status-eating">食事中</span>
                    <?php elseif ($order['state'] == 2): ?>
                        <span class="status-paid">会計済</span>
                    <?php else: ?>
                        <span style="color: #999;">不明</span>
                    <?php endif; ?>
                </td>
                <td style="text-align: right; font-weight: 900; font-size: 1.1em; color: #d62300;">¥<?php echo number_format((int)$order['totalAmount']); ?></td>
                <td style="text-align: center;">
                    <div style="display: flex; flex-direction: column; gap: 8px;">
                        <?php if ($order['state'] == 1): ?>
                            <form action="checkout.php" method="POST" onsubmit="return confirm('Table <?php echo (int)$order['tableNo']; ?> を会計済にしますか？');" style="margin: 0;">
                                <input type="hidden" name="orderNo" value="<?php echo htmlspecialchars($order['orderNo']); ?>">
                                <button type="submit" class="btn btn-red" style="width: 100%; box-sizing: border-box;">会計済にする</button>
                            </form>
                        <?php endif; ?>

                        <a href="order.php?orderNo=<?php echo urlencode($order['orderNo']); ?>" class="btn" style="width: 100%; box-sizing: border-box; text-align: center; background: #502314; color: #f5bd41;">詳細を見る</a>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<style>
    .live-panel { margin-bottom: 25px; padding: 18px 20px; border-radius: 12px; border: 3px solid #502314; background: #fff; box-shadow: 0 4px 12px rgba(80,35,20,0.1); }
    .live-head { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 12px; }
    .kitchen-chip { padding: 6px 14px; border-radius: 999px; font-weight: 900; font-size: 0.9rem; background: #e8f5ea; color: #2d7a3e; border: 2px solid #2d7a3e; }
    .kitchen-chip.busy { background: #ffe8e5; color: #d62300; border-color: #d62300; }
    .btn-small-live { padding: 8px 16px; font-size: 0.85rem; margin-left: auto; }
    .new-order-bar { display: flex; align-items: center; gap: 12px; padding: 12px 16px; margin-bottom: 12px; border-radius: 10px; background: #fff4d6; border: 2px solid #f5bd41; font-weight: 900; }
    .new-order-bar .btn-small-live { margin-left: auto; }
    .live-empty { margin: 0; color: #999; font-weight: 600; }
    .call-item { display: flex; align-items: center; gap: 14px; padding: 14px 16px; margin-bottom: 10px; border-radius: 12px; background: linear-gradient(135deg, #ffe8e5, #fff4d6); border: 2px solid #d62300; animation: callPulse 1.4s ease-in-out infinite; }
    .call-item .call-table { font-size: 1.4rem; font-weight: 900; color: #d62300; min-width: 110px; }
    .call-item .call-body { flex: 1; font-weight: 900; }
    .call-item .call-msg { font-weight: 600; font-size: 0.9rem; color: #502314; margin-top: 4px; }
    .call-item .call-time { font-size: 0.8rem; color: #8a4a24; font-weight: 600; }
    @keyframes callPulse { 0%,100% { box-shadow: 0 0 0 0 rgba(214,35,0,0.35); } 50% { box-shadow: 0 0 0 8px rgba(214,35,0,0); } }
</style>
<script>
(function () {
    const CALL_LABELS = { staff: '🙋 店員呼び出し', water: '💧 お水', bill: '💴 お会計', allergy: '⚠️ アレルギーの相談' };
    let soundOn = false, audioCtx = null, knownCalls = new Set(), lastOrderId = null, firstLoad = true;
    const baseTitle = document.title;

    function beep() {
        if (!soundOn || !audioCtx) return;
        const now = audioCtx.currentTime;
        [0, 0.25].forEach(function (offset, i) {
            const o = audioCtx.createOscillator(), g = audioCtx.createGain();
            o.type = 'sine'; o.frequency.value = i === 0 ? 880 : 1175;
            g.gain.setValueAtTime(0.0001, now + offset);
            g.gain.exponentialRampToValueAtTime(0.3, now + offset + 0.02);
            g.gain.exponentialRampToValueAtTime(0.0001, now + offset + 0.22);
            o.connect(g); g.connect(audioCtx.destination);
            o.start(now + offset); o.stop(now + offset + 0.25);
        });
    }

    document.getElementById('soundBtn').addEventListener('click', function () {
        soundOn = !soundOn;
        if (soundOn && !audioCtx) audioCtx = new (window.AudioContext || window.webkitAudioContext)();
        this.textContent = soundOn ? '🔊 通知音ON' : '🔈 通知音をONにする';
        if (soundOn) beep();
    });

    function esc(t) { const d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }

    function render(calls) {
        const list = document.getElementById('callList');
        if (!calls.length) { list.innerHTML = '<p class="live-empty">現在、呼び出しはありません</p>'; return; }
        list.innerHTML = calls.map(function (c) {
            return '<div class="call-item">' +
                '<div class="call-table">Table ' + c.tableNo + '</div>' +
                '<div class="call-body">' + (CALL_LABELS[c.type] || c.type) +
                    (c.message ? '<div class="call-msg">「' + esc(c.message) + '」</div>' : '') +
                    '<div class="call-time">' + (c.minutesAgo === 0 ? 'たった今' : c.minutesAgo + '分前') + '</div></div>' +
                '<button type="button" class="btn" onclick="ackCall(' + c.id + ', this)">対応済</button>' +
            '</div>';
        }).join('');
    }

    window.ackCall = function (id, btn) {
        btn.disabled = true;
        const fd = new FormData(); fd.append('id', id);
        fetch('notifications.php', { method: 'POST', body: fd }).then(poll);
    };

    function poll() {
        fetch('notifications.php', { cache: 'no-store' })
            .then(function (r) { if (r.status === 401) { location.href = 'login.php?next=management.php'; throw new Error('login'); } return r.json(); })
            .then(function (data) {
                if (data.status !== 'success') return;
                let newSomething = false;
                data.calls.forEach(function (c) { if (!knownCalls.has(c.id)) { if (!firstLoad) newSomething = true; knownCalls.add(c.id); } });
                render(data.calls);

                if (lastOrderId !== null && data.lastOrderId > lastOrderId) {
                    document.getElementById('newOrderText').textContent = 'Table ' + data.lastOrderTable + ' から新しい注文が入りました';
                    document.getElementById('newOrderBar').style.display = 'flex';
                    newSomething = true;
                }
                lastOrderId = data.lastOrderId;

                const k = data.kitchen, chip = document.getElementById('kitchenChip');
                chip.textContent = k.busy
                    ? '🔥 キッチン混雑中（直近15分 ' + k.recentOrders + '件 / 目安 約' + k.waitMinutes + '分待ち）'
                    : '✅ キッチン通常（直近15分 ' + k.recentOrders + '件）';
                chip.classList.toggle('busy', k.busy);

                document.title = data.calls.length ? '(' + data.calls.length + ') 🔔 ' + baseTitle : baseTitle;
                if (newSomething) beep();
                firstLoad = false;
            })
            .catch(function () {});
    }

    poll();
    setInterval(poll, 4000);
})();
</script>

</body>
</html>
