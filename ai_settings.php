<?php
// ai_settings.php — AIアシスタントの設定（管理者のみ）
require_once 'auth.php';
require_admin();
require_once 'gemini.php';

$message = ''; $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $key = trim($_POST['api_key'] ?? '');
        if ($key !== '') setting_set($pdo, 'gemini_api_key', $key);
        if (!empty($_POST['clear_key'])) setting_set($pdo, 'gemini_api_key', '');
        setting_set($pdo, 'ai_model', trim($_POST['ai_model'] ?? ''));
        setting_set($pdo, 'ai_model_auto_at', '0'); // モデルを選び直す
        $th = (int)($_POST['busy_threshold'] ?? 5);
        setting_set($pdo, 'busy_threshold', (string)max(1, min(100, $th)));
        $message = '設定を保存しました。';
    }
    if ($action === 'test' || ($action === 'save' && gemini_key($pdo) !== '')) {
        try {
            $model = gemini_model($pdo, true);
            $res = gemini_json($pdo, 'You are a test. Reply in Japanese.',
                [['role' => 'user', 'parts' => [['text' => '「接続テスト成功」と一言で答えてください。']]]],
                ['type' => 'OBJECT', 'properties' => ['reply' => ['type' => 'STRING']], 'required' => ['reply']], 0);
            $message .= ' ✅ AIに接続できました（モデル: ' . $model . '）: ' . ($res['reply'] ?? '');
        } catch (GeminiException $e) {
            $error = '❌ AIに接続できません: ' . $e->getMessage();
        }
    }
}

$key     = gemini_key($pdo);
$keyHint = $key === '' ? '未設定' : '設定済み（…' . substr($key, -4) . '）';
$model   = setting_get($pdo, 'ai_model', '');
$auto    = setting_get($pdo, 'ai_model_auto', '');
$th      = setting_get($pdo, 'busy_threshold', '5');
$kitchen = kitchen_status($pdo);
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI設定 - Burger Queen's Smart Order</title>
    <link rel="icon" href="images/favicon.png">
    <link rel="stylesheet" href="style.css?v=<?php echo filemtime(__DIR__ . '/style.css'); ?>">
    <style>
        .panel { padding: 22px; margin-bottom: 22px; background: #fdf8f3; border: 3px solid #f5bd41; border-radius: 12px; }
        .panel h2 { margin: 0 0 12px; font-size: 1.3rem; }
        .field { margin-bottom: 18px; }
        .field label { display: block; font-weight: 900; margin-bottom: 6px; }
        .field input[type=text], .field input[type=password], .field input[type=number] { width: 100%; box-sizing: border-box; padding: 12px 14px; border: 2px solid #502314; border-radius: 10px; font-size: 1rem; font-family: inherit; }
        .field input[type=number] { width: 120px; }
        .hint { font-size: 0.88rem; color: #6b4a36; margin-top: 6px; line-height: 1.6; }
        .ok { padding: 14px 18px; background: #e8f5ea; border: 2px solid #2d7a3e; color: #2d7a3e; border-radius: 12px; font-weight: 900; margin-bottom: 20px; word-break: break-all; }
        .ng { padding: 14px 18px; background: #ffe8e5; border: 2px solid #d62300; color: #d62300; border-radius: 12px; font-weight: 900; margin-bottom: 20px; word-break: break-all; }
        ol li { margin-bottom: 6px; line-height: 1.6; }
    </style>
</head>
<body>
<div class="container">
    <div style="background: #502314; color: #f5bd41; padding: 30px; border-radius: 16px; margin-bottom: 25px; text-align: center;">
        <h1 style="color: #f5bd41; margin: 0; text-align: center;">🤖 AI設定</h1>
        <p style="margin: 10px 0 0; color: white; font-weight: 600;">AIアシスタント（Google Gemini・無料枠）の設定</p>
    </div>

    <div style="margin-bottom: 20px;"><a href="management.php" class="btn">← 注文管理に戻る</a></div>

    <?php if ($message): ?><div class="ok"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="ng"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <div class="panel">
        <h2>① 無料のAPIキーを取得する</h2>
        <ol>
            <li><a href="https://aistudio.google.com/app/apikey" target="_blank" rel="noopener">Google AI Studio</a> を開いて、Googleアカウントでログイン</li>
            <li>「Create API key（APIキーを作成）」をクリック</li>
            <li>表示されたキー（AIza… で始まる文字列）をコピーして、下に貼り付け</li>
        </ol>
        <p class="hint">クレジットカードの登録は不要です。無料枠には1分あたり・1日あたりの回数制限があります。デモには十分です。</p>
    </div>

    <form method="POST" class="panel">
        <h2>② 設定</h2>
        <input type="hidden" name="action" value="save">

        <div class="field">
            <label>Gemini APIキー（現在: <?php echo htmlspecialchars($keyHint); ?>）</label>
            <input type="password" name="api_key" placeholder="AIza… を貼り付け（変更しない場合は空のまま）" autocomplete="off">
            <?php if ($key !== ''): ?>
                <label style="font-weight:600; margin-top:8px;"><input type="checkbox" name="clear_key" value="1"> キーを削除する</label>
            <?php endif; ?>
        </div>

        <div class="field">
            <label>モデル（通常は空のままでOK）</label>
            <input type="text" name="ai_model" value="<?php echo htmlspecialchars($model); ?>" placeholder="空 = 自動で選択<?php echo $auto ? '（現在: ' . htmlspecialchars($auto) . '）' : ''; ?>">
            <p class="hint">空のままにすると、使えるGeminiのFlashモデルを自動で選びます。</p>
        </div>

        <div class="field">
            <label>混雑とみなす注文数（直近15分）</label>
            <input type="number" name="busy_threshold" min="1" max="100" value="<?php echo (int)$th; ?>">
            <p class="hint">直近15分の注文がこの数を超えると「混雑中」になり、お客様の画面とAIが待ち時間をていねいにお知らせします。
                現在: 直近15分 <?php echo (int)$kitchen['recentOrders']; ?>件 → <?php echo $kitchen['busy'] ? '🔥 混雑中（約' . (int)$kitchen['waitMinutes'] . '分待ち）' : '✅ 通常'; ?></p>
        </div>

        <button type="submit" class="btn">保存してテスト</button>
    </form>

    <form method="POST" class="panel">
        <input type="hidden" name="action" value="test">
        <h2>③ 接続テスト</h2>
        <p class="hint" style="margin-top:0;">保存済みのキーで、AIに接続できるか確認します。</p>
        <button type="submit" class="btn" style="background:#502314; color:#f5bd41;">接続テスト</button>
    </form>
</div>
</body>
</html>
