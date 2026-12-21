<?php
require_once 'auth.php';
require_admin();
require_once 'pdo.php';

// おすすめ状態の切り替え (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_featured'])) {
    $itemId = (int)$_POST['item_id'];
    $currentStatus = (int)$_POST['current_status'];
    $newStatus = $currentStatus == 1 ? 0 : 1;

    try {
        $sql = "UPDATE sItem SET featured = :featured WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':featured', $newStatus, PDO::PARAM_INT);
        $stmt->bindValue(':id', $itemId, PDO::PARAM_INT);
        $stmt->execute();
    } catch (PDOException $e) {
        // エラー処理
    }

    header('Location: featured_management.php');
    exit;
}

// 全商品を取得
$sql = "SELECT * FROM sItem WHERE state = 1 ORDER BY category ASC, id ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute();
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// カテゴリを取得
$sqlCat = "SELECT * FROM sCategory WHERE state = 1 ORDER BY categoryId ASC";
$stmtCat = $pdo->prepare($sqlCat);
$stmtCat->execute();
$categories = $stmtCat->fetchAll(PDO::FETCH_ASSOC);

// カテゴリID → カテゴリ名
$categoryMap = [];
foreach ($categories as $cat) {
    $catId = isset($cat['categoryId']) ? $cat['categoryId'] : (isset($cat['id']) ? $cat['id'] : 0);
    $categoryMap[$catId] = $cat['categoryName'];
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>おすすめ商品管理</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .featured-indicator {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.85em;
            font-weight: 900;
            text-transform: uppercase;
        }
        .featured-yes {
            background: linear-gradient(135deg, #d62300, #f5bd41);
            color: white;
        }
        .featured-no {
            background: #f5ebdc;
            color: #502314;
        }
        .toggle-btn {
            padding: 8px 16px;
            border: none;
            border-radius: 50px;
            cursor: pointer;
            font-weight: 900;
            text-transform: uppercase;
            font-size: 0.85em;
            transition: all 0.3s;
        }
        .btn-feature {
            background: linear-gradient(135deg, #d62300, #f5bd41);
            color: white;
        }
        .btn-unfeature {
            background: #f5ebdc;
            color: #502314;
            border: 2px solid #502314;
        }
        .btn-feature:hover, .btn-unfeature:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(80, 35, 20, 0.3);
        }
    </style>
</head>
<body>

<div class="container">
    <div style="background: linear-gradient(135deg, #502314, #d62300); color: #f5bd41; padding: 30px; border-radius: 16px; margin-bottom: 30px; text-align: center;">
        <h1 style="color: #f5bd41; margin: 0; text-align: center; text-shadow: 2px 2px 4px rgba(0,0,0,0.3);">⭐ おすすめ商品管理</h1>
        <p style="margin: 10px 0 0 0; color: white; font-weight: 600;">商品をおすすめに設定すると、メニューのトップに表示されます</p>
    </div>

    <div style="margin-bottom: 20px;">
        <a href="management.php" class="btn">← 注文管理に戻る</a>
    </div>

    <table>
        <thead>
            <tr>
                <th>商品ID</th>
                <th>商品名</th>
                <th>カテゴリ</th>
                <th>価格</th>
                <th>おすすめ状態</th>
                <th>操作</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item):
                $featured = isset($item['featured']) ? (int)$item['featured'] : 0;
                $categoryName = isset($categoryMap[$item['category']]) ? $categoryMap[$item['category']] : '不明';
            ?>
            <tr>
                <td style="text-align: center;"><?php echo htmlspecialchars($item['id']); ?></td>
                <td style="font-weight: bold;"><?php echo htmlspecialchars($item['name']); ?></td>
                <td><?php echo htmlspecialchars($categoryName); ?></td>
                <td style="text-align: right; color: #d62300; font-weight: 900;">¥<?php echo number_format($item['price']); ?></td>
                <td style="text-align: center;">
                    <?php if ($featured == 1): ?>
                        <span class="featured-indicator featured-yes">⭐ おすすめ</span>
                    <?php else: ?>
                        <span class="featured-indicator featured-no">通常</span>
                    <?php endif; ?>
                </td>
                <td style="text-align: center;">
                    <form method="POST" style="display: inline;">
                        <input type="hidden" name="toggle_featured" value="1">
                        <input type="hidden" name="item_id" value="<?php echo (int)$item['id']; ?>">
                        <input type="hidden" name="current_status" value="<?php echo $featured; ?>">
                        <?php if ($featured == 1): ?>
                            <button type="submit" class="toggle-btn btn-unfeature">解除する</button>
                        <?php else: ?>
                            <button type="submit" class="toggle-btn btn-feature">おすすめにする</button>
                        <?php endif; ?>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

</body>
</html>
