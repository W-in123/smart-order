<?php
// translate.php?lang=en — メニューと画面の文言を指定の言語に翻訳して返す（結果は保存して再利用）
require_once 'gemini.php';
header('Content-Type: application/json; charset=UTF-8');

function out($arr) { echo json_encode($arr, JSON_UNESCAPED_UNICODE); exit; }

$lang = $_GET['lang'] ?? '';
if (!preg_match('/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,4})?$/', $lang)) out(['status' => 'error', 'message' => 'invalid lang']);
if (strtolower($lang) === 'ja') out(['status' => 'success', 'lang' => 'ja', 'original' => true]);

$menu = menu_for_ai($pdo);
$ui   = require __DIR__ . '/ui_strings.php';

$source = [
    'categories' => array_map(fn($id, $name) => ['id' => $id, 'name' => $name], array_keys($menu['categories']), $menu['categories']),
    'items'      => array_map(fn($i) => ['id' => $i['id'], 'name' => $i['name'], 'ingredients' => $i['ingredients'], 'allergens' => $i['allergens']], $menu['items']),
    'ui'         => array_map(fn($k, $v) => ['key' => $k, 'text' => $v], array_keys($ui), $ui),
    'promos'     => array_map(fn($p) => ['id' => $p['id'], 'title' => $p['title'], 'message' => $p['message']], active_promotions($pdo)),
];
$cacheKey = $lang . ':' . md5(json_encode($source, JSON_UNESCAPED_UNICODE));

$stmt = $pdo->prepare("SELECT json FROM sTranslation WHERE cacheKey = :k");
$stmt->execute([':k' => $cacheKey]);
if ($cached = $stmt->fetchColumn()) {
    out(['status' => 'success', 'lang' => $lang, 'cached' => true] + json_decode($cached, true));
}

// 使いすぎ防止：新しい翻訳は1人10分で5言語まで
if (session_status() === PHP_SESSION_NONE) session_start();
$now = time();
$_SESSION['tr_hits'] = array_values(array_filter($_SESSION['tr_hits'] ?? [], fn($t) => $t > $now - 600));
if (count($_SESSION['tr_hits']) >= 5) out(['status' => 'error', 'kind' => 'quota', 'message' => 'Please wait a moment and try again.']);
$_SESSION['tr_hits'][] = $now;

$system = "You translate a Japanese burger restaurant's menu and app screen texts into the language with code \"{$lang}\".
- Translate naturally for restaurant customers. Keep emoji. Keep placeholders like {min}, {ok}, {ng} exactly.
- Menu item names: short, natural names a customer would understand (for example \"Cheese Whopper\", not a long description).
- Allergen lists: translate each allergen, keep them comma-separated. Keep empty strings empty.
- Return every id and key you were given, exactly once.";

$schema = [
    'type' => 'OBJECT',
    'properties' => [
        'languageName' => ['type' => 'STRING'],
        'categories' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
            'id' => ['type' => 'INTEGER'], 'name' => ['type' => 'STRING']], 'required' => ['id', 'name']]],
        'items' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
            'id' => ['type' => 'INTEGER'], 'name' => ['type' => 'STRING'],
            'ingredients' => ['type' => 'STRING'], 'allergens' => ['type' => 'STRING']], 'required' => ['id', 'name', 'ingredients', 'allergens']]],
        'ui' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
            'key' => ['type' => 'STRING'], 'text' => ['type' => 'STRING']], 'required' => ['key', 'text']]],
        'promos' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
            'id' => ['type' => 'INTEGER'], 'title' => ['type' => 'STRING'], 'message' => ['type' => 'STRING']], 'required' => ['id', 'title', 'message']]],
    ],
    'required' => ['languageName', 'categories', 'items', 'ui', 'promos'],
];

try {
    $res = gemini_json($pdo, $system, [['role' => 'user', 'parts' => [['text' => json_encode($source, JSON_UNESCAPED_UNICODE)]]]], $schema, 0.2);
} catch (GeminiException $e) {
    out(['status' => 'error', 'kind' => $e->kind, 'message' => $e->getMessage()]);
}

// 形を整える（id/key → 訳）。抜けがあれば日本語のまま
$result = ['languageName' => (string)($res['languageName'] ?? $lang), 'categories' => [], 'items' => [], 'ui' => [], 'promos' => new stdClass()];
foreach ($res['categories'] ?? [] as $c) if (isset($menu['categories'][(int)($c['id'] ?? 0)])) $result['categories'][(int)$c['id']] = (string)$c['name'];
$known = array_column($menu['items'], null, 'id');
foreach ($res['items'] ?? [] as $i) {
    $id = (int)($i['id'] ?? 0);
    if (!isset($known[$id])) continue;
    $result['items'][$id] = ['name' => (string)$i['name'], 'ingredients' => (string)($i['ingredients'] ?? ''), 'allergens' => (string)($i['allergens'] ?? '')];
}
foreach ($res['ui'] ?? [] as $u) if (isset($ui[$u['key'] ?? ''])) $result['ui'][$u['key']] = (string)$u['text'];
$promoIds = array_column($source['promos'], 'id');
foreach ($res['promos'] ?? [] as $p) {
    if (in_array((int)($p['id'] ?? 0), $promoIds, true)) $result['promos']->{(int)$p['id']} = ['title' => (string)$p['title'], 'message' => (string)($p['message'] ?? '')];
}

$stmt = $pdo->prepare("INSERT OR REPLACE INTO sTranslation (cacheKey, json, createdAt) VALUES (:k, :j, :now)");
$stmt->execute([':k' => $cacheKey, ':j' => json_encode($result, JSON_UNESCAPED_UNICODE), ':now' => date('Y-m-d H:i:s')]);

out(['status' => 'success', 'lang' => $lang, 'cached' => false] + $result);
