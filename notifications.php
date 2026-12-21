<?php
// notifications.php — 管理画面が数秒ごとに読みに来る（店員呼び出し・新しい注文・混雑状況）
require_once 'auth.php';
require_once 'pdo.php';
header('Content-Type: application/json; charset=UTF-8');

if (!is_admin()) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'login required']);
    exit;
}

// 「対応済」にする
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $stmt = $pdo->prepare("UPDATE sCall SET state = 1, handledAt = :now WHERE id = :id");
    $stmt->execute([':now' => date('Y-m-d H:i:s'), ':id' => $id]);
    echo json_encode(['status' => 'success']);
    exit;
}

$calls = $pdo->query("SELECT id, tableNo, type, message, createdAt FROM sCall WHERE state = 0 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
foreach ($calls as &$c) {
    $c['id'] = (int)$c['id'];
    $c['tableNo'] = (int)$c['tableNo'];
    $c['minutesAgo'] = max(0, (int)floor((time() - strtotime($c['createdAt'])) / 60));
}
unset($c);

// 最新の注文明細（新しい注文が入ったかどうかの判定用）
$last = $pdo->query("
    SELECT o.id, m.tableNo FROM sOrder o
    JOIN sManagement m ON m.orderNo = o.orderNo
    ORDER BY o.id DESC LIMIT 1
")->fetch(PDO::FETCH_ASSOC);

echo json_encode([
    'status'       => 'success',
    'calls'        => $calls,
    'lastOrderId'  => $last ? (int)$last['id'] : 0,
    'lastOrderTable' => $last ? (int)$last['tableNo'] : 0,
    'kitchen'      => kitchen_status($pdo),
    'serverTime'   => date('H:i:s'),
]);
