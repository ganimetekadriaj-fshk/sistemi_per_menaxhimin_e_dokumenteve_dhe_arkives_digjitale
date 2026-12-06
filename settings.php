<?php
// settings.php
require_once "auth_guard.php";
require_login();

$csrf = ensure_csrf_token();
$userId = (int)($_SESSION["user_id"] ?? 0);
$sessionRole = current_user_role();
$msg = "";
$err = "";

// Zbulojmë kolonat e tabelës 'users' për kompatibilitet të plotë
$cols = [];
try {
    foreach ($conn->query("SHOW COLUMNS FROM users")->fetchAll() as $c) {
        $cols[] = $c["Field"] ?? $c["field"] ?? "";
    }
} catch (Throwable $e) {
    $cols = [];
}

$nameCol = in_array("full_name", $cols, true) ? "full_name" : (in_array("emri_plote", $cols, true) ? "emri_plote" : "username");
$roleCol = in_array("role", $cols, true) ? "role" : (in_array("roli", $cols, true) ? "roli" : null);
$passCol = in_array("password_hash", $cols, true) ? "password_hash" : (in_array("fjalekalimi", $cols, true) ? "fjalekalimi" : null);
$avatarCol = in_array("avatar_path", $cols, true) ? "avatar_path" : (in_array("foto_path", $cols, true) ? "foto_path" : null);

$currentUser = [
    "id" => $userId,
    "full_name" => (string)($_SESSION["full_name"] ?? $_SESSION["user_name"] ?? "Përdorues"),
    "email" => (string)($_SESSION["email"] ?? "perdorues@arkiva.com"),
    "role_raw" => $sessionRole,
    "role" => $sessionRole === "admin" ? "Admin" : "Përdorues",
    "avatar" => "",
];

if ($userId > 0 && count($cols) > 0) {
    try {
        $sel = ["id", "{$nameCol} AS u_name", "email"];
        $sel[] = $roleCol !== null ? "{$roleCol} AS u_role" : ":srole AS u_role";
        $sel[] = $avatarCol !== null ? "{$avatarCol} AS u_avatar" : "'' AS u_avatar";

        $st = $conn->prepare("SELECT " . implode(", ", $sel) . " FROM users WHERE id = :id LIMIT 1");
        $paramsSel = [":id" => $userId];
        if ($roleCol === null) {
            $paramsSel[":srole"] = $sessionRole;
        }
        $st->execute($paramsSel);
        if ($row = $st->fetch()) {
            $fetchedName = trim((string)($row["u_name"] ?? ""));
            if ($fetchedName !== "") {
                $currentUser["full_name"] = $fetchedName;
                $_SESSION["full_name"] = $fetchedName;
            }
            $currentUser["email"] = (string)($row["email"] ?? $currentUser["email"]);
            $rRaw = strtolower(trim((string)($row["u_role"] ?? $sessionRole)));
            if ($rRaw !== "") {
                $_SESSION["role"] = $rRaw;
                $currentUser["role_raw"] = $rRaw;
                $currentUser["role"] = ($rRaw === "admin") ? "Admin" : "Përdorues";
            }
            $currentUser["avatar"] = (string)($row["u_avatar"] ?? "");
        }
    } catch (Throwable $e) {
        // Injorohet nëse ndodh gabim leximi
    }
}

$isAdmin = ($currentUser["role_raw"] === "admin");
$dashUrl = $isAdmin ? "admin_dashboard.php?page=dashboard" : "user_dashboard.php";

$activeTab = (string)($_GET["tab"] ?? "profili");
$allowedTabs = ["profili", "siguria", "njoftimet", "preferencat", "pamja"];
if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = "profili";
}

$notifNewDocs = (bool)($_SESSION["settings"]["notif_new_docs"] ?? true);
$notifActivity = (bool)($_SESSION["settings"]["notif_activity"] ?? true);
$prefLang = (string)($_SESSION["settings"]["language"] ?? "sq");
$prefTheme = (string)($_SESSION["settings"]["theme"] ?? "neon");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token($_POST["csrf_token"] ?? null)) {
        $err = "Token i pavlefshëm sigurie (CSRF).";
    } else {
        $postAction = (string)($_POST["action"] ?? "");
        if ($postAction === "change_avatar" && isset($_FILES["avatar_file"]) && ($_FILES["avatar_file"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $activeTab = "profili";
            $fErr = (int)($_FILES["avatar_file"]["error"] ?? UPLOAD_ERR_OK);
            $fSize = (int)($_FILES["avatar_file"]["size"] ?? 0);
            $tmpName = (string)($_FILES["avatar_file"]["tmp_name"] ?? "");

            if ($fErr !== UPLOAD_ERR_OK) {
                $err = "Gabim gjatë ngarkimit të fotos.";
            } elseif ($fSize <= 0 || $fSize > 5 * 1024 * 1024) {
                $err = "Fotoja duhet të jetë midis 1B dhe 5MB.";
            } else {
                $ext = strtolower(pathinfo((string)($_FILES["avatar_file"]["name"] ?? ""), PATHINFO_EXTENSION));
                $allowedImg = ["jpg", "jpeg", "png", "webp"];
                $imgInfo = (is_file($tmpName) && function_exists("getimagesize")) ? @getimagesize($tmpName) : false;

                if (!in_array($ext, $allowedImg, true) || $imgInfo === false) {
                    $err = "Lejohen vetëm imazhe të vlefshme JPG, JPEG, PNG ose WEBP.";
                } else {
                    $dir = __DIR__ . DIRECTORY_SEPARATOR . "uploads" . DIRECTORY_SEPARATOR . "avatars";
                    if (!is_dir($dir)) {
                        mkdir($dir, 0775, true);
                    }
                    $fname = "avatar_" . $userId . "_" . bin2hex(random_bytes(6)) . "." . $ext;
                    $dest = $dir . DIRECTORY_SEPARATOR . $fname;

                    if (is_uploaded_file($tmpName) && move_uploaded_file($tmpName, $dest)) {
                        $oldAvatar = $currentUser["avatar"];
                        $relPath = "uploads/avatars/" . $fname;
                        $currentUser["avatar"] = $relPath;

                        if ($avatarCol !== null && $userId > 0) {
                            $conn->prepare("UPDATE users SET {$avatarCol} = :av WHERE id = :id")
                                 ->execute([":av" => $relPath, ":id" => $userId]);
                        }

                        if ($oldAvatar !== "" && str_starts_with(str_replace("\\", "/", $oldAvatar), "uploads/avatars/")) {
                            $oldFull = __DIR__ . DIRECTORY_SEPARATOR . str_replace(["/", "\\"], DIRECTORY_SEPARATOR, $oldAvatar);
                            if (is_file($oldFull)) {
                                @unlink($oldFull);
                            }
                        }

                        $msg = "Fotoja e profilit u përditësua me sukses.";
                    } else {
                        $err = "Nuk u arrit të ruhet fotoja.";
                    }
                }
            }
        } elseif ($postAction === "save_profile") {
            $activeTab = "profili";
            $newName = trim((string)($_POST["full_name"] ?? ""));
            if ($newName === "") {
                $err = "Emri nuk mund të jetë bosh.";
            } else {
                $currentUser["full_name"] = $newName;
                $_SESSION["full_name"] = $newName;
                if ($userId > 0 && in_array($nameCol, $cols, true)) {
                    $conn->prepare("UPDATE users SET {$nameCol} = :nm WHERE id = :id")
                         ->execute([":nm" => $newName, ":id" => $userId]);
                }
                $msg = "Të dhënat e profilit u ruajtën.";
            }
        } elseif ($postAction === "change_password") {
            $activeTab = "siguria";
            $newPass = (string)($_POST["new_password"] ?? "");
            $confPass = (string)($_POST["confirm_password"] ?? "");
            if ($passCol === null) {
                $err = "Kolona e fjalëkalimit nuk u gjet në tabelën users.";
            } elseif (strlen($newPass) < 6) {
                $err = "Fjalëkalimi i ri duhet të ketë të paktën 6 karaktere.";
            } elseif ($newPass !== $confPass) {
                $err = "Konfirmimi i fjalëkalimit nuk përputhet.";
            } elseif ($userId > 0) {
                $conn->prepare("UPDATE users SET {$passCol} = :pw WHERE id = :id")
                     ->execute([":pw" => password_hash($newPass, PASSWORD_DEFAULT), ":id" => $userId]);
                $msg = "Fjalëkalimi u ndryshua me sukses.";
            }
        } elseif ($postAction === "save_notifications") {
            $activeTab = "njoftimet";
            $notifNewDocs = isset($_POST["notif_new_docs"]);
            $notifActivity = isset($_POST["notif_activity"]);
            $_SESSION["settings"]["notif_new_docs"] = $notifNewDocs;
            $_SESSION["settings"]["notif_activity"] = $notifActivity;
            $msg = "Cilësimet e njoftimeve u ruajtën me sukses.";
        } elseif ($postAction === "save_preferences") {
            $activeTab = "preferencat";
            $langVal = in_array($_POST["language"] ?? "sq", ["sq", "en"], true) ? (string)$_POST["language"] : "sq";
            $prefLang = $langVal;
            $_SESSION["settings"]["language"] = $prefLang;
            $msg = "Preferencat u ruajtën me sukses.";
        } elseif ($postAction === "save_appearance") {
            $activeTab = "pamja";
            $prefTheme = (string)($_POST["theme"] ?? "neon");
            $_SESSION["settings"]["theme"] = $prefTheme;
            $msg = "Cilësimet e pamjes u ruajtën me sukses.";
        }
    }
}

$displayName = $currentUser["full_name"] !== "" ? $currentUser["full_name"] : "Përdorues";
$displayRole = $currentUser["role"];
$hasUploadedAvatar = ($currentUser["avatar"] !== "" && is_file(__DIR__ . DIRECTORY_SEPARATOR . str_replace(["/", "\\"], DIRECTORY_SEPARATOR, $currentUser["avatar"])));
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($prefLang) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DigiArchive — Cilësimet</title>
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
            background:
                radial-gradient(ellipse 42% 68% at 0% 45%, rgba(56, 189, 248, 0.68) 0%, transparent 72%),
                radial-gradient(ellipse 48% 72% at 96% 78%, rgba(192, 132, 252, 0.72) 0%, rgba(37, 99, 235, 0.28) 55%, transparent 78%),
                linear-gradient(120deg, #020518 0%, #071347 50%, #190a54 100%);
            padding: 10px;
        }

        .se-outer-shell {
            min-height: calc(100vh - 20px);
            display: grid;
            grid-template-columns: 218px 1fr;
            border-radius: 22px;
            overflow: hidden;
            border: 1.5px solid rgba(125, 211, 252, 0.85);
            box-shadow:
                0 24px 64px rgba(2, 6, 23, 0.92),
                0 0 40px rgba(56, 189, 248, 0.55),
                0 0 56px rgba(168, 85, 247, 0.4);
            background: linear-gradient(180deg, #03071d 0%, #081446 55%, #160c4a 100%);
        }

        .se-sidebar {
            padding: 16px 12px 16px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            color: #ffffff;
        }

        .se-brand {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            margin-bottom: 16px;
        }

        .se-brand svg {
            filter: drop-shadow(0 0 16px rgba(56, 189, 248, 0.95));
        }

        .se-brand-title {
            font-size: 1.45rem;
            font-weight: 800;
            margin-top: 4px;
            color: #ffffff;
            text-shadow: 0 0 14px rgba(56, 189, 248, 0.4);
        }

        .se-nav {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .se-nav a {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 12px;
            border-radius: 10px;
            color: #f1f5f9;
            font-size: 1.02rem;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.15s ease;
        }

        .se-nav a:hover {
            background: rgba(56, 189, 248, 0.18);
            color: #ffffff;
        }

        .se-nav a.active {
            background: linear-gradient(90deg, #1d6ff2 0%, #2563eb 55%, #3b82f6 100%);
            border: 1.2px solid rgba(186, 230, 253, 0.95);
            color: #ffffff;
            font-weight: 700;
            box-shadow: 0 0 22px rgba(56, 189, 248, 0.72), inset 0 0 10px rgba(255, 255, 255, 0.24);
        }

        .se-logout {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 12px 12px 2px;
            color: #f8fafc;
            font-size: 1.02rem;
            font-weight: 600;
            text-decoration: none;
            border-top: 1px solid rgba(125, 211, 252, 0.22);
        }

        .se-main-panel {
            position: relative;
            margin: 6px;
            border-radius: 20px;
            border: 1.8px solid rgba(125, 211, 252, 0.88);
            background:
                radial-gradient(circle at 22% 24%, rgba(56, 189, 248, 0.28) 0%, transparent 45%),
                radial-gradient(circle at 88% 82%, rgba(192, 132, 252, 0.42) 0%, transparent 52%),
                linear-gradient(135deg, rgba(6, 16, 58, 0.95) 0%, rgba(11, 24, 78, 0.93) 55%, rgba(22, 12, 74, 0.96) 100%);
            box-shadow:
                0 0 32px rgba(56, 189, 248, 0.48),
                0 0 48px rgba(168, 85, 247, 0.35),
                inset 0 0 22px rgba(56, 189, 248, 0.18);
            padding: 22px 24px 24px;
            display: flex;
            flex-direction: column;
            gap: 18px;
            overflow: hidden;
        }

        .se-title {
            font-size: 1.6rem;
            font-weight: 800;
            color: #ffffff;
            text-shadow: 0 0 16px rgba(56, 189, 248, 0.35);
        }

        .se-subtitle {
            font-size: 0.92rem;
            color: #cbd5e1;
            margin-top: 3px;
        }

        .se-inner-grid {
            display: grid;
            grid-template-columns: 235px 1fr;
            gap: 20px;
            align-items: stretch;
            flex: 1;
        }

        .se-subnav-card {
            border-radius: 16px;
            border: 1.4px solid rgba(125, 211, 252, 0.65);
            background: rgba(8, 19, 64, 0.72);
            padding: 12px 10px;
            display: flex;
            flex-direction: column;
            gap: 6px;
            box-shadow: 0 0 20px rgba(56, 189, 248, 0.22), inset 0 0 14px rgba(56, 189, 248, 0.1);
        }

        .se-subtab {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 11px 14px;
            border-radius: 11px;
            text-decoration: none;
            color: #e2e8f0;
            font-size: 0.98rem;
            font-weight: 600;
            transition: all 0.15s ease;
        }

        .se-subtab:hover {
            background: rgba(56, 189, 248, 0.16);
            color: #ffffff;
        }

        .se-subtab.active {
            background: linear-gradient(90deg, #1d6ff2 0%, #2563eb 60%, #3b82f6 100%);
            border: 1.2px solid rgba(186, 230, 253, 0.92);
            color: #ffffff;
            font-weight: 700;
            box-shadow: 0 0 20px rgba(56, 189, 248, 0.68), inset 0 0 10px rgba(255, 255, 255, 0.22);
        }

        .se-content-card {
            border-radius: 18px;
            border: 1.6px solid rgba(125, 211, 252, 0.85);
            background:
                radial-gradient(circle at 78% 24%, rgba(192, 132, 252, 0.25) 0%, transparent 48%),
                radial-gradient(circle at 22% 78%, rgba(56, 189, 248, 0.24) 0%, transparent 50%),
                linear-gradient(155deg, rgba(14, 30, 92, 0.88) 0%, rgba(8, 18, 62, 0.94) 100%);
            box-shadow:
                0 14px 34px rgba(2, 6, 23, 0.72),
                0 0 28px rgba(56, 189, 248, 0.36),
                inset 0 0 18px rgba(56, 189, 248, 0.16);
            padding: 26px 28px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            min-height: 310px;
            gap: 18px;
        }

        .se-profile-row {
            display: flex;
            align-items: center;
            gap: 28px;
            flex-wrap: wrap;
        }

        .se-avatar-ring {
            width: 126px;
            height: 126px;
            border-radius: 50%;
            padding: 3px;
            background: linear-gradient(135deg, #38bdf8, #818cf8, #c084fc);
            box-shadow: 0 0 26px rgba(56, 189, 248, 0.72), 0 0 34px rgba(168, 85, 247, 0.42);
            flex-shrink: 0;
        }

        .se-avatar-inner {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            overflow: hidden;
            background: #09174d;
            display: block;
        }

        .se-avatar-inner img,
        .se-avatar-inner svg {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .se-user-meta {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 6px;
        }

        .se-user-name {
            font-size: 1.65rem;
            font-weight: 800;
            color: #ffffff;
            line-height: 1.2;
        }

        .se-user-role {
            font-size: 1.02rem;
            font-weight: 600;
            color: #cbd5e1;
        }

        .se-badge-active {
            display: inline-block;
            margin-top: 2px;
            padding: 4px 14px;
            border-radius: 999px;
            font-size: 0.86rem;
            font-weight: 700;
            color: #dcfce7;
            background: rgba(22, 163, 74, 0.36);
            border: 1.2px solid rgba(74, 222, 128, 0.85);
            box-shadow: 0 0 14px rgba(34, 197, 94, 0.45);
        }

        .btn-change-photo {
            margin-top: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 24px;
            border-radius: 12px;
            border: 1.3px solid rgba(186, 230, 253, 0.95);
            background: linear-gradient(90deg, #1d6ff2 0%, #2563eb 55%, #3b82f6 100%);
            color: #ffffff;
            font-size: 0.95rem;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 0 24px rgba(56, 189, 248, 0.72), inset 0 0 10px rgba(255, 255, 255, 0.22);
            transition: transform 0.15s ease, filter 0.15s ease;
        }

        .btn-change-photo:hover {
            filter: brightness(1.08);
            transform: translateY(-1px);
        }

        .se-form-box {
            max-width: 440px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .se-form-box label {
            font-size: 0.88rem;
            font-weight: 600;
            color: #e2e8f0;
            display: block;
            margin-bottom: 4px;
        }

        .se-form-box input,
        .se-form-box select {
            width: 100%;
            border-radius: 10px;
            border: 1.2px solid rgba(125, 211, 252, 0.65);
            background: rgba(5, 13, 45, 0.88);
            color: #ffffff;
            font-size: 0.92rem;
            padding: 9px 12px;
            outline: none;
        }

        .se-alert-ok {
            background: rgba(22, 163, 74, 0.24);
            color: #dcfce7;
            border: 1px solid rgba(74, 222, 128, 0.75);
            padding: 9px 14px;
            border-radius: 10px;
            font-size: 0.88rem;
            font-weight: 600;
        }

        .se-alert-err {
            background: rgba(220, 38, 38, 0.24);
            color: #fee2e2;
            border: 1px solid rgba(248, 113, 113, 0.75);
            padding: 9px 14px;
            border-radius: 10px;
            font-size: 0.88rem;
            font-weight: 600;
        }

        @media (max-width: 900px) {
            .se-inner-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 820px) {
            .se-outer-shell {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
<div class="se-outer-shell">
    <aside class="se-sidebar">
        <div>
            <div class="se-brand">
                <svg width="56" height="40" viewBox="0 0 120 86" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M32 74H88C100.15 74 110 64.15 110 52C110 40.55 101.26 31.14 90.08 30.1C86.48 14.92 72.84 3.6 56.5 3.6C37.54 3.6 22.18 18.96 22.18 37.92C22.18 38.96 22.22 39.99 22.31 41C12.18 42.36 4.4 51.02 4.4 61.5C4.4 68.4 12.24 74 32 74Z"
                          fill="#38bdf8" fill-opacity="0.38" stroke="#7dd3fc" stroke-width="5"/>
                    <path d="M58 60V31M58 31L45 44M58 31L71 44" stroke="#ffffff" stroke-width="6.2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <div class="se-brand-title">DigiArchive</div>
            </div>

            <nav class="se-nav">
                <a href="<?= htmlspecialchars($dashUrl) ?>">🏠 Dashboard</a>
                <a href="documents.php"><span>📄 Dokumentet</span><span>⌄</span></a>
                <a href="archive.php">🗂️ Arkiva Digjitale</a>
                <?php if ($isAdmin): ?>
                    <a href="admin_dashboard.php?page=categories"><span>📁 Kategoritë</span><span>›</span></a>
                    <a href="users.php">👥 Përdoruesit</a>
                    <a href="history.php">🕒 Historiku</a>
                <?php endif; ?>
                <a href="settings.php" class="active">⚙️ Cilësimet</a>
                <?php if ($isAdmin): ?>
                    <a href="admin_dashboard.php?page=reports">📊 Raportet</a>
                <?php else: ?>
                    <a href="about.php">ℹ️ Rreth Nesh</a>
                    <a href="contact.php">✉️ Kontakti</a>
                <?php endif; ?>
            </nav>
        </div>

        <a href="logout.php" class="se-logout">↪ Dil nga llogaria</a>
    </aside>

    <main class="se-main-panel">
        <div>
            <h1 class="se-title">Cilësimet</h1>
            <p class="se-subtitle">
                <?= $isAdmin
                    ? "Personalizoni profilin, sigurinë dhe preferencat e llogarisë administrative."
                    : "Personalizoni profilin, sigurinë dhe preferencat e llogarisë suaj." ?>
            </p>
        </div>

        <?php if ($msg !== ""): ?><div class="se-alert-ok"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
        <?php if ($err !== ""): ?><div class="se-alert-err"><?= htmlspecialchars($err) ?></div><?php endif; ?>

        <div class="se-inner-grid">
            <div class="se-subnav-card">
                <a href="settings.php?tab=profili" class="se-subtab <?= $activeTab === "profili" ? "active" : "" ?>">
                    <span>👤</span><span>Profili</span>
                </a>
                <a href="settings.php?tab=siguria" class="se-subtab <?= $activeTab === "siguria" ? "active" : "" ?>">
                    <span>🔒</span><span>Siguria</span>
                </a>
                <a href="settings.php?tab=njoftimet" class="se-subtab <?= $activeTab === "njoftimet" ? "active" : "" ?>">
                    <span>🔔</span><span>Njoftimet</span>
                </a>
                <a href="settings.php?tab=preferencat" class="se-subtab <?= $activeTab === "preferencat" ? "active" : "" ?>">
                    <span>⚙️</span><span>Preferencat</span>
                </a>
                <a href="settings.php?tab=pamja" class="se-subtab <?= $activeTab === "pamja" ? "active" : "" ?>">
                    <span>🎨</span><span>Pamja</span>
                </a>
            </div>

            <div class="se-content-card">
                <?php if ($activeTab === "profili"): ?>
                    <div class="se-profile-row">
                        <div class="se-avatar-ring">
                            <div class="se-avatar-inner">
                                <?php if ($hasUploadedAvatar): ?>
                                    <img src="<?= htmlspecialchars($currentUser["avatar"]) ?>" alt="Foto e profilit">
                                <?php else: ?>
                                    <svg viewBox="0 0 120 120" width="120" height="120" xmlns="http://www.w3.org/2000/svg">
                                        <defs>
                                            <radialGradient id="avGlowBg" cx="50%" cy="35%" r="65%">
                                                <stop offset="0%" stop-color="#38bdf8" stop-opacity="0.45"/>
                                                <stop offset="55%" stop-color="#1d4ed8" stop-opacity="0.88"/>
                                                <stop offset="100%" stop-color="#2e1065" stop-opacity="0.98"/>
                                            </radialGradient>
                                            <linearGradient id="avSuitGrad" x1="20" y1="70" x2="100" y2="120" gradientUnits="userSpaceOnUse">
                                                <stop offset="0%" stop-color="#2563eb"/>
                                                <stop offset="100%" stop-color="#1e1b4b"/>
                                            </linearGradient>
                                        </defs>
                                        <rect width="120" height="120" fill="url(#avGlowBg)"/>
                                        <circle cx="60" cy="44" r="22" fill="#f3c6a5"/>
                                        <path d="M36 41 C36 20, 84 20, 84 41 C83 31, 73 27, 60 27 C47 27, 37 31, 36 41 Z" fill="#1e1b18"/>
                                        <path d="M18 120 C22 86, 39 74, 60 74 C81 74, 98 86, 102 120 Z" fill="url(#avSuitGrad)"/>
                                        <polygon points="48,75 60,98 72,75" fill="#e2e8f0"/>
                                        <polygon points="56,79 64,79 60,94" fill="#2563eb"/>
                                    </svg>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="se-user-meta">
                            <div class="se-user-name"><?= htmlspecialchars($displayName) ?></div>
                            <div class="se-user-role"><?= htmlspecialchars($displayRole) ?> • <?= htmlspecialchars($currentUser["email"]) ?></div>
                            <span class="se-badge-active">Aktiv</span>

                            <form method="POST" action="settings.php?tab=profili" enctype="multipart/form-data" id="avatarForm" style="margin-top:4px;">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                                <input type="hidden" name="action" value="change_avatar">
                                <input type="file" name="avatar_file" id="avatarFileInput" accept=".jpg,.jpeg,.png,.webp" style="display:none;" onchange="document.getElementById('avatarForm').submit()">
                                <button type="button" class="btn-change-photo" onclick="document.getElementById('avatarFileInput').click()">
                                    Ndrysho Foto
                                </button>
                            </form>
                        </div>
                    </div>

                    <form method="POST" action="settings.php?tab=profili" class="se-form-box">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                        <input type="hidden" name="action" value="save_profile">
                        <div>
                            <label for="profName">Emri i Plotë</label>
                            <input type="text" id="profName" name="full_name" value="<?= htmlspecialchars($displayName) ?>" required>
                        </div>
                        <button type="submit" class="btn-change-photo" style="margin-top:2px; width:fit-content;">Ruaj Profilin</button>
                    </form>

                <?php elseif ($activeTab === "siguria"): ?>
                    <form method="POST" action="settings.php?tab=siguria" class="se-form-box">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                        <input type="hidden" name="action" value="change_password">
                        <div>
                            <label for="newPass">Fjalëkalimi i ri</label>
                            <input type="password" id="newPass" name="new_password" placeholder="Të paktën 6 karaktere" required>
                        </div>
                        <div>
                            <label for="confPass">Konfirmo fjalëkalimin</label>
                            <input type="password" id="confPass" name="confirm_password" placeholder="Përsërit fjalëkalimin" required>
                        </div>
                        <button type="submit" class="btn-change-photo" style="margin-top:6px; width:fit-content;">Ruaj Fjalëkalimin</button>
                    </form>

                <?php elseif ($activeTab === "njoftimet"): ?>
                    <form method="POST" action="settings.php?tab=njoftimet" class="se-form-box">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                        <input type="hidden" name="action" value="save_notifications">
                        <label><input type="checkbox" name="notif_new_docs" <?= $notifNewDocs ? "checked" : "" ?> style="width:auto; margin-right:8px;"> Njoftime për dokumentet e reja</label>
                        <label><input type="checkbox" name="notif_activity" <?= $notifActivity ? "checked" : "" ?> style="width:auto; margin-right:8px;"> Njoftime për aktivitetet në arkivë</label>
                        <button type="submit" class="btn-change-photo" style="margin-top:6px; width:fit-content;">Ruaj Njoftimet</button>
                    </form>

                <?php elseif ($activeTab === "preferencat"): ?>
                    <form method="POST" action="settings.php?tab=preferencat" class="se-form-box">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                        <input type="hidden" name="action" value="save_preferences">
                        <div>
                            <label for="langSel">Gjuha e ndërfaqes</label>
                            <select id="langSel" name="language">
                                <option value="sq" <?= $prefLang === "sq" ? "selected" : "" ?>>Shqip</option>
                                <option value="en" <?= $prefLang === "en" ? "selected" : "" ?>>English</option>
                            </select>
                        </div>
                        <button type="submit" class="btn-change-photo" style="margin-top:6px; width:fit-content;">Ruaj Preferencat</button>
                    </form>

                <?php else: ?>
                    <form method="POST" action="settings.php?tab=pamja" class="se-form-box">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                        <input type="hidden" name="action" value="save_appearance">
                        <div>
                            <label for="themeSel">Tema vizuale</label>
                            <select id="themeSel" name="theme">
                                <option value="neon" <?= $prefTheme === "neon" ? "selected" : "" ?>>Neon Blu / Vjollcë (Aktiv)</option>
                            </select>
                        </div>
                        <button type="submit" class="btn-change-photo" style="margin-top:6px; width:fit-content;">Ruaj Pamjen</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
</body>
</html>