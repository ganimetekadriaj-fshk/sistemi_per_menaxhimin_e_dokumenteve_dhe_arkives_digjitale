<?php
// users.php
require_once "auth_guard.php";
require_role("admin");

$csrf = ensure_csrf_token();
$msg = "";
$err = "";

// Zbulojmë strukturën e tabelës 'users' për të qenë 100% kompatibil
$colsStmt = $conn->query("SHOW COLUMNS FROM users");
$cols = [];
foreach ($colsStmt->fetchAll() as $c) {
    $cols[] = $c["Field"] ?? $c["field"] ?? "";
}

$nameCol = in_array("full_name", $cols, true) ? "full_name" : (in_array("emri_plote", $cols, true) ? "emri_plote" : "username");
$roleCol = in_array("role", $cols, true) ? "role" : (in_array("roli", $cols, true) ? "roli" : null);
$passCol = in_array("password_hash", $cols, true) ? "password_hash" : (in_array("fjalekalimi", $cols, true) ? "fjalekalimi" : null);
$statusCol = in_array("statusi", $cols, true) ? "statusi" : (in_array("status", $cols, true) ? "status" : null);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token($_POST["csrf_token"] ?? null)) {
        $err = "Token i pavlefshëm sigurie (CSRF).";
    } else {
        $action = $_POST["action"] ?? "create";
        if ($action === "create") {
            $emri = trim((string)($_POST["emri_plote"] ?? $_POST["emri_plotë"] ?? $_POST["emri"] ?? ""));
            $email = trim((string)($_POST["email"] ?? ""));
            $roli = strtolower(trim((string)($_POST["roli"] ?? "user")));
            if (!in_array($roli, ["admin", "user"], true)) {
                $roli = "user";
            }
            $statusi = trim((string)($_POST["statusi"] ?? "Aktiv"));
            $fjalekalimi = (string)($_POST["fjalekalimi"] ?? "123456");

            if ($emri === "" || $email === "") {
                $err = "Plotësoni emrin dhe email-in e përdoruesit.";
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $err = "Shkruani një adresë email-i të vlefshme.";
            } else {
                $check = $conn->prepare("SELECT id FROM users WHERE email = :em LIMIT 1");
                $check->execute([":em" => $email]);
                if ($check->fetch()) {
                    $err = "Ky email ekziston tashmë në sistem.";
                } else {
                    $insertCols = [$nameCol, "email"];
                    $insertVals = [":emp", ":em"];
                    $params = [":emp" => $emri, ":em" => $email];

                    if (in_array("username", $cols, true) && $nameCol !== "username") {
                        $baseU = preg_replace("/[^a-z0-9._]/i", "", strstr($email, "@", true) ?: "user");
                        $insertCols[] = "username";
                        $insertVals[] = ":us";
                        $params[":us"] = ($baseU ?: "user") . random_int(10, 999);
                    }

                    if ($passCol !== null) {
                        $insertCols[] = $passCol;
                        $insertVals[] = ":fj";
                        $params[":fj"] = password_hash($fjalekalimi !== "" ? $fjalekalimi : "123456", PASSWORD_DEFAULT);
                    }

                    if ($roleCol !== null) {
                        $insertCols[] = $roleCol;
                        $insertVals[] = ":rl";
                        $params[":rl"] = $roli;
                    }

                    if ($statusCol !== null) {
                        $insertCols[] = $statusCol;
                        $insertVals[] = ":st";
                        $params[":st"] = $statusi;
                    }

                    if (in_array("department", $cols, true)) {
                        $insertCols[] = "department";
                        $insertVals[] = ":dp";
                        $params[":dp"] = "Arkiv";
                    }

                    $sqlIns = "INSERT INTO users (" . implode(", ", $insertCols) . ") VALUES (" . implode(", ", $insertVals) . ")";
                    $conn->prepare($sqlIns)->execute($params);
                    $msg = "Përdoruesi '{$emri}' u shtua me sukses.";
                }
            }
        } elseif ($action === "toggle_role" || $action === "toggle_status") {
            $uid = (int)($_POST["user_id"] ?? 0);
            if ($uid > 0 && $roleCol !== null) {
                $cur = $conn->prepare("SELECT {$roleCol} AS rval FROM users WHERE id = :id LIMIT 1");
                $cur->execute([":id" => $uid]);
                $rowCur = $cur->fetch();
                if ($rowCur) {
                    $newRole = strtolower((string)$rowCur["rval"]) === "admin" ? "user" : "admin";
                    $conn->prepare("UPDATE users SET {$roleCol} = :rl WHERE id = :id")
                         ->execute([":rl" => $newRole, ":id" => $uid]);
                    $msg = "Roli u përditësua në '{$newRole}'.";
                }
            }
        } elseif ($action === "delete") {
            $uid = (int)($_POST["user_id"] ?? 0);
            $currentUserId = (int)($_SESSION["user_id"] ?? 0);
            if ($uid > 0 && $uid !== $currentUserId) {
                $conn->prepare("DELETE FROM users WHERE id = :id")->execute([":id" => $uid]);
                $msg = "Përdoruesi u fshi me sukses.";
            } elseif ($uid === $currentUserId) {
                $err = "Nuk mund të fshini llogarinë tuaj aktive.";
            }
        }
    }
}

$perPage = 4;
$pageNum = max(1, (int)($_GET["p"] ?? 1));
$totalUsers = (int)$conn->query("SELECT COUNT(*) FROM users")->fetchColumn();
$adminCount = 0;
if ($roleCol !== null) {
    $admStmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE LOWER({$roleCol}) = 'admin'");
    $admStmt->execute();
    $adminCount = (int)$admStmt->fetchColumn();
}
$standardCount = max(0, $totalUsers - $adminCount);

$totalPages = max(1, (int)ceil($totalUsers / $perPage));
if ($pageNum > $totalPages) {
    $pageNum = $totalPages;
}
$offset = ($pageNum - 1) * $perPage;

$selectFields = ["id", "{$nameCol} AS full_name", "email"];
$selectFields[] = $roleCol !== null ? "{$roleCol} AS role_val" : "'user' AS role_val";
$selectFields[] = $statusCol !== null ? "{$statusCol} AS status_val" : "'Aktiv' AS status_val";

$stmt = $conn->prepare(
    "SELECT " . implode(", ", $selectFields) . "
     FROM users
     ORDER BY id ASC
     LIMIT :lim OFFSET :off"
);
$stmt->bindValue(":lim", $perPage, PDO::PARAM_INT);
$stmt->bindValue(":off", $offset, PDO::PARAM_INT);
$stmt->execute();
$users = $stmt->fetchAll();

function getInitials(string $name): string {
    $clean = trim($name);
    if ($clean === "") {
        return "U";
    }
    $parts = preg_split('/\s+/', $clean) ?: [];
    if (count($parts) === 1) {
        return strtoupper(substr($parts[0], 0, 2));
    }
    $first = substr($parts[0], 0, 1);
    $last = substr($parts[count($parts) - 1], 0, 1);
    return strtoupper($first . $last);
}
?>
<!DOCTYPE html>
<html lang="sq">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DigiArchive — Përdoruesit</title>
    <style>
        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: "Segoe UI", -apple-system, BlinkMacSystemFont, Roboto, sans-serif;
            min-height: 100vh;
            color: #f8fafc;
            background:
                radial-gradient(ellipse 44% 68% at 0% 42%, rgba(56, 189, 248, 0.52) 0%, transparent 72%),
                radial-gradient(ellipse 48% 72% at 96% 74%, rgba(139, 92, 246, 0.45) 0%, rgba(37, 99, 235, 0.22) 55%, transparent 78%),
                linear-gradient(120deg, #020518 0%, #071347 50%, #160c4a 100%);
            padding: 10px;
        }

        .us-outer-shell {
            min-height: calc(100vh - 20px);
            display: grid;
            grid-template-columns: 218px 1fr;
            border-radius: 22px;
            overflow: hidden;
            border: 1.5px solid rgba(125, 211, 252, 0.78);
            box-shadow:
                0 24px 64px rgba(2, 6, 23, 0.9),
                0 0 32px rgba(56, 189, 248, 0.36),
                0 0 44px rgba(139, 92, 246, 0.24);
            background: linear-gradient(180deg, #03071d 0%, #081446 55%, #150c47 100%);
        }

        .us-sidebar {
            padding: 16px 12px 16px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            color: #ffffff;
        }

        .us-brand {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            margin-bottom: 16px;
        }

        .us-brand svg {
            filter: drop-shadow(0 0 14px rgba(56, 189, 248, 0.72));
        }

        .us-brand-title {
            font-size: 1.45rem;
            font-weight: 800;
            margin-top: 4px;
            color: #ffffff;
            text-shadow: 0 0 12px rgba(125, 211, 252, 0.35);
        }

        .us-nav {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .us-nav a {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 12px;
            border-radius: 10px;
            color: #e2e8f0;
            font-size: 1.02rem;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.15s ease;
        }

        .us-nav a:hover {
            background: rgba(56, 189, 248, 0.15);
            color: #ffffff;
        }

        .us-nav a.active {
            background: linear-gradient(90deg, #1d6ff2 0%, #2563eb 55%, #3b82f6 100%);
            border: 1.2px solid rgba(186, 230, 253, 0.88);
            color: #ffffff;
            font-weight: 700;
            box-shadow: 0 0 18px rgba(56, 189, 248, 0.48), inset 0 0 8px rgba(255, 255, 255, 0.18);
        }

        .us-logout {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 12px 12px 2px;
            color: #e2e8f0;
            font-size: 1.02rem;
            font-weight: 600;
            text-decoration: none;
            border-top: 1px solid rgba(125, 211, 252, 0.2);
        }

        .us-logout:hover {
            color: #fda4af;
        }

        .us-main-panel {
            position: relative;
            margin: 6px;
            border-radius: 20px;
            border: 1.6px solid rgba(125, 211, 252, 0.8);
            background:
                radial-gradient(circle at 18% 22%, rgba(56, 189, 248, 0.22) 0%, transparent 46%),
                radial-gradient(circle at 88% 78%, rgba(139, 92, 246, 0.28) 0%, transparent 52%),
                linear-gradient(135deg, rgba(6, 16, 58, 0.95) 0%, rgba(11, 24, 78, 0.94) 55%, rgba(20, 11, 68, 0.96) 100%);
            box-shadow:
                0 0 26px rgba(56, 189, 248, 0.34),
                0 0 38px rgba(139, 92, 246, 0.24),
                inset 0 0 18px rgba(56, 189, 248, 0.14);
            padding: 20px 24px 22px;
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .us-top-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
        }

        .us-title {
            font-size: 1.55rem;
            font-weight: 800;
            color: #ffffff;
            text-shadow: 0 0 14px rgba(125, 211, 252, 0.28);
        }

        .us-subtitle {
            font-size: 0.9rem;
            color: #cbd5e1;
            margin-top: 2px;
        }

        .us-mini-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
        }

        .us-stat-chip {
            border-radius: 14px;
            padding: 10px 14px;
            background: linear-gradient(150deg, rgba(13, 28, 86, 0.86), rgba(7, 15, 50, 0.94));
            border: 1.2px solid rgba(125, 211, 252, 0.55);
            box-shadow: 0 8px 20px rgba(2, 6, 23, 0.45), inset 0 0 10px rgba(56, 189, 248, 0.1);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .us-stat-chip.violet {
            border-color: rgba(192, 132, 252, 0.6);
        }

        .us-stat-chip.mint {
            border-color: rgba(52, 211, 153, 0.6);
        }

        .us-stat-lbl {
            font-size: 0.8rem;
            color: #cbd5e1;
            font-weight: 600;
        }

        .us-stat-val {
            font-size: 1.22rem;
            font-weight: 800;
            color: #ffffff;
        }

        .btn-add-user-glow {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 10px 18px;
            border-radius: 12px;
            border: 1.2px solid rgba(186, 230, 253, 0.88);
            background: linear-gradient(90deg, #1d6ff2 0%, #3b5bfd 55%, #6d28d9 100%);
            color: #ffffff;
            font-size: 0.92rem;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 0 18px rgba(56, 189, 248, 0.42), 0 6px 16px rgba(2, 6, 23, 0.45);
            transition: transform 0.15s ease, filter 0.15s ease;
        }

        .btn-add-user-glow:hover {
            filter: brightness(1.08);
            transform: translateY(-1px);
        }

        .us-table-frame {
            border-radius: 16px;
            border: 1.4px solid rgba(125, 211, 252, 0.72);
            background: rgba(8, 19, 64, 0.8);
            box-shadow:
                0 12px 28px rgba(2, 6, 23, 0.62),
                0 0 22px rgba(56, 189, 248, 0.24),
                inset 0 0 14px rgba(56, 189, 248, 0.12);
            overflow-x: auto;
        }

        table.us-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 680px;
        }

        table.us-table th {
            text-align: left;
            padding: 13px 16px;
            font-size: 0.9rem;
            font-weight: 700;
            color: #e2e8f0;
            border-bottom: 1.2px solid rgba(125, 211, 252, 0.32);
            background: rgba(13, 28, 86, 0.82);
        }

        table.us-table td {
            padding: 13px 16px;
            font-size: 0.94rem;
            color: #f8fafc;
            border-bottom: 1px solid rgba(125, 211, 252, 0.16);
            vertical-align: middle;
        }

        table.us-table tbody tr:hover {
            background: rgba(56, 189, 248, 0.11);
            box-shadow: inset 3px 0 0 #7dd3fc;
        }

        table.us-table tbody tr:last-child td {
            border-bottom: none;
        }

        .us-user-cell {
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 600;
        }

        .us-avatar-badge {
            width: 33px;
            height: 33px;
            border-radius: 50%;
            background: linear-gradient(135deg, #38bdf8, #2563eb 60%, #7c3aed 100%);
            border: 1.5px solid #bae6fd;
            color: #ffffff;
            font-size: 0.78rem;
            font-weight: 800;
            display: grid;
            place-items: center;
            flex-shrink: 0;
            box-shadow: 0 0 12px rgba(56, 189, 248, 0.45);
        }

        .us-role-pill {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 999px;
            font-size: 0.8rem;
            font-weight: 700;
            color: #e0f2fe;
            background: rgba(37, 99, 235, 0.38);
            border: 1px solid rgba(125, 211, 252, 0.68);
        }

        .us-role-pill.is-admin {
            color: #ede9fe;
            background: rgba(109, 40, 217, 0.42);
            border-color: rgba(196, 181, 253, 0.78);
        }

        .us-status-pill {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 999px;
            font-size: 0.8rem;
            font-weight: 700;
            color: #dcfce7;
            background: rgba(22, 163, 74, 0.32);
            border: 1px solid rgba(74, 222, 128, 0.72);
        }

        .us-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .us-icon-btn {
            background: rgba(15, 29, 86, 0.6);
            border: 1px solid rgba(125, 211, 252, 0.28);
            cursor: pointer;
            font-size: 0.98rem;
            padding: 5px 7px;
            border-radius: 8px;
            transition: transform 0.14s ease, border-color 0.14s ease;
        }

        .us-icon-btn:hover {
            transform: scale(1.1);
            border-color: rgba(186, 230, 253, 0.75);
        }

        .us-pagination {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px;
            border-top: 1px solid rgba(125, 211, 252, 0.22);
        }

        .us-page-link {
            min-width: 30px;
            height: 30px;
            padding: 0 8px;
            border-radius: 8px;
            display: inline-grid;
            place-items: center;
            text-decoration: none;
            color: #e2e8f0;
            font-size: 0.88rem;
            font-weight: 700;
            border: 1px solid transparent;
        }

        .us-page-link:hover {
            background: rgba(56, 189, 248, 0.16);
            color: #ffffff;
        }

        .us-page-link.active {
            background: linear-gradient(135deg, #2563eb, #3b82f6);
            border-color: #bae6fd;
            color: #ffffff;
            box-shadow: 0 0 14px rgba(56, 189, 248, 0.55);
        }

        .us-alert-ok {
            background: rgba(22, 163, 74, 0.2);
            color: #dcfce7;
            border: 1px solid rgba(74, 222, 128, 0.68);
            padding: 9px 14px;
            border-radius: 10px;
            font-size: 0.88rem;
            font-weight: 600;
        }

        .us-alert-err {
            background: rgba(220, 38, 38, 0.2);
            color: #fee2e2;
            border: 1px solid rgba(248, 113, 113, 0.68);
            padding: 9px 14px;
            border-radius: 10px;
            font-size: 0.88rem;
            font-weight: 600;
        }

        .us-modal-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(2, 6, 23, 0.76);
            backdrop-filter: blur(4px);
            z-index: 50;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }

        .us-modal-backdrop.open {
            display: flex;
        }

        .us-modal-card {
            width: 100%;
            max-width: 440px;
            border-radius: 18px;
            border: 1.5px solid rgba(125, 211, 252, 0.88);
            background: linear-gradient(155deg, #091854 0%, #160d4d 100%);
            box-shadow: 0 0 34px rgba(56, 189, 248, 0.42);
            padding: 22px;
            color: #ffffff;
        }

        .us-modal-title {
            font-size: 1.2rem;
            font-weight: 800;
            margin-bottom: 14px;
        }

        .us-form-group {
            margin-bottom: 12px;
        }

        .us-form-group label {
            display: block;
            font-size: 0.85rem;
            font-weight: 600;
            margin-bottom: 5px;
            color: #e2e8f0;
        }

        .us-form-group input,
        .us-form-group select {
            width: 100%;
            border-radius: 10px;
            border: 1.2px solid rgba(125, 211, 252, 0.62);
            background: rgba(5, 13, 45, 0.88);
            color: #ffffff;
            font-size: 0.9rem;
            padding: 9px 12px;
            outline: none;
        }

        .us-modal-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 16px;
        }

        .btn-cancel-soft {
            padding: 8px 14px;
            border-radius: 9px;
            border: 1px solid rgba(148, 163, 184, 0.5);
            background: transparent;
            color: #e2e8f0;
            font-weight: 600;
            cursor: pointer;
        }

        @media (max-width: 820px) {
            .us-outer-shell {
                grid-template-columns: 1fr;
            }
            .us-mini-stats {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
<div class="us-outer-shell">
    <aside class="us-sidebar">
        <div>
            <div class="us-brand">
                <svg width="56" height="40" viewBox="0 0 120 86" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M32 74H88C100.15 74 110 64.15 110 52C110 40.55 101.26 31.14 90.08 30.1C86.48 14.92 72.84 3.6 56.5 3.6C37.54 3.6 22.18 18.96 22.18 37.92C22.18 38.96 22.22 39.99 22.31 41C12.18 42.36 4.4 51.02 4.4 61.5C4.4 68.4 12.24 74 32 74Z"
                          fill="#38bdf8" fill-opacity="0.38" stroke="#7dd3fc" stroke-width="5"/>
                    <path d="M58 60V31M58 31L45 44M58 31L71 44" stroke="#ffffff" stroke-width="6.2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <div class="us-brand-title">DigiArchive</div>
            </div>

            <nav class="us-nav">
                <a href="admin_dashboard.php?page=dashboard">🏠 Dashboard</a>
                <a href="documents.php"><span>📄 Dokumentet</span><span>⌄</span></a>
                <a href="archive.php">🗂️ Arkiva Digjitale</a>
                <a href="admin_dashboard.php?page=categories"><span>📁 Kategoritë</span><span>›</span></a>
                <a href="users.php" class="active">👥 Përdoruesit</a>
                <a href="history.php">🕒 Historiku</a>
                <a href="settings.php">⚙️ Cilësimet</a>
                <a href="admin_dashboard.php?page=reports">📊 Raportet</a>
            </nav>
        </div>

        <a href="logout.php" class="us-logout">↪ Dil nga llogaria</a>
    </aside>

    <main class="us-main-panel">
        <div class="us-top-bar">
            <div>
                <h1 class="us-title">Përdoruesit</h1>
                <p class="us-subtitle">Menaxhoni përdoruesit e sistemit.</p>
            </div>

            <button type="button" class="btn-add-user-glow" onclick="openAddUserModal()">
                <span>+</span>
                <span>Shto Përdorues</span>
            </button>
        </div>

        <div class="us-mini-stats">
            <div class="us-stat-chip mint">
                <span class="us-stat-lbl">👥 Totali Përdoruesve</span>
                <span class="us-stat-val"><?= $totalUsers ?></span>
            </div>
            <div class="us-stat-chip violet">
                <span class="us-stat-lbl">🛡️ Administratorë</span>
                <span class="us-stat-val"><?= $adminCount ?></span>
            </div>
            <div class="us-stat-chip">
                <span class="us-stat-lbl">👤 Përdorues Standardë</span>
                <span class="us-stat-val"><?= $standardCount ?></span>
            </div>
        </div>

        <?php if ($msg !== ""): ?><div class="us-alert-ok"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
        <?php if ($err !== ""): ?><div class="us-alert-err"><?= htmlspecialchars($err) ?></div><?php endif; ?>

        <div class="us-table-frame">
            <table class="us-table">
                <thead>
                    <tr>
                        <th>👤 Emri</th>
                        <th>Email</th>
                        <th>Roli</th>
                        <th>Status</th>
                        <th>Veprime</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                        <?php
                            $fullName = (string)($u["full_name"] ?? "");
                            $emailVal = (string)($u["email"] ?? "");
                            $roleVal = (string)($u["role_val"] ?? "user");
                            $statusVal = (string)($u["status_val"] ?? "Aktiv");
                            $uid = (int)($u["id"] ?? 0);
                            $isAdminRole = strtolower($roleVal) === "admin";
                        ?>
                        <tr>
                            <td>
                                <div class="us-user-cell">
                                    <span class="us-avatar-badge"><?= htmlspecialchars(getInitials($fullName)) ?></span>
                                    <span><?= htmlspecialchars($fullName) ?></span>
                                </div>
                            </td>
                            <td><?= htmlspecialchars($emailVal) ?></td>
                            <td><span class="us-role-pill <?= $isAdminRole ? "is-admin" : "" ?>"><?= htmlspecialchars($roleVal) ?></span></td>
                            <td><span class="us-status-pill"><?= htmlspecialchars($statusVal) ?></span></td>
                            <td>
                                <div class="us-actions">
                                    <form method="POST" style="display:inline;" title="Ndrysho rolin">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                                        <input type="hidden" name="action" value="toggle_role">
                                        <input type="hidden" name="user_id" value="<?= $uid ?>">
                                        <button type="submit" class="us-icon-btn edit-btn">✏️</button>
                                    </form>

                                    <form method="POST" style="display:inline;" onsubmit="return confirm('A jeni të sigurt që doni ta fshini këtë përdorues?');" title="Fshi përdoruesin">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="user_id" value="<?= $uid ?>">
                                        <button type="submit" class="us-icon-btn del-btn">🗑️</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="us-pagination">
                <a href="users.php?p=<?= max(1, $pageNum - 1) ?>" class="us-page-link">&lt;</a>
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="users.php?p=<?= $i ?>" class="us-page-link <?= $i === $pageNum ? "active" : "" ?>"><?= $i ?></a>
                <?php endfor; ?>
                <a href="users.php?p=<?= min($totalPages, $pageNum + 1) ?>" class="us-page-link">&gt;</a>
            </div>
        </div>
    </main>
</div>

<div class="us-modal-backdrop" id="addUserModal">
    <div class="us-modal-card">
        <div class="us-modal-title">+ Shto Përdorues të Ri</div>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <input type="hidden" name="action" value="create">

            <div class="us-form-group">
                <label for="uFullName">Emri i Plotë</label>
                <input type="text" id="uFullName" name="emri_plote" placeholder="p.sh. Arta Kadrijaj" required>
            </div>

            <div class="us-form-group">
                <label for="uEmail">Email</label>
                <input type="email" id="uEmail" name="email" placeholder="arta@digiarchive.com" required>
            </div>

            <div class="us-form-group">
                <label for="uRole">Roli</label>
                <select id="uRole" name="roli">
                    <option value="user" selected>user</option>
                    <option value="admin">admin</option>
                </select>
            </div>

            <div class="us-form-group">
                <label for="uPass">Fjalëkalimi fillestar</label>
                <input type="password" id="uPass" name="fjalekalimi" value="123456" required>
            </div>

            <div class="us-modal-actions">
                <button type="button" class="btn-cancel-soft" onclick="closeAddUserModal()">Anulo</button>
                <button type="submit" class="btn-add-user-glow">Ruaj Përdoruesin</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openAddUserModal() {
        document.getElementById("addUserModal")?.classList.add("open");
    }
    function closeAddUserModal() {
        document.getElementById("addUserModal")?.classList.remove("open");
    }
</script>
</body>
</html>