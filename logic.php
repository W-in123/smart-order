<?php
// logic.php — お客様の注文を1件登録する（script.js から呼ばれる）
require_once 'pdo.php';
header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
    exit;
}

$itemId  = isset($_POST['itemId'])  ? (int)$_POST['itemId']  : 0;
$tableNo = isset($_POST['tableNo']) ? (int)$_POST['tableNo'] : 0;
$amount  = isset($_POST['amount'])  ? (int)$_POST['amount']  : 1;
if ($amount < 1)  $amount = 1;
if ($amount > 99) $amount = 99;

if ($itemId <= 0 || $tableNo <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid parameters']);
    exit;
}

$inTx = false;
try {
    // IMMEDIATE: 同じテーブルから同時に注文が来ても、注文番号が2つに分かれないようにする
    $pdo->exec('BEGIN IMMEDIATE');
    $inTx = true;

    $now = date('Y-m-d H:i:s');

    // 商品の価格を取得（販売中の商品だけ）
    $stmt = $pdo->prepare("SELECT * FROM sItem WHERE id = :id AND state = 1");
    $stmt->bindValue(':id', $itemId, PDO::PARAM_INT);
    $stmt->execute();
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$item) {
        throw new Exception('商品が見つかりません');
    }
    // サイズ・セット・キャンペーンを反映した価格（価格は必ずサーバー側で決める）
    $line = line_price($pdo, $item, [
        'size'    => $_POST['size'] ?? '',
        'set'     => !empty($_POST['set']),
        'setSize' => $_POST['setSize'] ?? 'M',
        'side'    => (int)($_POST['side'] ?? 0),
        'drink'   => (int)($_POST['drink'] ?? 0),
    ]);
    $price    = $line['price'];
    $subtotal = $price * $amount;

    // このテーブルの「食事中」の注文があればそれに追加、なければ新しく作る
    $stmt = $pdo->prepare("SELECT orderNo FROM sManagement WHERE tableNo = :tableNo AND state = 1 LIMIT 1");
    $stmt->bindValue(':tableNo', $tableNo, PDO::PARAM_INT);
    $stmt->execute();
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        $orderNo = $existing['orderNo'];
        $stmt = $pdo->prepare("UPDATE sManagement SET dateB = :now WHERE orderNo = :orderNo");
        $stmt->execute([':now' => $now, ':orderNo' => $orderNo]);
    } else {
        $orderNo = date('YmdHis') . '-' . mt_rand(1000, 9999);
        $stmt = $pdo->prepare("INSERT INTO sManagement (orderNo, tableNo, state, dateA, dateB) VALUES (:orderNo, :tableNo, 1, :now, :now)");
        $stmt->bindValue(':orderNo', $orderNo);
        $stmt->bindValue(':tableNo', $tableNo, PDO::PARAM_INT);
        $stmt->bindValue(':now', $now);
        $stmt->execute();
    }

    // 注文明細を追加
    $stmt = $pdo->prepare("INSERT INTO sOrder (orderNo, itemNo, amount, price, subtotal, createdAt, options) VALUES (:orderNo, :itemNo, :amount, :price, :subtotal, :now, :options)");
    $stmt->bindValue(':options', $line['label']);
    $stmt->bindValue(':now', $now);
    $stmt->bindValue(':orderNo', $orderNo);
    $stmt->bindValue(':itemNo', $itemId, PDO::PARAM_INT);
    $stmt->bindValue(':amount', $amount, PDO::PARAM_INT);
    $stmt->bindValue(':price', $price, PDO::PARAM_INT);
    $stmt->bindValue(':subtotal', $subtotal, PDO::PARAM_INT);
    $stmt->execute();

    $pdo->exec('COMMIT');
    $inTx = false;

    echo json_encode(['status' => 'success', 'orderNo' => $orderNo, 'kitchen' => kitchen_status($pdo)]);

} catch (Exception $e) {
    if ($inTx) {
        try { $pdo->exec('ROLLBACK'); } catch (Exception $ignored) {}
    }
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
