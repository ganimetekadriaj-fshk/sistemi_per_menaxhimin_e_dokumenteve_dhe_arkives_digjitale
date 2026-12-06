<?php
// logout.php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$_SESSION = [];

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    $cookieOptions = [
        "expires"  => time() - 42000,
        "path"     => (string)($params["path"] ?? "/"),
        "domain"   => (string)($params["domain"] ?? ""),
        "secure"   => (bool)($params["secure"] ?? false),
        "httponly" => (bool)($params["httponly"] ?? true),
    ];
    if (!empty($params["samesite"])) {
        $cookieOptions["samesite"] = (string)$params["samesite"];
    }
    setcookie(session_name(), "", $cookieOptions);
}

session_destroy();
header("Location: login.php");
exit;