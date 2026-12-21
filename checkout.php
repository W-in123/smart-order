<?php
require_once 'auth.php';
require_admin();
require_once 'pdo.php';

// POSTリクエストのみ許可
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: management.php');
    exit;
}

$orderNo = isset($_POST['orderNo']) ? $_POST['orderNo'] : '';

if ($orderNo) {
    try {
        // stateを2 (会計済) に更新
        $sql = "UPDATE sManagement SET state = 2, dateB = :now WHERE orderNo = :orderNo";
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':now', date('Y-m-d H:i:s'));
        $stmt->bindValue(':orderNo', $orderNo, PDO::PARAM_STR);
        $stmt->execute();
    } catch (PDOException $e) {
        // エラー時は何もせず戻る
    }
}

// 管理画面に戻る
header('Location: management.php');
exit;
