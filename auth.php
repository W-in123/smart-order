<?php
// ============================================================
// auth.php — 管理画面のかんたんパスワード保護（デモ用）
// ★ パスワードは好きなものに変えてください
// ============================================================
define('ADMIN_PASSWORD', 'demo1234');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function is_admin() {
    return !empty($_SESSION['is_admin']);
}

// 管理ページの先頭で呼ぶ。ログインしていなければログイン画面へ。
function require_admin() {
    if (!is_admin()) {
        $next = basename(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
        $query = parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY);
        if ($query) $next .= '?' . $query;
        header('Location: login.php?next=' . urlencode($next));
        exit;
    }
}
