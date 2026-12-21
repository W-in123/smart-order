<?php
require_once 'auth.php';
require_admin();
require_once 'pdo.php';

// POSTリクエストのみ許可
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: management.php');
    exit;
}

try {
    // 注文データだけを削除する（メニューは残る）
    $pdo->exec("DELETE FROM sOrder");
    $pdo->exec("DELETE FROM sManagement");
} catch (PDOException $e) {
    echo "エラーが発生しました: " . htmlspecialchars($e->getMessage());
    exit;
}

// 管理画面に戻る
header('Location: management.php');
exit;
