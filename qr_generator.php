<?php
require_once 'auth.php';
require_admin();

// ============================================================
// テーブル用QRコード生成
// サイトのアドレスは自動で取得するので、書き換えは不要です
// ============================================================

$numberOfTables = 10; // テーブル数

// 今開いているサイトのアドレスを自動取得（InfinityFree でも XAMPP でも動く）
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
        || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
$protocol = $isHttps ? 'https' : 'http';
$folder   = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
$baseUrl  = $protocol . '://' . $_SERVER['HTTP_HOST'] . $folder . '/index.php?tableNo=';
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QRコード生成 - Burger Queen's Smart Order</title>
    <link rel="icon" href="images/favicon.png">
    <link rel="stylesheet" href="style.css?v=<?php echo filemtime(__DIR__ . '/style.css'); ?>">
    <style>
        .qr-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 24px;
            padding: 10px 0;
        }
        .qr-card {
            text-align: center;
            padding: 24px;
            border: 3px solid #f5bd41;
            border-radius: 16px;
            background: #ffffff;
            box-shadow: 0 4px 12px rgba(80, 35, 20, 0.1);
            page-break-inside: avoid;
        }
        .qr-card h3 { color: #502314; font-size: 1.4em; font-weight: 900; margin: 0 0 8px; }
        .qr-table {
            display: inline-block;
            background: #d62300;
            color: white;
            padding: 8px 24px;
            border-radius: 50px;
            font-size: 2em;
            font-weight: 900;
            margin: 8px 0 16px;
        }
        .qr-img {
            width: 220px;
            height: 220px;
            border: 4px solid #502314;
            border-radius: 12px;
            background: white;
            padding: 8px;
        }
        .qr-url {
            font-size: 0.75em;
            color: #666;
            word-break: break-all;
            margin-top: 12px;
            padding: 8px;
            background: #f5ebdc;
            border-radius: 8px;
            font-family: monospace;
        }
        @media print {
            .no-print { display: none !important; }
            .container { box-shadow: none; }
            .qr-grid { grid-template-columns: repeat(2, 1fr); }
            .qr-card { box-shadow: none; border-color: #502314; }
        }
    </style>
</head>
<body>

<div class="container">
    <div class="no-print" style="background: #502314; color: #f5bd41; padding: 28px; border-radius: 16px; margin-bottom: 24px; text-align: center;">
        <h1 style="color: #f5bd41; margin: 0; text-align: center;">📱 テーブルQRコード</h1>
        <p style="margin: 10px 0 0; color: white; font-weight: 600;">スマホで読み取ると、そのテーブルの注文画面が開きます</p>
    </div>

    <div class="no-print" style="display: flex; gap: 12px; justify-content: center; flex-wrap: wrap; margin-bottom: 24px;">
        <button onclick="window.print()" class="btn">🖨️ 印刷する</button>
        <a href="management.php" class="btn" style="background: #502314; color: #f5bd41;">← 管理画面に戻る</a>
    </div>

    <div class="qr-grid">
        <?php for ($i = 1; $i <= $numberOfTables; $i++):
            $tableUrl  = $baseUrl . $i;
            $qrCodeUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=300x300&margin=10&data=' . urlencode($tableUrl);
        ?>
        <div class="qr-card">
            <h3>🍔 Burger Queen's Smart Order</h3>
            <div class="qr-table">TABLE <?php echo $i; ?></div><br>
            <img src="<?php echo htmlspecialchars($qrCodeUrl); ?>" alt="Table <?php echo $i; ?> QR" class="qr-img">
            <p style="color: #502314; font-weight: 900; margin: 14px 0 0;">📱 スマホで読み取って注文</p>
            <div class="qr-url no-print"><?php echo htmlspecialchars($tableUrl); ?></div>
        </div>
        <?php endfor; ?>
    </div>
</div>

</body>
</html>
