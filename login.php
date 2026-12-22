<?php
require_once 'auth.php';

// ログイン後に戻るページ（このサイト内の .php だけ許可）
$next = isset($_GET['next']) ? $_GET['next'] : 'management.php';
if (!preg_match('/^[A-Za-z0-9_\-]+\.php(\?[^\s<>"]*)?$/', $next)) {
    $next = 'management.php';
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = isset($_POST['password']) ? $_POST['password'] : '';
    if (hash_equals(ADMIN_PASSWORD, $input)) {
        session_regenerate_id(true);
        $_SESSION['is_admin'] = true;
        header('Location: ' . $next);
        exit;
    }
    $error = 'パスワードが違います';
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>管理画面ログイン - Burger Queen's Smart Order</title>
    <link rel="icon" href="images/favicon.png">
    <link rel="stylesheet" href="style.css?v=<?php echo filemtime(__DIR__ . '/style.css'); ?>">
</head>
<body>
<div class="container" style="display:flex; align-items:center; justify-content:center;">
    <form method="POST" style="width:100%; max-width:380px; margin-top:80px; padding:32px; border:3px solid #f5bd41; border-radius:20px; background:#fff; text-align:center; box-shadow:0 8px 24px rgba(80,35,20,0.15);">
        <img src="images/logo.png" alt="Burger Queen's Smart Order" style="width:96px; height:96px; display:block; margin:0 auto 6px;">
        <h1 style="text-align:center; font-size:1.8rem; margin-top:0;">🔒 管理画面</h1>
        <p style="font-weight:600;">パスワードを入力してください</p>
        <?php if ($error): ?>
            <p style="color:#d62300; font-weight:900;"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>
        <input type="password" name="password" autofocus required
               style="width:100%; box-sizing:border-box; padding:14px 18px; font-size:1.1em; border:2px solid #502314; border-radius:50px; margin:10px 0 20px;">
        <button type="submit" class="btn" style="width:100%;">ログイン</button>
        <p style="margin-top:20px;"><a href="index.php" style="color:#502314;">← メニューに戻る</a></p>
    </form>
</div>
</body>
</html>
