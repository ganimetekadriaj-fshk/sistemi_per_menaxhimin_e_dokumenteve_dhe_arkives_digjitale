<?php
// login.php
require_once "auth_guard.php";

if (!empty($_SESSION["user_id"])) {
    $currentRole = function_exists("current_user_role")
        ? current_user_role()
        : strtolower(trim((string)($_SESSION["role"] ?? "user")));
    header("Location: " . ($currentRole === "admin" ? "admin_dashboard.php?page=dashboard" : "user_dashboard.php"));
    exit;
}

$csrf = ensure_csrf_token();
$err = "";
$msg = "";
$activeTab = "login";

$cols = [];
try {
    foreach ($conn->query("SHOW COLUMNS FROM users")->fetchAll() as $c) {
        $field = $c["Field"] ?? $c["field"] ?? "";
        if ($field !== "") {
            $cols[] = $field;
        }
    }
} catch (Throwable $e) {
    $cols = [];
}

$nameCol = in_array("full_name", $cols, true) ? "full_name" : (in_array("emri_plote", $cols, true) ? "emri_plote" : "username");
$roleCol = in_array("role", $cols, true) ? "role" : (in_array("roli", $cols, true) ? "roli" : null);
$passCol = in_array("password_hash", $cols, true) ? "password_hash" : (in_array("fjalekalimi", $cols, true) ? "fjalekalimi" : "password_hash");
$deptCol = in_array("department", $cols, true) ? "department" : (in_array("departamenti", $cols, true) ? "departamenti" : null);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token($_POST["csrf_token"] ?? null)) {
        $err = "Token i pavlefshëm sigurie (CSRF).";
    } elseif (isset($_POST["login_submit"])) {
        $activeTab = "login";
        $loginInput = trim((string)($_POST["email"] ?? ""));
        $password = (string)($_POST["password"] ?? "");

        if ($loginInput === "" || $password === "") {
            $err = "Plotësoni email-in dhe fjalëkalimin.";
        } else {
            try {
                $sel = ["id", "{$nameCol} AS full_name", "username", "email", "{$passCol} AS password_hash"];
                $sel[] = $deptCol !== null ? "{$deptCol} AS department" : "'Arkiv' AS department";
                $sel[] = $roleCol !== null ? "{$roleCol} AS role" : "'user' AS role";

                $stmt = $conn->prepare(
                    "SELECT " . implode(", ", $sel) . "
                     FROM users
                     WHERE email = :em_l OR username = :us_l
                     LIMIT 1"
                );
                $stmt->execute([
                    ":em_l" => $loginInput,
                    ":us_l" => $loginInput,
                ]);
                $user = $stmt->fetch();

                $validPass = false;
                if ($user) {
                    $hash = (string)($user["password_hash"] ?? "");
                    if ($hash !== "" && password_verify($password, $hash)) {
                        $validPass = true;
                    } elseif ($hash !== "" && !str_starts_with($hash, '$2y$') && !str_starts_with($hash, '$argon2') && hash_equals($hash, $password)) {
                        $validPass = true;
                    }
                }

                if ($user && $validPass) {
                    session_regenerate_id(true);
                    $roleClean = (strtolower(trim((string)($user["role"] ?? "user"))) === "admin") ? "admin" : "user";
                    $fullNameVal = (string)($user["full_name"] ?? $user["username"] ?? "Përdorues");

                    $_SESSION["user_id"] = (int)$user["id"];
                    $_SESSION["full_name"] = $fullNameVal;
                    $_SESSION["user_name"] = $fullNameVal;
                    $_SESSION["username"] = (string)($user["username"] ?? "");
                    $_SESSION["email"] = (string)($user["email"] ?? "");
                    $_SESSION["department"] = (string)($user["department"] ?? "Arkiv");
                    $_SESSION["role"] = $roleClean;

                    if ($roleClean === "admin") {
                        header("Location: admin_dashboard.php?page=dashboard");
                        exit;
                    }
                    header("Location: user_dashboard.php");
                    exit;
                }
                $err = "Kredencialet e dhëna nuk janë të sakta.";
            } catch (Throwable $e) {
                $err = "Ndodhi një gabim gjatë kyçjes në sistem.";
            }
        }
    } elseif (isset($_POST["register_submit"])) {
        $activeTab = "register";
        $fullName = trim((string)($_POST["full_name"] ?? ""));
        $email = trim((string)($_POST["email"] ?? ""));
        $department = trim((string)($_POST["department"] ?? "Arkiv"));
        $password = (string)($_POST["password"] ?? "");

        if ($fullName === "" || $email === "" || $password === "") {
            $err = "Plotësoni të gjitha fushat e regjistrimit.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $err = "Shkruani një adresë email të vlefshme.";
        } elseif (strlen($password) < 6) {
            $err = "Fjalëkalimi duhet të ketë të paktën 6 karaktere.";
        } else {
            try {
                $chk = $conn->prepare("SELECT id FROM users WHERE email = :em_r LIMIT 1");
                $chk->execute([":em_r" => $email]);
                if ($chk->fetch()) {
                    $err = "Ky email ekziston tashmë në sistem.";
                } else {
                    $baseUser = preg_replace("/[^a-z0-9._]/i", "", strstr($email, "@", true) ?: "user");
                    $baseUser = substr($baseUser ?: "user", 0, 20);
                    $username = $baseUser . random_int(10, 999);
                    $passHash = password_hash($password, PASSWORD_DEFAULT);
                    $deptClean = $department !== "" ? $department : "Arkiv";

                    $insCols = [$nameCol, "username", "email", $passCol];
                    $insVals = [":fn_r", ":us_r", ":em_r", ":ph_r"];
                    $params = [
                        ":fn_r" => $fullName,
                        ":us_r" => $username,
                        ":em_r" => $email,
                        ":ph_r" => $passHash,
                    ];

                    if ($deptCol !== null) {
                        $insCols[] = $deptCol;
                        $insVals[] = ":dp_r";
                        $params[":dp_r"] = $deptClean;
                    }
                    if ($roleCol !== null) {
                        $insCols[] = $roleCol;
                        $insVals[] = ":rl_r";
                        $params[":rl_r"] = "user";
                    }

                    $ins = $conn->prepare(
                        "INSERT INTO users (" . implode(", ", $insCols) . ")
                         VALUES (" . implode(", ", $insVals) . ")"
                    );
                    $ins->execute($params);

                    $newId = (int)$conn->lastInsertId();
                    session_regenerate_id(true);
                    $_SESSION["user_id"] = $newId;
                    $_SESSION["full_name"] = $fullName;
                    $_SESSION["user_name"] = $fullName;
                    $_SESSION["username"] = $username;
                    $_SESSION["email"] = $email;
                    $_SESSION["department"] = $deptClean;
                    $_SESSION["role"] = "user";

                    header("Location: user_dashboard.php");
                    exit;
                }
            } catch (Throwable $e) {
                $err = "Ndodhi një gabim gjatë regjistrimit të llogarisë.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="sq">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DigiArchive — Arkiva Digjitale, Menaxhim Inteligjent!</title>
    <style>
        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: "Segoe UI", -apple-system, BlinkMacSystemFont, Roboto, sans-serif;
            min-height: 100vh;
            color: #ffffff;
            overflow-x: hidden;
            background:
                radial-gradient(ellipse 42% 45% at 44% 56%, rgba(56, 189, 248, 0.72) 0%, rgba(37, 99, 235, 0.28) 52%, transparent 76%),
                radial-gradient(ellipse 46% 56% at 92% 32%, rgba(192, 132, 252, 0.68) 0%, rgba(126, 34, 206, 0.24) 55%, transparent 78%),
                radial-gradient(ellipse 38% 36% at 14% 18%, rgba(56, 189, 248, 0.45) 0%, transparent 68%),
                radial-gradient(ellipse 58% 44% at 24% 98%, rgba(139, 92, 246, 0.62) 0%, transparent 74%),
                linear-gradient(125deg, #020410 0%, #050b2e 42%, #110f52 72%, #24095c 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            position: relative;
        }

        .bg-neon-layer {
            position: fixed;
            inset: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: 0;
        }

        .login-stage {
            position: relative;
            z-index: 1;
            width: 100%;
            max-width: 1240px;
            display: grid;
            grid-template-columns: 0.9fr 1.08fr 0.96fr;
            gap: 20px;
            align-items: center;
        }

        .left-hero {
            padding-left: 8px;
        }

        .cloud-logo-glow {
            width: 118px;
            height: 86px;
            margin-bottom: 12px;
            filter:
                drop-shadow(0 0 14px rgba(56, 189, 248, 0.95))
                drop-shadow(0 0 32px rgba(59, 130, 246, 0.85))
                drop-shadow(0 0 48px rgba(168, 85, 247, 0.45));
        }

        .brand-main-title {
            font-size: 3rem;
            font-weight: 800;
            letter-spacing: -0.6px;
            line-height: 1.06;
            margin-bottom: 14px;
            color: #ffffff;
            text-shadow: 0 0 24px rgba(56, 189, 248, 0.35);
        }

        .brand-subtitle {
            font-size: 1.4rem;
            font-weight: 600;
            line-height: 1.3;
            color: #f1f5f9;
            margin-bottom: 14px;
        }

        .brand-desc {
            font-size: 0.95rem;
            line-height: 1.5;
            color: #cbd5e1;
            margin-bottom: 26px;
            max-width: 310px;
        }

        .feature-list {
            display: grid;
            gap: 14px;
        }

        .feature-row {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 0.96rem;
            font-weight: 600;
            color: #f8fafc;
        }

        .feature-ico {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: rgba(14, 165, 233, 0.22);
            border: 1px solid rgba(125, 211, 252, 0.65);
            display: grid;
            place-items: center;
            box-shadow: 0 0 16px rgba(56, 189, 248, 0.55);
            flex-shrink: 0;
        }

        .center-visual {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .center-visual svg {
            width: 100%;
            max-width: 455px;
            height: auto;
            filter:
                drop-shadow(0 0 26px rgba(56, 189, 248, 0.72))
                drop-shadow(0 22px 48px rgba(29, 78, 216, 0.65));
        }

        .auth-panel {
            background: linear-gradient(165deg, rgba(16, 32, 98, 0.68) 0%, rgba(7, 15, 52, 0.84) 100%);
            border: 1.5px solid rgba(96, 165, 250, 0.75);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 26px;
            padding: 24px 26px 20px;
            box-shadow:
                0 24px 64px rgba(2, 6, 23, 0.85),
                0 0 36px rgba(56, 189, 248, 0.42),
                inset 0 0 26px rgba(56, 189, 248, 0.18);
        }

        .tab-bar {
            display: grid;
            grid-template-columns: 1fr 1fr;
            background: rgba(5, 11, 40, 0.78);
            border: 1px solid rgba(96, 165, 250, 0.35);
            border-radius: 14px;
            padding: 4px;
            margin-bottom: 20px;
        }

        .tab-btn {
            border: 1px solid transparent;
            background: transparent;
            color: #cbd5e1;
            padding: 10px 12px;
            border-radius: 11px;
            font-size: 0.96rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.18s ease;
        }

        .tab-btn.active {
            background: linear-gradient(180deg, rgba(37, 99, 235, 0.85) 0%, rgba(29, 78, 216, 0.62) 100%);
            border-color: rgba(125, 211, 252, 0.85);
            color: #ffffff;
            box-shadow: 0 0 20px rgba(56, 189, 248, 0.55);
        }

        .inp-box {
            position: relative;
            margin-bottom: 14px;
        }

        .inp-box .left-ico {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: #93c5fd;
            display: flex;
            align-items: center;
            pointer-events: none;
        }

        .inp-box input {
            width: 100%;
            height: 48px;
            padding: 0 42px 0 42px;
            border-radius: 13px;
            border: 1px solid rgba(125, 211, 252, 0.36);
            background: rgba(12, 24, 72, 0.72);
            color: #ffffff;
            font-size: 0.94rem;
            outline: none;
            transition: border-color 0.18s ease, box-shadow 0.18s ease;
        }

        .inp-box input::placeholder {
            color: #cbd5e1;
            opacity: 0.88;
        }

        .inp-box input:focus {
            border-color: #38bdf8;
            box-shadow: 0 0 0 3px rgba(56, 189, 248, 0.25);
        }

        .eye-btn {
            position: absolute;
            right: 13px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #93c5fd;
            cursor: pointer;
            display: flex;
            align-items: center;
        }

        .remember-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 0.82rem;
            color: #e2e8f0;
            margin: 8px 2px 18px;
        }

        .remember-row label {
            display: flex;
            align-items: center;
            gap: 7px;
            cursor: pointer;
        }

        .remember-row input[type="checkbox"] {
            accent-color: #3b82f6;
            width: 15px;
            height: 15px;
        }

        .remember-row a {
            color: #cbd5e1;
            text-decoration: none;
        }

        .remember-row a:hover {
            color: #7dd3fc;
            text-decoration: underline;
        }

        .btn-kycu {
            width: 100%;
            height: 50px;
            border-radius: 999px;
            border: 1.2px solid rgba(147, 197, 253, 0.82);
            background: linear-gradient(90deg, #1668f0 0%, #3b5bfd 52%, #7248ff 100%);
            color: #ffffff;
            font-size: 1.05rem;
            font-weight: 700;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            box-shadow: 0 10px 28px rgba(59, 130, 246, 0.65), 0 0 26px rgba(114, 72, 255, 0.5);
            transition: transform 0.15s ease, filter 0.15s ease;
        }

        .btn-kycu:hover {
            filter: brightness(1.08);
            transform: translateY(-1px);
        }

        .divider-ose {
            display: flex;
            align-items: center;
            gap: 12px;
            color: #cbd5e1;
            font-size: 0.84rem;
            margin: 18px 0 14px;
        }

        .divider-ose::before,
        .divider-ose::after {
            content: "";
            flex: 1;
            height: 1px;
            background: rgba(148, 163, 184, 0.34);
        }

        .social-circles {
            display: flex;
            justify-content: center;
            gap: 16px;
            margin-bottom: 18px;
        }

        .social-circle-btn {
            width: 54px;
            height: 54px;
            border-radius: 50%;
            border: 1.2px solid rgba(125, 211, 252, 0.52);
            background: rgba(14, 27, 82, 0.78);
            display: grid;
            place-items: center;
            cursor: pointer;
            box-shadow: 0 8px 22px rgba(2, 6, 23, 0.6), 0 0 14px rgba(56, 189, 248, 0.24);
            transition: transform 0.15s ease, border-color 0.15s ease;
        }

        .social-circle-btn:hover {
            transform: translateY(-2px);
            border-color: #38bdf8;
        }

        .copyright-line {
            text-align: center;
            font-size: 0.75rem;
            color: #cbd5e1;
            opacity: 0.86;
        }

        .alert-err {
            background: rgba(239, 68, 68, 0.22);
            border: 1px solid rgba(248, 113, 113, 0.6);
            color: #fecaca;
            padding: 9px 12px;
            border-radius: 11px;
            font-size: 0.84rem;
            margin-bottom: 12px;
            text-align: center;
        }

        .alert-ok {
            background: rgba(16, 185, 129, 0.22);
            border: 1px solid rgba(52, 211, 153, 0.6);
            color: #a7f3d0;
            padding: 9px 12px;
            border-radius: 11px;
            font-size: 0.84rem;
            margin-bottom: 12px;
            text-align: center;
        }

        @media (max-width: 1040px) {
            .login-stage {
                grid-template-columns: 1fr;
                max-width: 500px;
            }
            .center-visual {
                display: none;
            }
            .left-hero {
                text-align: center;
                padding-left: 0;
            }
            .brand-desc {
                margin: 0 auto 22px;
            }
            .feature-list {
                justify-content: center;
            }
        }
    </style>
</head>
<body>

<svg class="bg-neon-layer" viewBox="0 0 1440 820" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
    <defs>
        <linearGradient id="neonRibbonBlue" x1="0%" y1="0%" x2="100%" y2="100%">
            <stop offset="0%" stop-color="#38bdf8" stop-opacity="0.72"/>
            <stop offset="50%" stop-color="#2563eb" stop-opacity="0.35"/>
            <stop offset="100%" stop-color="#c084fc" stop-opacity="0.72"/>
        </linearGradient>
        <filter id="softGlow" x="-20%" y="-20%" width="140%" height="140%">
            <feGaussianBlur stdDeviation="8" result="blur"/>
            <feMerge>
                <feMergeNode in="blur"/>
                <feMergeNode in="SourceGraphic"/>
            </feMerge>
        </filter>
    </defs>

    <path d="M-40 90 C 220 260, 440 -20, 720 230 C 980 460, 1180 60, 1490 210"
          fill="none" stroke="url(#neonRibbonBlue)" stroke-width="5" filter="url(#softGlow)"/>
    <path d="M-40 720 C 260 540, 520 820, 860 590 C 1120 410, 1290 680, 1490 490"
          fill="none" stroke="url(#neonRibbonBlue)" stroke-width="5.5" filter="url(#softGlow)"/>
    <path d="M360 -30 C 480 210, 390 540, 620 850"
          fill="none" stroke="rgba(56,189,248,0.35)" stroke-width="4" filter="url(#softGlow)"/>
    <path d="M1140 -30 C 1020 260, 1350 480, 1190 850"
          fill="none" stroke="rgba(192,132,252,0.45)" stroke-width="5" filter="url(#softGlow)"/>
</svg>

<div class="login-stage">
    <div class="left-hero">
        <svg class="cloud-logo-glow" viewBox="0 0 120 86" fill="none" xmlns="http://www.w3.org/2000/svg">
            <defs>
                <linearGradient id="cloudNeonStroke" x1="8" y1="8" x2="112" y2="78" gradientUnits="userSpaceOnUse">
                    <stop offset="0%" stop-color="#bae6fd"/>
                    <stop offset="45%" stop-color="#38bdf8"/>
                    <stop offset="100%" stop-color="#a855f7"/>
                </linearGradient>
                <linearGradient id="cloudNeonFill" x1="60" y1="10" x2="60" y2="76" gradientUnits="userSpaceOnUse">
                    <stop offset="0%" stop-color="#38bdf8" stop-opacity="0.48"/>
                    <stop offset="100%" stop-color="#2563eb" stop-opacity="0.22"/>
                </linearGradient>
            </defs>
            <path d="M32 74H88C100.15 74 110 64.15 110 52C110 40.55 101.26 31.14 90.08 30.1C86.48 14.92 72.84 3.6 56.5 3.6C37.54 3.6 22.18 18.96 22.18 37.92C22.18 38.96 22.22 39.99 22.31 41C12.18 42.36 4.4 51.02 4.4 61.5C4.4 68.4 12.24 74 32 74Z"
                  fill="url(#cloudNeonFill)" stroke="url(#cloudNeonStroke)" stroke-width="4.5"/>
            <path d="M58 60V31M58 31L45 44M58 31L71 44" stroke="#ffffff" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>

        <h1 class="brand-main-title">DigiArchive</h1>
        <div class="brand-subtitle">Arkiva Digjitale,<br>Menaxhim Inteligjent!</div>
        <p class="brand-desc">Ruani, organizoni dhe menaxhoni dokumentet tuaj në mënyrë digjitale.</p>

        <div class="feature-list">
            <div class="feature-row">
                <span class="feature-ico">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#bae6fd" stroke-width="2.2">
                        <path d="M12 2L4 5v6c0 5.5 3.8 10.7 8 12 4.2-1.3 8-6.5 8-12V5l-8-3z"/>
                        <path d="M9 12l2 2 4-4"/>
                    </svg>
                </span>
                <span>Siguri Maksimale</span>
            </div>

            <div class="feature-row">
                <span class="feature-ico">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#bae6fd" stroke-width="2.2">
                        <path d="M17.5 19H9a7 7 0 1 1 6.71-9h1.79a4.5 4.5 0 1 1 0 9Z"/>
                    </svg>
                </span>
                <span>Hapësirë Cloud</span>
            </div>

            <div class="feature-row">
                <span class="feature-ico">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#bae6fd" stroke-width="2.2">
                        <circle cx="12" cy="8" r="4"/>
                        <path d="M5 20a7 7 0 0 1 14 0"/>
                    </svg>
                </span>
                <span>Qasje Kudo</span>
            </div>
        </div>
    </div>

    <div class="center-visual">
        <svg viewBox="0 0 460 430" fill="none" xmlns="http://www.w3.org/2000/svg">
            <defs>
                <radialGradient id="pedestalNeonGlow" cx="50%" cy="50%" r="50%">
                    <stop offset="0%" stop-color="#38bdf8" stop-opacity="0.9"/>
                    <stop offset="50%" stop-color="#2563eb" stop-opacity="0.45"/>
                    <stop offset="100%" stop-color="#2563eb" stop-opacity="0"/>
                </radialGradient>
                <linearGradient id="folderBackGrad" x1="115" y1="75" x2="315" y2="295" gradientUnits="userSpaceOnUse">
                    <stop offset="0%" stop-color="#38bdf8"/>
                    <stop offset="100%" stop-color="#1d4ed8"/>
                </linearGradient>
                <linearGradient id="folderFrontGrad" x1="150" y1="120" x2="355" y2="315" gradientUnits="userSpaceOnUse">
                    <stop offset="0%" stop-color="#7dd3fc"/>
                    <stop offset="48%" stop-color="#3b82f6"/>
                    <stop offset="100%" stop-color="#4f46e5"/>
                </linearGradient>
                <linearGradient id="ringNeonGrad" x1="55" y1="310" x2="405" y2="365" gradientUnits="userSpaceOnUse">
                    <stop offset="0%" stop-color="#2563eb"/>
                    <stop offset="50%" stop-color="#7dd3fc"/>
                    <stop offset="100%" stop-color="#8b5cf6"/>
                </linearGradient>
            </defs>

            <ellipse cx="230" cy="332" rx="198" ry="72" fill="url(#pedestalNeonGlow)"/>

            <ellipse cx="230" cy="346" rx="164" ry="46" fill="#050e36" stroke="url(#ringNeonGrad)" stroke-width="4"/>
            <ellipse cx="230" cy="332" rx="140" ry="38" fill="#091b61" stroke="#38bdf8" stroke-width="3"/>
            <ellipse cx="230" cy="321" rx="114" ry="28" fill="#183ca8" stroke="#bae6fd" stroke-width="2.2"/>

            <rect x="128" y="88" width="132" height="162" rx="12" transform="rotate(-14 128 88)" fill="#1d4ed8" fill-opacity="0.72" stroke="#7dd3fc" stroke-width="1.8"/>
            <path d="M132 108 C132 94 142 86 154 90 L204 106 L222 124 L302 146 C312 149 318 158 318 168 V292 C318 302 308 308 298 304 L144 260 C136 257 132 250 132 241 Z"
                  fill="url(#folderBackGrad)" stroke="#bae6fd" stroke-width="2.2"/>

            <rect x="154" y="102" width="138" height="158" rx="10" transform="rotate(8 154 102)" fill="#e0f2fe" fill-opacity="0.92" stroke="#ffffff" stroke-width="1.6"/>
            <line x1="170" y1="138" x2="260" y2="152" stroke="#2563eb" stroke-width="3.6" stroke-linecap="round"/>
            <line x1="166" y1="158" x2="248" y2="170" stroke="#3b82f6" stroke-width="3.2" stroke-linecap="round"/>

            <path d="M158 144 C158 132 168 126 179 129 L332 164 C342 167 348 176 348 186 V300 C348 310 339 316 329 313 L170 272 C162 270 158 263 158 254 Z"
                  fill="url(#folderFrontGrad)" stroke="#e0f2fe" stroke-width="2.6"/>

            <path d="M234 246 H276 C285 246 292 239 292 230 C292 221.5 285.5 214.5 277.2 213.7 C274.5 202.4 264.3 194 252.2 194 C238.1 194 226.7 205.4 226.7 219.5 C226.7 220.3 226.7 221.1 226.8 221.8 C219.3 222.8 213.5 229.2 213.5 237 C213.5 242.2 219.3 246 234 246 Z"
                  fill="#bae6fd" fill-opacity="0.95"/>
            <path d="M253 236 V214 M253 214 L244 223 M253 214 L262 223" stroke="#1d4ed8" stroke-width="4.4" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
    </div>

    <div class="auth-panel">
        <div class="tab-bar">
            <button type="button" id="btnLoginTab" class="tab-btn <?= $activeTab === 'login' ? 'active' : '' ?>" onclick="showAuthPanel('login')">Kyçja</button>
            <button type="button" id="btnRegisterTab" class="tab-btn <?= $activeTab === 'register' ? 'active' : '' ?>" onclick="showAuthPanel('register')">Regjistrimi</button>
        </div>

        <?php if ($msg !== ""): ?><div class="alert-ok"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
        <?php if ($err !== ""): ?><div class="alert-err"><?= htmlspecialchars($err) ?></div><?php endif; ?>

        <form method="POST" id="loginFormBox" style="<?= $activeTab === 'register' ? 'display:none;' : '' ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">

            <div class="inp-box">
                <span class="left-ico">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="8" r="4"/>
                        <path d="M5 20a7 7 0 0 1 14 0"/>
                    </svg>
                </span>
                <input type="text" name="email" placeholder="Email adresa ose username" required>
            </div>

            <div class="inp-box">
                <span class="left-ico">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="9" cy="15" r="4"/>
                        <path d="M12.5 12.5L20 5M17 8l2 2"/>
                    </svg>
                </span>
                <input type="password" name="password" id="loginPassField" placeholder="Fjalëkalimi" required>
                <button type="button" class="eye-btn" onclick="togglePwd('loginPassField')" title="Shfaq/Fshih">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/>
                        <circle cx="12" cy="12" r="3"/>
                    </svg>
                </button>
            </div>

            <div class="remember-row">
                <label>
                    <input type="checkbox" name="remember" checked>
                    <span>Më mbaj mend</span>
                </label>
                <a href="contact.php">Keni harruar fjalëkalimin?</a>
            </div>

            <button type="submit" name="login_submit" class="btn-kycu">
                <span>Kyçu</span>
                <span>→</span>
            </button>
        </form>

        <form method="POST" id="registerFormBox" style="<?= $activeTab === 'login' ? 'display:none;' : '' ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">

            <div class="inp-box">
                <span class="left-ico">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="8" r="4"/>
                        <path d="M5 20a7 7 0 0 1 14 0"/>
                    </svg>
                </span>
                <input type="text" name="full_name" placeholder="Emri dhe Mbiemri" required>
            </div>

            <div class="inp-box">
                <span class="left-ico">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="5" width="18" height="14" rx="2"/>
                        <path d="m3 7 9 6 9-6"/>
                    </svg>
                </span>
                <input type="email" name="email" placeholder="Email adresa" required>
            </div>

            <div class="inp-box">
                <span class="left-ico">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="9" cy="15" r="4"/>
                        <path d="M12.5 12.5L20 5M17 8l2 2"/>
                    </svg>
                </span>
                <input type="password" name="password" id="regPassField" placeholder="Fjalëkalimi (min. 6 karaktere)" required>
                <button type="button" class="eye-btn" onclick="togglePwd('regPassField')" title="Shfaq/Fshih">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/>
                        <circle cx="12" cy="12" r="3"/>
                    </svg>
                </button>
            </div>

            <button type="submit" name="register_submit" class="btn-kycu">
                <span>Regjistrohu</span>
                <span>→</span>
            </button>
        </form>

        <div class="divider-ose">ose</div>

        <div class="social-circles">
            <button type="button" class="social-circle-btn" onclick="showAuthPanel('login')" title="Google">
                <svg width="22" height="22" viewBox="0 0 24 24">
                    <path fill="#EA4335" d="M12 5c1.6 0 3 .6 4.1 1.6l3.1-3.1C17.3 1.7 14.8 1 12 1 7.4 1 3.5 3.6 1.6 7.4l3.7 2.8C6.2 7.2 8.9 5 12 5z"/>
                    <path fill="#4285F4" d="M23.5 12.3c0-.8-.1-1.6-.2-2.3H12v4.5h6.5c-.3 1.5-1.1 2.8-2.4 3.6l3.7 2.9c2.2-2 3.7-5 3.7-8.7z"/>
                    <path fill="#FBBC05" d="M5.3 14.8c-.2-.8-.4-1.6-.4-2.5s.2-1.7.4-2.5L1.6 7C.6 9 0 11.2 0 13.5s.6 4.5 1.6 6.5l3.7-2.9z"/>
                    <path fill="#34A853" d="M12 24c3.2 0 6-1.1 8-3l-3.7-2.9c-1.1.7-2.5 1.2-4.3 1.2-3.1 0-5.8-2.1-6.7-5l-3.7 2.9C3.5 21.1 7.4 24 12 24z"/>
                </svg>
            </button>

            <button type="button" class="social-circle-btn" onclick="showAuthPanel('login')" title="Apple">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="#ffffff">
                    <path d="M16.365 1.43c0 1.14-.493 2.27-1.177 3.08-.744.9-1.99 1.57-2.987 1.57-.12 0-.23-.02-.3-.03-.01-.06-.04-.22-.04-.39 0-1.15.572-2.27 1.206-2.98.804-.94 2.142-1.64 3.248-1.68.03.13.05.28.05.43zm4.565 15.71c-.03.07-.463 1.58-1.518 3.12-.945 1.34-1.94 2.71-3.43 2.71-1.517 0-1.9-.88-3.63-.88-1.698 0-2.302.91-3.67.91-1.377 0-2.332-1.26-3.428-2.8-1.287-1.82-2.323-4.63-2.323-7.28 0-4.28 2.797-6.55 5.552-6.55 1.448 0 2.675.95 3.6.95.865 0 2.222-1.01 3.902-1.01.613 0 2.886.06 4.374 2.19-.13.09-2.383 1.37-2.383 4.19 0 3.26 2.854 4.42 2.955 4.45z"/>
                </svg>
            </button>

            <button type="button" class="social-circle-btn" onclick="showAuthPanel('login')" title="Microsoft">
                <svg width="20" height="20" viewBox="0 0 24 24">
                    <rect x="2" y="2" width="9" height="9" fill="#F25022"/>
                    <rect x="13" y="2" width="9" height="9" fill="#7FBA00"/>
                    <rect x="2" y="13" width="9" height="9" fill="#00A4EF"/>
                    <rect x="13" y="13" width="9" height="9" fill="#FFB900"/>
                </svg>
            </button>
        </div>

        <div class="copyright-line">DigiArchive © 2026. Të gjitha të drejtat e rezervuara.</div>
    </div>
</div>

<script>
    function showAuthPanel(tab) {
        const isLogin = tab === "login";
        document.getElementById("loginFormBox").style.display = isLogin ? "" : "none";
        document.getElementById("registerFormBox").style.display = isLogin ? "none" : "";
        document.getElementById("btnLoginTab").classList.toggle("active", isLogin);
        document.getElementById("btnRegisterTab").classList.toggle("active", !isLogin);
    }

    function togglePwd(id) {
        const el = document.getElementById(id);
        if (el) {
            el.type = el.type === "password" ? "text" : "password";
        }
    }
</script>
</body>
</html>