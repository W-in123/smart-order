<?php
// call.php — お客様のテーブルから店員を呼び出す（index.php / AIアシスタントから呼ばれる）
require_once 'pdo.php';
header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
    exit;
}

$tableNo = isset($_POST['tableNo']) ? (int)$_POST['tableNo'] : 0;
$type    = isset($_POST['type']) ? $_POST['type'] : 'staff';
$message = isset($_POST['message']) ? trim($_POST['message']) : '';

$allowed = ['staff', 'water', 'bill', 'allergy'];
if ($tableNo <= 0 || !in_array($type, $allowed, true)) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid parameters']);
    exit;
}
$message = mb_substr($message, 0, 200);

try {
    // 同じテーブル・同じ内容の未対応の呼び出しがあれば、重ねて作らない
    $stmt = $pdo->prepare("SELECT id FROM sCall WHERE tableNo = :t AND type = :ty AND state = 0 LIMIT 1");
    $stmt->execute([':t' => $tableNo, ':ty' => $type]);
    if ($id = $stmt->fetchColumn()) {
        echo json_encode(['status' => 'success', 'duplicate' => true, 'id' => (int)$id]);
        exit;
    }

    $stmt = $pdo->prepare("INSERT INTO sCall (tableNo, type, message, state, createdAt) VALUES (:t, :ty, :m, 0, :now)");
    $stmt->execute([':t' => $tableNo, ':ty' => $type, ':m' => $message, ':now' => date('Y-m-d H:i:s')]);
    echo json_encode(['status' => 'success', 'id' => (int)$pdo->lastInsertId()]);
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
