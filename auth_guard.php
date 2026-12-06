<?php
// auth_guard.php
require_once __DIR__ . "/config.php";

if (function_exists("da_start_session_safe")) {
    da_start_session_safe();
} elseif (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists("ensure_csrf_token")) {
    function ensure_csrf_token(): string {
        if (empty($_SESSION["csrf_token"]) || !is_string($_SESSION["csrf_token"])) {
            $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
        }
        return $_SESSION["csrf_token"];
    }
}

if (!function_exists("verify_csrf_token")) {
    function verify_csrf_token(?string $token): bool {
        if (empty($_SESSION["csrf_token"]) || !is_string($_SESSION["csrf_token"]) || !is_string($token) || $token === "") {
            return false;
        }
        return hash_equals($_SESSION["csrf_token"], $token);
    }
}

if (!function_exists("is_logged_in")) {
    function is_logged_in(): bool {
        return !empty($_SESSION["user_id"]);
    }
}

if (!function_exists("current_user_role")) {
    function current_user_role(): string {
        $raw = (string)($_SESSION["role"] ?? $_SESSION["roli"] ?? "user");
        $role = strtolower(trim($raw));
        if ($role === "administrator") {
            return "admin";
        }
        return $role !== "" ? $role : "user";
    }
}

if (!function_exists("require_login")) {
    function require_login(): void {
        $currentScript = basename($_SERVER["PHP_SELF"] ?? "");
        if (!is_logged_in() && $currentScript !== "login.php") {
            $reqUri = (string)($_SERVER["REQUEST_URI"] ?? "");
            if (
                $reqUri !== ""
                && str_starts_with($reqUri, "/")
                && !str_starts_with($reqUri, "//")
                && !str_contains($reqUri, "\\")
            ) {
                $_SESSION["return_to"] = $reqUri;
            }
            header("Location: login.php");
            exit;
        }
    }
}

if (!function_exists("require_role")) {
    function require_role(string $role): void {
        require_login();
        $expectedRole = strtolower(trim($role));
        if ($expectedRole === "administrator") {
            $expectedRole = "admin";
        }
        if (current_user_role() !== $expectedRole) {
            if (current_user_role() === "admin") {
                header("Location: admin_dashboard.php?page=dashboard");
                exit;
            }
            header("Location: user_dashboard.php");
            exit;
        }
    }
}

if (!function_exists("resolve_portrait_path")) {
    function resolve_portrait_path(): string {
        $candidates = ["portreti.jpg", "portreti.jpeg", "portreti.png", "Portreti.jpg", "Foto.jpg"];
        foreach ($candidates as $file) {
            if (is_file(__DIR__ . DIRECTORY_SEPARATOR . $file)) {
                return $file;
            }
        }
        return "";
    }
}