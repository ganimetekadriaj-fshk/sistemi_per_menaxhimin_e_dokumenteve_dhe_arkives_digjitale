<?php
// config.php
$host = getenv("DB_HOST") ?: "localhost";
$port = getenv("DB_PORT") ?: "";
$db_name = getenv("DB_NAME") ?: "arkiva_digjitale_db";
$username = getenv("DB_USER") ?: "root";
$password = getenv("DB_PASS") ?: "";

$dsn = $port !== ""
    ? "mysql:host={$host};port={$port};dbname={$db_name};charset=utf8mb4"
    : "mysql:host={$host};dbname={$db_name};charset=utf8mb4";

try {
    $conn = new PDO(
        $dsn,
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    die("Gabim në lidhjen me bazën e të dhënave.");
}

if (!function_exists("da_start_session_safe")) {
    function da_start_session_safe(): void {
        if (session_status() !== PHP_SESSION_NONE) {
            return;
        }
        $isHttps = (!empty($_SERVER["HTTPS"]) && strtolower((string)$_SERVER["HTTPS"]) !== "off")
            || ((int)($_SERVER["SERVER_PORT"] ?? 0) === 443);

        session_set_cookie_params([
            "lifetime" => 0,
            "path" => "/",
            "secure" => $isHttps,
            "httponly" => true,
            "samesite" => "Lax",
        ]);
        session_start();
    }
}

if (!function_exists("ensure_csrf_token")) {
    function ensure_csrf_token(): string {
        da_start_session_safe();
        if (empty($_SESSION["csrf_token"]) || !is_string($_SESSION["csrf_token"])) {
            $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
        }
        return $_SESSION["csrf_token"];
    }
}

if (!function_exists("verify_csrf_token")) {
    function verify_csrf_token(mixed $token): bool {
        da_start_session_safe();
        return is_string($token)
            && $token !== ""
            && isset($_SESSION["csrf_token"])
            && is_string($_SESSION["csrf_token"])
            && hash_equals($_SESSION["csrf_token"], $token);
    }
}