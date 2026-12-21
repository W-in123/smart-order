<?php
require_once 'pdo.php';
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>テーブル選択 - SmartOrder</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .welcome-header {
            background: linear-gradient(135deg, #502314, #d62300);
            color: #f5bd41;
            padding: 50px 30px;
            border-radius: 20px;
            margin-bottom: 40px;
            text-align: center;
            box-shadow: 0 8px 24px rgba(80, 35, 20, 0.3);
        }
        
        .welcome-header h1 {
            color: #f5bd41;
            font-size: 3.5em;
            margin: 0;
            text-shadow: 3px 3px 6px rgba(0,0,0,0.3);
            letter-spacing: -0.02em;
        }
        
        .welcome-header p {
            color: white;
            font-size: 1.4em;
            font-weight: 900;
            margin: 15px 0 0 0;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        
        .table-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            padding: 20px 0;
            max-width: 1000px;
            margin: 0 auto;
        }
        
        .table-btn {
            padding: 50px 30px;
            font-size: 2.5em;
            font-weight: 900;
            border-radius: 20px;
            background: linear-gradient(135deg, #f5bd41, #f5d171);
            color: #502314;
            text-decoration: none;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 12px;
            transition: all 0.3s;
            box-shadow: 0 6px 20px rgba(245, 189, 65, 0.4);
            border: 3px solid #502314;
            position: relative;
            overflow: hidden;
        }
        
        .table-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            transition: left 0.5s;
        }
        
        .table-btn:hover::before {
            left: 100%;
        }
        
        .table-btn:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: 0 12px 32px rgba(245, 189, 65, 0.5);
            background: linear-gradient(135deg, #502314, #d62300);
            color: #f5bd41;
        }
        
        .table-btn:active {
            transform: translateY(-4px) scale(0.98);
        }
        
        .table-label {
            font-size: 0.4em;
            letter-spacing: 0.15em;
            text-transform: uppercase;
            opacity: 0.8;
        }
        
        .table-number {
            font-size: 1.2em;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.1);
        }
        
        .admin-link {
            text-align: center;
            margin-top: 50px;
            padding-top: 30px;
            border-top: 3px dashed #f5bd41;
        }
    </style>
</head>
<body>

<div class="container">
    <div class="welcome-header">
        <h1>🍔 SmartOrder</h1>
        <p>ご利用のテーブル番号を選択してください</p>
    </div>
    
    <div class="table-grid">
        <?php for($i = 1; $i <= 10; $i++): ?>
            <a href="index.php?tableNo=<?php echo $i; ?>" class="table-btn">
                <span class="table-label">Table</span>
                <span class="table-number"><?php echo $i; ?></span>
            </a>
        <?php endfor; ?>
    </div>
    
    <div class="admin-link">
        <a href="management.php" class="btn" style="font-size: 1.1em; padding: 15px 35px;">⚙️ 管理画面へ</a>
        <div style="margin-top: 15px;">
            <a href="qr_generator.php" class="btn" style="background: #502314; color: #f5bd41; font-size: 1em; padding: 12px 28px;">📱 QRコード生成</a>
        </div>
    </div>
</div>

</body>
</html>
