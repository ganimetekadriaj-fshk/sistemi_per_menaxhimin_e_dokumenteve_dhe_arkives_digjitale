<?php
// user_dashboard.php
require_once "auth_guard.php";
require_login();

$userId = (int)($_SESSION["user_id"] ?? 0);
$userName = (string)($_SESSION["full_name"] ?? $_SESSION["user_name"] ?? "Përdorues");
$userRole = current_user_role();

if ($userRole === "admin") {
    header("Location: admin_dashboard.php?page=dashboard");
    exit;
}

$userInitials = "";
$nameParts = preg_split('/\s+/', trim($userName)) ?: [];
foreach (array_slice($nameParts, 0, 2) as $part) {
    if ($part !== "") {
        $userInitials .= strtoupper(substr($part, 0, 1));
    }
}
if ($userInitials === "") {
    $userInitials = "PD";
}

$q = trim((string)($_GET["q"] ?? ""));
$dbError = "";
$myTotalDocs = 0;
$myActiveDocs = 0;
$myArchivedDocs = 0;
$recentDocs = [];

try {
    $stmtTotal = $conn->prepare("SELECT COUNT(*) FROM dokumentet WHERE owner_id = :uid");
    $stmtTotal->execute([":uid" => $userId]);
    $myTotalDocs = (int)$stmtTotal->fetchColumn();

    $stmtActive = $conn->prepare("SELECT COUNT(*) FROM dokumentet WHERE owner_id = :uid AND statusi = 'Aktiv'");
    $stmtActive->execute([":uid" => $userId]);
    $myActiveDocs = (int)$stmtActive->fetchColumn();

    $stmtArchived = $conn->prepare("SELECT COUNT(*) FROM dokumentet WHERE owner_id = :uid AND statusi = 'I arkivuar'");
    $stmtArchived->execute([":uid" => $userId]);
    $myArchivedDocs = (int)$stmtArchived->fetchColumn();

    $sqlDocs = "SELECT d.id, d.titulli, d.numri_protokollit, d.statusi, d.versioni,
                       d.foto_path, d.created_at, k.emri AS kategoria
                FROM dokumentet d
                INNER JOIN kategorite k ON d.kategoria_id = k.id
                WHERE d.owner_id = :uid";
    $paramsDocs = [":uid" => $userId];

    if ($q !== "") {
        $sqlDocs .= " AND (d.titulli LIKE :q_t OR d.numri_protokollit LIKE :q_p OR k.emri LIKE :q_k)";
        $like = "%" . $q . "%";
        $paramsDocs[":q_t"] = $like;
        $paramsDocs[":q_p"] = $like;
        $paramsDocs[":q_k"] = $like;
    }
    $sqlDocs .= " ORDER BY d.id DESC LIMIT 12";

    $stmtDocs = $conn->prepare($sqlDocs);
    $stmtDocs->execute($paramsDocs);
    $recentDocs = $stmtDocs->fetchAll();
} catch (Throwable $e) {
    $dbError = "Nuk u arrit të lexohen të dhënat e dokumenteve për momentin.";
}

function ud_ext_badge(string $title, ?string $path): array {
    $ext = strtolower(pathinfo((string)$path, PATHINFO_EXTENSION));
    if ($ext === "" && preg_match('/\.(pdf|docx?|xlsx?|jpg|jpeg|png|webp)$/i', $title, $m)) {
        $ext = strtolower($m[1]);
    }
    return match ($ext) {
        "pdf" => ["label" => "PDF", "bg" => "#ef4444", "fg" => "#ffffff"],
        "doc", "docx" => ["label" => "DOCX", "bg" => "#2563eb", "fg" => "#ffffff"],
        "xls", "xlsx" => ["label" => "XLSX", "bg" => "#16a34a", "fg" => "#ffffff"],
        "jpg", "jpeg", "png", "webp" => ["label" => strtoupper($ext === "jpeg" ? "jpg" : $ext), "bg" => "#8b5cf6", "fg" => "#ffffff"],
        default => ["label" => "DOK", "bg" => "#0284c7", "fg" => "#ffffff"],
    };
}

function ud_format_date(?string $rawDate): string {
    if ($rawDate === null || trim($rawDate) === "") {
        return "-";
    }
    $ts = strtotime($rawDate);
    if ($ts === false) {
        return "-";
    }
    return date("d.m.Y", $ts);
}
?>
<!DOCTYPE html>
<html lang="sq">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DigiArchive — Dashboard Përdoruesi</title>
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
                radial-gradient(ellipse 46% 72% at 0% 42%, rgba(34, 211, 238, 0.58) 0%, transparent 72%),
                radial-gradient(ellipse 52% 76% at 96% 76%, rgba(168, 85, 247, 0.56) 0%, rgba(37, 99, 235, 0.25) 55%, transparent 80%),
                linear-gradient(120deg, #020518 0%, #071347 50%, #190a54 100%);
            background-attachment: fixed;
            padding: 10px;
        }

        a {
            color: #7dd3fc;
            text-decoration: none;
        }

        .app-shell {
            min-height: calc(100vh - 20px);
            display: grid;
            grid-template-columns: 218px 1fr;
            border-radius: 22px;
            overflow: hidden;
            border: 1.5px solid rgba(125, 211, 252, 0.85);
            box-shadow:
                0 24px 64px rgba(2, 6, 23, 0.92),
                0 0 38px rgba(56, 189, 248, 0.48),
                0 0 52px rgba(168, 85, 247, 0.34);
            background: linear-gradient(180deg, #03071d 0%, #081446 55%, #160c4a 100%);
        }

        .side-nav {
            padding: 16px 12px 16px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            color: #ffffff;
        }

        .side-logo {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            padding-bottom: 14px;
            margin-bottom: 12px;
            border-bottom: 1px solid rgba(125, 211, 252, 0.22);
        }

        .side-logo svg {
            filter: drop-shadow(0 0 16px rgba(56, 189, 248, 0.9));
        }

        .side-logo-title {
            font-size: 1.45rem;
            font-weight: 800;
            margin-top: 4px;
            background: linear-gradient(95deg, #ffffff 0%, #67e8f9 52%, #e9d5ff 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            filter: drop-shadow(0 0 12px rgba(56, 189, 248, 0.38));
        }

        .nav-list {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .nav-btn {
            width: 100%;
            border: 1px solid transparent;
            background: transparent;
            color: #f1f5f9;
            padding: 10px 12px;
            border-radius: 10px;
            font-size: 1.02rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: space-between;
            cursor: pointer;
            text-align: left;
            transition: all 0.16s ease;
        }

        .nav-btn:hover {
            background: rgba(56, 189, 248, 0.18);
            color: #ffffff;
            transform: translateX(3px);
        }

        .nav-btn.active {
            background: linear-gradient(90deg, #1d6ff2 0%, #2563eb 55%, #38bdf8 100%);
            border: 1.2px solid rgba(186, 230, 253, 0.95);
            color: #ffffff;
            font-weight: 700;
            box-shadow: 0 0 22px rgba(56, 189, 248, 0.68), inset 0 0 10px rgba(255, 255, 255, 0.24);
        }

        .nav-btn-left {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .logout-link {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 12px 12px 2px;
            color: #f8fafc;
            font-size: 1.02rem;
            font-weight: 600;
            border-top: 1px solid rgba(125, 211, 252, 0.22);
            transition: all 0.16s ease;
        }

        .logout-link:hover {
            color: #fda4af;
        }

        .main-area {
            position: relative;
            margin: 6px;
            border-radius: 20px;
            border: 1.8px solid rgba(125, 211, 252, 0.9);
            background:
                radial-gradient(circle at 16% 20%, rgba(34, 211, 238, 0.28) 0%, transparent 46%),
                radial-gradient(circle at 88% 82%, rgba(168, 85, 247, 0.38) 0%, transparent 52%),
                linear-gradient(135deg, rgba(5, 15, 56, 0.96) 0%, rgba(11, 24, 78, 0.94) 55%, rgba(22, 12, 74, 0.97) 100%);
            box-shadow:
                0 0 32px rgba(34, 211, 238, 0.42),
                0 0 46px rgba(168, 85, 247, 0.32),
                inset 0 0 20px rgba(34, 211, 238, 0.18);
            padding: 16px 22px 24px;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .top-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
        }

        .search-pill {
            flex: 1;
            max-width: 560px;
            height: 39px;
            border-radius: 999px;
            background: rgba(241, 246, 255, 0.97);
            border: 1.5px solid rgba(125, 211, 252, 0.95);
            padding: 0 15px;
            display: flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 6px 22px rgba(2, 6, 23, 0.5), 0 0 20px rgba(34, 211, 238, 0.35);
        }

        .search-pill input {
            flex: 1;
            border: none;
            outline: none;
            background: transparent;
            color: #0f172a;
            font-size: 0.88rem;
            font-weight: 500;
        }

        .search-pill input::placeholder {
            color: #475569;
        }

        .profile-pill {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 5px 12px 5px 6px;
            border-radius: 999px;
            background: rgba(11, 24, 78, 0.78);
            border: 1.2px solid rgba(125, 211, 252, 0.55);
            color: #ffffff;
            box-shadow: 0 0 16px rgba(56, 189, 248, 0.24);
        }

        .profile-circle {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: linear-gradient(135deg, #22d3ee, #3b82f6 55%, #a855f7);
            border: 1.6px solid #e0f2fe;
            display: grid;
            place-items: center;
            font-size: 0.76rem;
            font-weight: 800;
            color: #ffffff;
            box-shadow: 0 0 14px rgba(34, 211, 238, 0.65);
        }

        .hero-banner {
            position: relative;
            overflow: hidden;
            background:
                radial-gradient(circle at 86% 18%, rgba(168, 85, 247, 0.32), transparent 48%),
                radial-gradient(circle at 14% 85%, rgba(34, 211, 238, 0.32), transparent 52%),
                linear-gradient(135deg, rgba(13, 31, 94, 0.92) 0%, rgba(8, 17, 58, 0.96) 60%, rgba(24, 12, 78, 0.95) 100%);
            border: 1.5px solid rgba(125, 211, 252, 0.85);
            border-radius: 18px;
            padding: 20px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 14px;
            box-shadow:
                0 18px 44px rgba(2, 6, 23, 0.76),
                0 0 30px rgba(34, 211, 238, 0.28),
                inset 0 0 18px rgba(56, 189, 248, 0.16);
        }

        .hero-tag {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 0.6px;
            padding: 3px 10px;
            border-radius: 999px;
            margin-bottom: 6px;
            color: #a5f3fc;
            background: rgba(8, 145, 178, 0.25);
            border: 1px solid rgba(103, 232, 249, 0.65);
        }

        .hero-banner h1 {
            font-size: 1.5rem;
            font-weight: 900;
            background: linear-gradient(90deg, #ffffff 0%, #7dd3fc 52%, #e9d5ff 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            filter: drop-shadow(0 0 12px rgba(56, 189, 248, 0.35));
        }

        .hero-banner p {
            font-size: 0.88rem;
            color: #cbd5e1;
            margin-top: 4px;
        }

        .hero-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn-primary-glow {
            height: 39px;
            padding: 0 17px;
            border-radius: 11px;
            border: 1.3px solid rgba(224, 242, 254, 0.95);
            background: linear-gradient(90deg, #06b6d4 0%, #2563eb 52%, #8b5cf6 100%);
            color: #ffffff;
            font-size: 0.86rem;
            font-weight: 800;
            display: inline-flex;
            align-items: center;
            gap: 7px;
            box-shadow: 0 0 22px rgba(34, 211, 238, 0.55), 0 8px 20px rgba(2, 6, 23, 0.5);
            transition: transform 0.16s ease, filter 0.16s ease;
        }

        .btn-primary-glow:hover {
            transform: translateY(-1px);
            filter: brightness(1.08);
        }

        .btn-secondary-glow {
            height: 39px;
            padding: 0 15px;
            border-radius: 11px;
            border: 1.2px solid rgba(125, 211, 252, 0.72);
            background: rgba(11, 24, 78, 0.85);
            color: #e0f2fe;
            font-size: 0.85rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: transform 0.16s ease, border-color 0.16s ease;
        }

        .btn-secondary-glow:hover {
            transform: translateY(-1px);
            border-color: #bae6fd;
        }

        .alert-err {
            background: rgba(239, 68, 68, 0.22);
            border: 1px solid rgba(248, 113, 113, 0.72);
            color: #fecaca;
            padding: 10px 14px;
            border-radius: 12px;
            font-size: 0.86rem;
        }

        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 14px;
        }

        .kpi-card {
            position: relative;
            background: linear-gradient(150deg, rgba(14, 31, 94, 0.9) 0%, rgba(7, 15, 52, 0.96) 100%);
            border: 1.4px solid rgba(103, 232, 249, 0.72);
            border-radius: 17px;
            padding: 17px 20px;
            box-shadow: 0 14px 32px rgba(2, 6, 23, 0.68), 0 0 22px rgba(34, 211, 238, 0.24), inset 0 0 12px rgba(34, 211, 238, 0.1);
            transition: transform 0.16s ease, box-shadow 0.16s ease;
        }

        .kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 18px 36px rgba(2, 6, 23, 0.78), 0 0 28px rgba(34, 211, 238, 0.36);
        }

        .kpi-card.violet {
            border-color: rgba(196, 181, 253, 0.78);
            box-shadow: 0 14px 32px rgba(2, 6, 23, 0.68), 0 0 22px rgba(168, 85, 247, 0.26), inset 0 0 12px rgba(168, 85, 247, 0.12);
        }

        .kpi-card.emerald {
            border-color: rgba(52, 211, 153, 0.78);
            box-shadow: 0 14px 32px rgba(2, 6, 23, 0.68), 0 0 22px rgba(16, 185, 129, 0.26), inset 0 0 12px rgba(16, 185, 129, 0.12);
        }

        .kpi-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }

        .kpi-label {
            font-size: 0.84rem;
            color: #cbd5e1;
            font-weight: 700;
        }

        .kpi-badge {
            font-size: 0.95rem;
            padding: 4px 8px;
            border-radius: 9px;
            background: rgba(34, 211, 238, 0.16);
            border: 1px solid rgba(103, 232, 249, 0.4);
        }

        .kpi-card.violet .kpi-badge {
            background: rgba(168, 85, 247, 0.18);
            border-color: rgba(196, 181, 253, 0.45);
        }

        .kpi-card.emerald .kpi-badge {
            background: rgba(16, 185, 129, 0.18);
            border-color: rgba(52, 211, 153, 0.45);
        }

        .kpi-num {
            font-size: 1.8rem;
            font-weight: 900;
            margin-top: 8px;
            color: #ffffff;
            text-shadow: 0 0 14px rgba(103, 232, 249, 0.35);
        }

        .panel-card {
            background:
                radial-gradient(circle at 88% 12%, rgba(168, 85, 247, 0.2), transparent 45%),
                radial-gradient(circle at 12% 90%, rgba(34, 211, 238, 0.18), transparent 50%),
                linear-gradient(155deg, rgba(13, 27, 82, 0.9) 0%, rgba(7, 14, 48, 0.96) 100%);
            border: 1.5px solid rgba(125, 211, 252, 0.82);
            border-radius: 18px;
            padding: 18px 22px;
            box-shadow: 0 18px 44px rgba(2, 6, 23, 0.76), 0 0 28px rgba(34, 211, 238, 0.25);
        }

        .panel-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 13px;
            gap: 10px;
            flex-wrap: wrap;
        }

        .panel-top h2 {
            font-size: 1.12rem;
            font-weight: 800;
            color: #ffffff;
        }

        .table-wrap {
            overflow-x: auto;
            border-radius: 14px;
            border: 1.2px solid rgba(125, 211, 252, 0.45);
            background: rgba(7, 16, 52, 0.78);
        }

        .doc-table {
            width: 100%;
            border-collapse: collapse;
        }

        .doc-table th {
            text-align: left;
            font-size: 0.83rem;
            font-weight: 800;
            color: #e0f2fe;
            padding: 12px 15px;
            background: linear-gradient(90deg, rgba(16, 35, 102, 0.95), rgba(34, 15, 88, 0.9));
            border-bottom: 1.2px solid rgba(125, 211, 252, 0.36);
        }

        .doc-table td {
            padding: 12px 15px;
            font-size: 0.87rem;
            color: #f1f5f9;
            border-bottom: 1px solid rgba(125, 211, 252, 0.16);
        }

        .doc-table tbody tr {
            transition: background 0.16s ease, box-shadow 0.16s ease;
        }

        .doc-table tbody tr:hover {
            background: rgba(34, 211, 238, 0.11);
            box-shadow: inset 3px 0 0 #67e8f9;
        }

        .doc-table tr:last-child td {
            border-bottom: none;
        }

        .doc-name-cell {
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 700;
        }

        .ext-tag {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 36px;
            height: 23px;
            padding: 0 6px;
            border-radius: 6px;
            font-size: 0.66rem;
            font-weight: 800;
            flex-shrink: 0;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.35);
        }

        .st-pill {
            display: inline-block;
            padding: 3px 11px;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 700;
            background: rgba(16, 185, 129, 0.24);
            border: 1px solid rgba(52, 211, 153, 0.75);
            color: #a7f3d0;
            box-shadow: 0 0 10px rgba(16, 185, 129, 0.25);
        }

        .st-pill.arch {
            background: rgba(245, 158, 11, 0.24);
            border-color: rgba(251, 191, 36, 0.78);
            color: #fde68a;
            box-shadow: 0 0 10px rgba(245, 158, 11, 0.25);
        }

        @media (max-width: 900px) {
            .kpi-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 820px) {
            .app-shell {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
<div class="app-shell">
    <aside class="side-nav">
        <div>
            <div class="side-logo">
                <svg width="56" height="40" viewBox="0 0 120 86" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <defs>
                        <linearGradient id="udSideCloud" x1="6" y1="6" x2="114" y2="78" gradientUnits="userSpaceOnUse">
                            <stop offset="0%" stop-color="#e0f2fe"/>
                            <stop offset="50%" stop-color="#38bdf8"/>
                            <stop offset="100%" stop-color="#a855f7"/>
                        </linearGradient>
                    </defs>
                    <path d="M32 74H88C100.15 74 110 64.15 110 52C110 40.55 101.26 31.14 90.08 30.1C86.48 14.92 72.84 3.6 56.5 3.6C37.54 3.6 22.18 18.96 22.18 37.92C22.18 38.96 22.22 39.99 22.31 41C12.18 42.36 4.4 51.02 4.4 61.5C4.4 68.4 12.24 74 32 74Z"
                          fill="#38bdf8" fill-opacity="0.38" stroke="url(#udSideCloud)" stroke-width="5"/>
                    <path d="M58 60V31M58 31L45 44M58 31L71 44" stroke="#ffffff" stroke-width="6.2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <div class="side-logo-title">DigiArchive</div>
            </div>

            <nav class="nav-list">
                <a href="user_dashboard.php" class="nav-btn active">
                    <span class="nav-btn-left">🏠 Dashboard</span>
                </a>
                <a href="documents.php" class="nav-btn">
                    <span class="nav-btn-left">📄 Dokumentet</span>
                    <span>⌄</span>
                </a>
                <a href="archive.php" class="nav-btn">
                    <span class="nav-btn-left">🗂️ Arkiva Digjitale</span>
                </a>
                <a href="katalogu.php" class="nav-btn">
                    <span class="nav-btn-left">📁 Regjistri / Katalogu</span>
                    <span>›</span>
                </a>
                <a href="settings.php" class="nav-btn">
                    <span class="nav-btn-left">⚙️ Cilësimet</span>
                </a>
            </nav>
        </div>

        <a href="logout.php" class="logout-link">↪ Dil nga llogaria</a>
    </aside>

    <main class="main-area">
        <header class="top-bar">
            <form method="GET" action="user_dashboard.php" class="search-pill">
                <span style="color:#1e293b;">🔍</span>
                <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Kërko në dokumentet tuaja...">
            </form>

            <a href="settings.php" class="profile-pill">
                <div class="profile-circle"><?= htmlspecialchars($userInitials) ?></div>
                <div>
                    <div style="font-size:0.84rem; font-weight:700; line-height:1.15;"><?= htmlspecialchars($userName) ?></div>
                    <div style="font-size:0.72rem; color:#94a3b8; line-height:1.15;">Përdorues</div>
                </div>
            </a>
        </header>

        <?php if ($dbError !== ""): ?>
            <div class="alert-err"><?= htmlspecialchars($dbError) ?></div>
        <?php endif; ?>

        <section class="hero-banner">
            <div>
                <div class="hero-tag">✦ HAPËSIRA PERSONALE DIGJITALE</div>
                <h1>Mirësevini, <?= htmlspecialchars($userName) ?>!</h1>
                <p>Menaxhoni dokumentet tuaja, ngarkoni skedarë të rinj dhe shfletoni arkivën digjitale.</p>
            </div>
            <div class="hero-actions">
                <a href="katalogu.php" class="btn-secondary-glow">Shfleto Regjistrin</a>
                <a href="documents.php" class="btn-primary-glow">+ Ngarko Dokument</a>
            </div>
        </section>

        <section class="kpi-grid">
            <div class="kpi-card">
                <div class="kpi-top">
                    <div class="kpi-label">Dokumentet e mia gjithsej</div>
                    <span class="kpi-badge">📂</span>
                </div>
                <div class="kpi-num"><?= $myTotalDocs ?></div>
            </div>
            <div class="kpi-card violet">
                <div class="kpi-top">
                    <div class="kpi-label">Dokumente aktive</div>
                    <span class="kpi-badge">⚡</span>
                </div>
                <div class="kpi-num"><?= $myActiveDocs ?></div>
            </div>
            <div class="kpi-card emerald">
                <div class="kpi-top">
                    <div class="kpi-label">Të arkivuara</div>
                    <span class="kpi-badge">🗄️</span>
                </div>
                <div class="kpi-num"><?= $myArchivedDocs ?></div>
            </div>
        </section>

        <section class="panel-card">
            <div class="panel-top">
                <h2>Dokumentet e fundit (të miat)</h2>
                <a href="archive.php" style="font-size:0.84rem; font-weight:700;">Shiko arkivën →</a>
            </div>

            <div class="table-wrap">
                <table class="doc-table">
                    <thead>
                        <tr>
                            <th>Dokumenti</th>
                            <th>Protokolli</th>
                            <th>Kategoria</th>
                            <th>Statusi</th>
                            <th>Data</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentDocs)): ?>
                            <tr>
                                <td colspan="5" style="text-align:center; color:#94a3b8; padding:20px;">
                                    <?php if ($q !== ""): ?>
                                        Nuk u gjet asnjë dokument i juaji për kërkimin <strong><?= htmlspecialchars($q) ?></strong>.
                                    <?php else: ?>
                                        Nuk keni ende dokumente të regjistruara. Klikoni <strong>+ Ngarko Dokument</strong> për të shtuar të parin.
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recentDocs as $d): ?>
                                <?php
                                $b = ud_ext_badge((string)$d["titulli"], $d["foto_path"] ?? null);
                                $isArch = (($d["statusi"] ?? "") === "I arkivuar");
                                $dtFmt = ud_format_date($d["created_at"] ?? null);
                                ?>
                                <tr>
                                    <td>
                                        <a href="documents.php?category=<?= urlencode((string)$d["kategoria"]) ?>" class="doc-name-cell" style="color:#ffffff;">
                                            <span class="ext-tag" style="background:<?= htmlspecialchars($b["bg"]) ?>; color:<?= htmlspecialchars($b["fg"]) ?>;">
                                                <?= htmlspecialchars($b["label"]) ?>
                                            </span>
                                            <span><?= htmlspecialchars((string)$d["titulli"]) ?></span>
                                        </a>
                                    </td>
                                    <td><?= htmlspecialchars((string)$d["numri_protokollit"]) ?></td>
                                    <td><?= htmlspecialchars((string)$d["kategoria"]) ?></td>
                                    <td>
                                        <span class="st-pill <?= $isArch ? 'arch' : '' ?>">
                                            <?= htmlspecialchars((string)$d["statusi"]) ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars($dtFmt) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>
</body>
</html>