<?php
// ============================================================
// gemini.php — Google Gemini API（無料枠あり）とのやりとり
// APIキーは管理画面の「🤖 AI設定」で登録します。
// モデル名はGoogleがよく変更するため、使えるFlashモデルを自動で選びます。
// ============================================================
require_once 'pdo.php';

class GeminiException extends Exception {
    public $kind;
    public function __construct($kind, $message) {
        parent::__construct($message);
        $this->kind = $kind; // not_configured / quota / bad_key / network / bad_response
    }
}

function gemini_base(PDO $pdo) {
    return rtrim(setting_get($pdo, 'ai_base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
}

function gemini_key(PDO $pdo) {
    return trim(setting_get($pdo, 'gemini_api_key', ''));
}

function gemini_http($url, $key, $payload = null, $timeout = 30) {
    $headers = ['x-goog-api-key: ' . $key, 'Content-Type: application/json'];
    $body = $payload === null ? null : json_encode($payload, JSON_UNESCAPED_UNICODE);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $res  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($res === false) throw new GeminiException('network', 'AIサーバーに接続できません: ' . $err);
    } else {
        $ctx = stream_context_create(['http' => [
            'method'        => $body === null ? 'GET' : 'POST',
            'header'        => implode("\r\n", $headers),
            'content'       => $body ?? '',
            'timeout'       => $timeout,
            'ignore_errors' => true,
        ]]);
        $res = @file_get_contents($url, false, $ctx);
        if ($res === false) throw new GeminiException('network', 'AIサーバーに接続できません');
        $code = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) $code = (int)$m[1];
        }
    }

    $data = json_decode($res, true);
    if ($code === 429) throw new GeminiException('quota', 'AIの無料利用枠の上限に達しました。少し時間をおいてください。');
    if ($code === 400 || $code === 401 || $code === 403) {
        $msg = $data['error']['message'] ?? ('HTTP ' . $code);
        if (stripos($msg, 'api key') !== false || $code !== 400) throw new GeminiException('bad_key', 'APIキーが正しくありません: ' . $msg);
        throw new GeminiException('bad_response', $msg);
    }
    if ($code === 404) throw new GeminiException('not_found', $data['error']['message'] ?? 'not found');
    if ($code >= 500 || !is_array($data)) throw new GeminiException('network', 'AIサーバーのエラー (HTTP ' . $code . ')');
    return $data;
}

/** 使うモデルを決める：手動設定 → 自動選択（1日キャッシュ） */
function gemini_model(PDO $pdo, $refresh = false) {
    $manual = trim(setting_get($pdo, 'ai_model', ''));
    if ($manual !== '') return preg_replace('#^models/#', '', $manual);

    $cached = setting_get($pdo, 'ai_model_auto', '');
    $at     = (int)setting_get($pdo, 'ai_model_auto_at', '0');
    if (!$refresh && $cached !== '' && time() - $at < 86400) return $cached;

    $key = gemini_key($pdo);
    if ($key === '') throw new GeminiException('not_configured', 'APIキーが未設定です');

    $data = gemini_http(gemini_base($pdo) . '/models?pageSize=1000', $key);
    $best = null; $bestScore = -1;
    foreach ($data['models'] ?? [] as $m) {
        $name = preg_replace('#^models/#', '', $m['name'] ?? '');
        $methods = $m['supportedGenerationMethods'] ?? [];
        if (!in_array('generateContent', $methods, true)) continue;
        if (stripos($name, 'gemini') === false || stripos($name, 'flash') === false) continue;
        if (preg_match('/image|tts|audio|live|embed|vision|computer|robotics|native|search|realtime/i', $name)) continue;
        $stable  = !preg_match('/preview|exp|latest|\d{2}-\d{2}/i', $name);
        $version = preg_match('/gemini-(\d+(?:\.\d+)?)/', $name, $mm) ? (float)$mm[1] : 0;
        $lite    = stripos($name, 'lite') !== false;
        $score   = ($stable ? 1000 : 0) + ($lite ? 500 : 0) + $version * 10; // 無料枠では lite が速くて安定
        if ($score > $bestScore) { $bestScore = $score; $best = $name; }
    }
    if (!$best) throw new GeminiException('bad_response', '使えるGeminiのFlashモデルが見つかりません');

    setting_set($pdo, 'ai_model_auto', $best);
    setting_set($pdo, 'ai_model_auto_at', (string)time());
    return $best;
}

/** JSONで答えてもらう（混雑・エラーのときは予備のモデルで自動的にやり直す） */
function gemini_json(PDO $pdo, $systemText, array $contents, array $schema, $temperature = 0.4) {
    $key = gemini_key($pdo);
    if ($key === '') throw new GeminiException('not_configured', 'APIキーが未設定です');
    @set_time_limit(60);

    $payload = [
        'systemInstruction' => ['parts' => [['text' => $systemText]]],
        'contents'          => $contents,
        'generationConfig'  => [
            'responseMimeType' => 'application/json',
            'responseSchema'   => $schema,
            'temperature'      => $temperature,
            'maxOutputTokens'  => 4096,
        ],
    ];

    // 使うモデル → 予備のモデル（無料枠はモデルごとに回数制限が別なので、混雑時に有効）
    $fallbacks = array_map('trim', explode(',', setting_get($pdo, 'ai_fallback_models', 'gemini-3.1-flash-lite,gemini-flash-lite-latest')));
    $models = array_values(array_unique(array_filter(array_merge([gemini_model($pdo)], $fallbacks))));

    $started = microtime(true);
    $lastError = null;
    foreach ($models as $i => $model) {
        if ($i > 0 && microtime(true) - $started > 20) break; // 待たせすぎないように
        try {
            $data = gemini_http(gemini_base($pdo) . '/models/' . rawurlencode($model) . ':generateContent', $key, $payload, $i === 0 ? 15 : 12);

            $text = '';
            foreach ($data['candidates'][0]['content']['parts'] ?? [] as $part) {
                if (!empty($part['thought'])) continue;
                $text .= $part['text'] ?? '';
            }
            $json = json_decode(trim($text), true);
            if (!is_array($json) && preg_match('/\{.*\}/s', $text, $m)) $json = json_decode($m[0], true);
            if (!is_array($json)) {
                $reason = $data['candidates'][0]['finishReason'] ?? ($data['promptFeedback']['blockReason'] ?? 'unknown');
                throw new GeminiException('bad_response', 'AIの返答を読み取れませんでした (' . $reason . ')');
            }
            return $json;
        } catch (GeminiException $e) {
            $lastError = $e;
            if (in_array($e->kind, ['bad_key', 'not_configured'], true)) throw $e; // キーの問題はやり直しても無駄
            if ($e->kind === 'not_found' && $i === 0) setting_set($pdo, 'ai_model_auto_at', '0'); // 自動選択をやり直す
        }
    }
    throw $lastError ?: new GeminiException('network', 'AIに接続できませんでした');
}

/** アシスタントとメニュー翻訳で使う、販売中のメニュー一覧 */
function menu_for_ai(PDO $pdo) {
    $cats = [];
    foreach ($pdo->query("SELECT categoryId, categoryName FROM sCategory WHERE state = 1 ORDER BY categoryId") as $c) {
        $cats[(int)$c['categoryId']] = $c['categoryName'];
    }
    $items = [];
    $disc = item_discounts($pdo);
    $sets = set_choices($pdo);
    $canSet = $sets['side'] && $sets['drink'];
    $largeExtra = set_large_extra($pdo);
    foreach ($pdo->query("SELECT id, name, price, category, featured, ingredients, allergens, priceS, priceL, setPrice FROM sItem WHERE state = 1 ORDER BY category, id") as $i) {
        if (!isset($cats[(int)$i['category']])) continue;
        $off = $disc[(int)$i['id']] ?? 0;
        $extra = [];
        if ((int)$i['priceS'] > 0 || (int)$i['priceL'] > 0) {
            $extra['sizes_yen'] = array_filter(['S' => (int)$i['priceS'] > 0 ? promo_price((int)$i['priceS'], $off) : 0,
                'M' => promo_price((int)$i['price'], $off), 'L' => (int)$i['priceL'] > 0 ? promo_price((int)$i['priceL'], $off) : 0]);
        }
        if ($canSet && (int)$i['setPrice'] > 0) {
            $extra['set_price_yen'] = promo_price((int)$i['price'], $off) + (int)$i['setPrice'];
            $extra['large_set_price_yen'] = $extra['set_price_yen'] + $largeExtra;
        }
        $items[] = $extra + [
            'id'          => (int)$i['id'],
            'name'        => $i['name'],
            'price_yen'   => promo_price((int)$i['price'], $off), // キャンペーン中は値引き後
            'regular_price_yen' => (int)$i['price'],
            'limited_time_discount' => $off ? $off . '% off' : '',
            'category'    => $cats[(int)$i['category']],
            'recommended' => (int)$i['featured'] === 1,
            'ingredients' => (string)$i['ingredients'],
            'allergens'   => (string)$i['allergens'],
        ];
    }
    return ['categories' => $cats, 'items' => $items];
}
