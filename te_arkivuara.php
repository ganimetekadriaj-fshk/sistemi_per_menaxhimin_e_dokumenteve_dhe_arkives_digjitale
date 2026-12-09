<?php
// te_arkivuara.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once "config.php";
require_once "auth_guard.php";

$csrf = function_exists("ensure_csrf_token") ? ensure_csrf_token() : "";
$q = trim((string)($_GET["q"] ?? ""));

$userRole = strtolower(trim((string)($_SESSION["role"] ?? $_SESSION["roli"] ?? "user")));
$isAdmin = ($userRole === "admin");
$dashUrl = $isAdmin ? "admin_dashboard.php?page=dashboard" : "user_dashboard.php";

$flashOk = "";
$flashErr = "";
if (isset($_GET["deleted"]) && $_GET["deleted"] === "1") {
    $flashOk = "Dokumenti i arkivuar u fshi me sukses.";
}
if (isset($_GET["err"])) {
    $flashErr = match ((string)$_GET["err"]) {
        "csrf" => "Token i pavlefshëm sigurie (CSRF). Rifreskoni faqen.",
        "invalid_id" => "ID e dokumentit është e pavlefshme.",
        "not_found" => "Dokumenti nuk u gjet.",
        default => "Nuk u arrit të kryhet veprimi.",
    };
}

$dokumentet = [];
$dbError = "";

$sql = "
    SELECT d.id, d.titulli, d.numri_protokollit, d.statusi, d.versioni, d.pershkrimi, d.komenti_arkives, d.foto_path, d.created_at,
           k.emri AS kategoria, k.kodi, u.full_name AS autori
    FROM dokumentet d
    INNER JOIN kategorite k ON d.kategoria_id = k.id
    INNER JOIN users u ON d.owner_id = u.id
    WHERE d.statusi = 'I arkivuar'
";
$params = [];

if ($q !== "") {
    $likeVal = "%" . $q . "%";
    $sql .= " AND (d.titulli LIKE :q1 OR d.numri_protokollit LIKE :q2 OR d.pershkrimi LIKE :q3)";
    $params[":q1"] = $likeVal;
    $params[":q2"] = $likeVal;
    $params[":q3"] = $likeVal;
}

$sql .= " ORDER BY d.created_at DESC";

try {
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $dokumentet = $stmt->fetchAll();
} catch (Throwable $e) {
    $dbError = "Nuk u arrit të ngarkohen dokumentet e arkivuara nga baza e të dhënave.";
}

function ta_safe_img(?string $path): ?string {
    $raw = trim((string)$path);
    if ($raw === "") {
        return null;
    }
    $norm = str_replace("\\", "/", $raw);
    if (preg_match('/^(https?:|javascript:|data:)/i', $norm) || str_contains($norm, "..")) {
        return null;
    }
    $norm = ltrim($norm, "/");
    $full = __DIR__ . DIRECTORY_SEPARATOR . str_replace("/", DIRECTORY_SEPARATOR, $norm);
    return is_file($full) ? $norm : null;
}
?>
<!DOCTYPE html>
<html lang="sq">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DigiArchive — Dokumentet e Arkivuara</title>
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
                radial-gradient(ellipse 46% 72% at 0% 42%, rgba(34, 211, 238, 0.66) 0%, transparent 72%),
                radial-gradient(ellipse 52% 76% at 96% 76%, rgba(168, 85, 247, 0.66) 0%, rgba(37, 99, 235, 0.28) 55%, transparent 80%),
                linear-gradient(120deg, #020518 0%, #071347 50%, #190a54 100%);
            background-attachment: fixed;
            padding: 10px;
        }

        .ta-outer-shell {
            min-height: calc(100vh - 20px);
            display: grid;
            grid-template-columns: 218px 1fr;
            border-radius: 22px;
            overflow: hidden;
            border: 1.5px solid rgba(125, 211, 252, 0.9);
            box-shadow:
                0 24px 64px rgba(2, 6, 23, 0.92),
                0 0 42px rgba(34, 211, 238, 0.52),
                0 0 58px rgba(168, 85, 247, 0.38);
            background: linear-gradient(180deg, #03071d 0%, #081446 55%, #160c4a 100%);
        }

        .ta-sidebar {
            padding: 16px 12px 16px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            color: #ffffff;
        }

        .ta-brand {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            margin-bottom: 16px;
        }

        .ta-brand svg {
            filter: drop-shadow(0 0 16px rgba(56, 189, 248, 0.95));
        }

        .ta-brand-title {
            font-size: 1.45rem;
            font-weight: 800;
            margin-top: 4px;
            background: linear-gradient(95deg, #ffffff 0%, #67e8f9 52%, #e9d5ff 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            filter: drop-shadow(0 0 12px rgba(56, 189, 248, 0.4));
        }

        .ta-nav {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .ta-nav a {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 12px;
            border-radius: 10px;
            color: #f1f5f9;
            font-size: 1.02rem;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.16s ease;
        }

        .ta-nav a:hover {
            background: rgba(56, 189, 248, 0.18);
            color: #ffffff;
            transform: translateX(3px);
        }

        .ta-nav a.active {
            background: linear-gradient(90deg, #06b6d4 0%, #2563eb 52%, #7c3aed 100%);
            border: 1.2px solid rgba(224, 242, 254, 0.95);
            color: #ffffff;
            font-weight: 700;
            box-shadow: 0 0 24px rgba(34, 211, 238, 0.72), inset 0 0 10px rgba(255, 255, 255, 0.24);
        }

        .ta-logout {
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

        .ta-logout:hover {
            color: #fda4af;
        }

        .ta-main-panel {
            position: relative;
            margin: 6px;
            border-radius: 20px;
            border: 1.8px solid rgba(125, 211, 252, 0.92);
            background:
                radial-gradient(circle at 15% 20%, rgba(34, 211, 238, 0.3) 0%, transparent 46%),
                radial-gradient(circle at 88% 82%, rgba(168, 85, 247, 0.42) 0%, transparent 52%),
                linear-gradient(135deg, rgba(5, 15, 56, 0.96) 0%, rgba(11, 24, 78, 0.94) 55%, rgba(22, 12, 74, 0.97) 100%);
            box-shadow:
                0 0 34px rgba(34, 211, 238, 0.46),
                0 0 48px rgba(168, 85, 247, 0.34),
                inset 0 0 22px rgba(34, 211, 238, 0.18);
            padding: 20px 24px 26px;
            display: flex;
            flex-direction: column;
            gap: 18px;
        }

        .ta-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            padding-bottom: 10px;
            border-bottom: 1px solid rgba(125, 211, 252, 0.24);
        }

        .ta-title-wrap {
            display: flex;
            align-items: center;
            gap: 11px;
            flex-wrap: wrap;
        }

        .ta-title {
            font-size: 1.6rem;
            font-weight: 900;
            background: linear-gradient(90deg, #ffffff 0%, #7dd3fc 55%, #e9d5ff 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            filter: drop-shadow(0 0 12px rgba(56, 189, 248, 0.35));
        }

        .ta-count-pill {
            font-size: 0.76rem;
            font-weight: 800;
            padding: 4px 11px;
            border-radius: 999px;
            color: #a5f3fc;
            background: rgba(8, 145, 178, 0.24);
            border: 1px solid rgba(103, 232, 249, 0.72);
            box-shadow: 0 0 14px rgba(34, 211, 238, 0.28);
        }

        .ta-subtitle {
            font-size: 0.9rem;
            color: #cbd5e1;
            margin-top: 3px;
        }

        .ta-chip {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 7px 14px;
            border-radius: 12px;
            border: 1.2px solid rgba(125, 211, 252, 0.78);
            background: rgba(11, 24, 78, 0.88);
            box-shadow: 0 0 18px rgba(34, 211, 238, 0.28);
            font-weight: 700;
            font-size: 0.9rem;
        }

        .ta-avatar {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: linear-gradient(135deg, #22d3ee, #3b82f6 55%, #a855f7);
            border: 1.3px solid #e0f2fe;
            display: grid;
            place-items: center;
            box-shadow: 0 0 12px rgba(34, 211, 238, 0.55);
        }

        .ta-filter-card {
            border-radius: 17px;
            border: 1.5px solid rgba(125, 211, 252, 0.82);
            background:
                radial-gradient(circle at 88% 15%, rgba(168, 85, 247, 0.18), transparent 50%),
                linear-gradient(145deg, rgba(11, 26, 82, 0.92), rgba(7, 15, 50, 0.96));
            box-shadow: 0 12px 28px rgba(2, 6, 23, 0.55), 0 0 22px rgba(34, 211, 238, 0.24), inset 0 0 14px rgba(56, 189, 248, 0.12);
            padding: 18px 20px;
        }

        .ta-form-grid {
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 14px;
            align-items: end;
        }

        .ta-group label {
            display: block;
            font-size: 0.86rem;
            font-weight: 700;
            color: #e0f2fe;
            margin-bottom: 6px;
        }

        .ta-group input {
            width: 100%;
            border-radius: 11px;
            border: 1.3px solid rgba(125, 211, 252, 0.68);
            background: rgba(5, 13, 45, 0.92);
            color: #ffffff;
            font-size: 0.9rem;
            padding: 10px 13px;
            outline: none;
            transition: border-color 0.16s ease, box-shadow 0.16s ease;
        }

        .ta-group input:focus {
            border-color: #7dd3fc;
            box-shadow: 0 0 16px rgba(34, 211, 238, 0.38);
        }

        .ta-btn-row {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .ta-btn-primary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 21px;
            border-radius: 12px;
            border: 1.4px solid rgba(224, 242, 254, 0.98);
            background: linear-gradient(90deg, #06b6d4 0%, #2563eb 50%, #8b5cf6 100%);
            color: #ffffff;
            font-size: 0.92rem;
            font-weight: 800;
            cursor: pointer;
            box-shadow: 0 0 24px rgba(34, 211, 238, 0.62), 0 0 30px rgba(139, 92, 246, 0.38);
            transition: transform 0.16s ease, filter 0.16s ease;
        }

        .ta-btn-primary:hover {
            transform: translateY(-2px);
            filter: brightness(1.08);
        }

        .ta-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 17px;
        }

        .ta-doc-card {
            position: relative;
            border-radius: 18px;
            border: 1.5px solid rgba(125, 211, 252, 0.8);
            background:
                radial-gradient(circle at 86% 14%, rgba(168, 85, 247, 0.18), transparent 48%),
                radial-gradient(circle at 14% 88%, rgba(34, 211, 238, 0.16), transparent 52%),
                linear-gradient(155deg, rgba(15, 33, 98, 0.92) 0%, rgba(7, 15, 52, 0.97) 100%);
            box-shadow:
                0 12px 28px rgba(2, 6, 23, 0.68),
                0 0 24px rgba(34, 211, 238, 0.26),
                inset 0 0 14px rgba(56, 189, 248, 0.12);
            padding: 16px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 14px;
            transition: transform 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease;
        }

        .ta-doc-card:hover {
            transform: translateY(-4px);
            border-color: #ffffff;
            box-shadow:
                0 18px 36px rgba(2, 6, 23, 0.82),
                0 0 32px rgba(34, 211, 238, 0.48),
                inset 0 0 18px rgba(56, 189, 248, 0.2);
        }

        .ta-thumb {
            width: 100%;
            height: 92px;
            object-fit: cover;
            border-radius: 10px;
            border: 1.2px solid rgba(125, 211, 252, 0.65);
            margin-bottom: 10px;
            box-shadow: 0 6px 16px rgba(2, 6, 23, 0.45), 0 0 12px rgba(34, 211, 238, 0.16);
        }

        .ta-meta-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            flex-wrap: wrap;
            margin-bottom: 8px;
        }

        .ta-proto-tag {
            font-size: 0.75rem;
            font-weight: 800;
            padding: 3px 9px;
            border-radius: 7px;
            color: #e0f2fe;
            background: rgba(30, 58, 138, 0.72);
            border: 1px solid rgba(125, 211, 252, 0.6);
        }

        .ta-ver-tag {
            font-size: 0.72rem;
            font-weight: 800;
            padding: 3px 8px;
            border-radius: 7px;
            color: #f3e8ff;
            background: rgba(107, 33, 168, 0.5);
            border: 1px solid rgba(216, 180, 254, 0.65);
        }

        .ta-meta {
            font-size: 0.8rem;
            color: #bae6fd;
            line-height: 1.4;
        }

        .ta-doc-title {
            font-size: 1.08rem;
            font-weight: 800;
            color: #ffffff;
            text-shadow: 0 0 10px rgba(255, 255, 255, 0.14);
        }

        .ta-desc {
            font-size: 0.87rem;
            color: #cbd5e1;
            margin: 7px 0 9px;
            line-height: 1.45;
        }

        .ta-admin-note {
            margin-top: 8px;
            padding: 8px 10px;
            border-radius: 9px;
            background: rgba(245, 158, 11, 0.16);
            border: 1px solid rgba(251, 191, 36, 0.55);
            color: #fde68a;
            font-size: 0.8rem;
            line-height: 1.35;
        }

        .ta-badge-archived {
            display: inline-block;
            padding: 4px 11px;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 800;
            background: rgba(59, 130, 246, 0.28);
            border: 1px solid rgba(147, 197, 253, 0.82);
            color: #dbeafe;
            box-shadow: 0 0 10px rgba(59, 130, 246, 0.25);
        }

        .ta-btn-sec {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 7px 13px;
            border-radius: 10px;
            border: 1.1px solid rgba(125, 211, 252, 0.76);
            background: rgba(11, 24, 78, 0.88);
            color: #ffffff;
            font-size: 0.82rem;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.16s ease;
        }

        .ta-btn-sec:hover {
            border-color: #ffffff;
            background: rgba(29, 78, 216, 0.72);
            box-shadow: 0 0 14px rgba(56, 189, 248, 0.35);
        }

        .ta-btn-del {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 7px 12px;
            border-radius: 10px;
            border: 1.1px solid rgba(248, 113, 113, 0.85);
            background: rgba(185, 28, 28, 0.34);
            color: #fecaca;
            font-size: 0.82rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.16s ease;
        }

        .ta-btn-del:hover {
            background: rgba(220, 38, 38, 0.72);
            border-color: #ffffff;
            color: #ffffff;
            box-shadow: 0 0 14px rgba(248, 113, 113, 0.45);
        }

        .ta-alert-ok {
            border-radius: 12px;
            border: 1px solid rgba(52, 211, 153, 0.78);
            background: rgba(16, 185, 129, 0.22);
            color: #a7f3d0;
            padding: 12px 16px;
            font-size: 0.92rem;
            font-weight: 600;
        }

        .ta-alert-err {
            border-radius: 12px;
            border: 1px solid rgba(248, 113, 113, 0.78);
            background: rgba(220, 38, 38, 0.24);
            color: #fecaca;
            padding: 12px 16px;
            font-size: 0.92rem;
            font-weight: 600;
        }

        @media (max-width: 820px) {
            .ta-outer-shell {
                grid-template-columns: 1fr;
            }
            .ta-form-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
<div class="ta-outer-shell">
    <aside class="ta-sidebar">
        <div>
            <div class="ta-brand">
                <svg width="56" height="40" viewBox="0 0 120 86" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M32 74H88C100.15 74 110 64.15 110 52C110 40.55 101.26 31.14 90.08 30.1C86.48 14.92 72.84 3.6 56.5 3.6C37.54 3.6 22.18 18.96 22.18 37.92C22.18 38.96 22.22 39.99 22.31 41C12.18 42.36 4.4 51.02 4.4 61.5C4.4 68.4 12.24 74 32 74Z"
                          fill="#38bdf8" fill-opacity="0.38" stroke="#7dd3fc" stroke-width="5"/>
                    <path d="M58 60V31M58 31L45 44M58 31L71 44" stroke="#ffffff" stroke-width="6.2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <div class="ta-brand-title">DigiArchive</div>
            </div>

            <nav class="ta-nav">
                <a href="<?= htmlspecialchars($dashUrl) ?>">🏠 Dashboard</a>
                <a href="documents.php"><span>📄 Dokumentet</span><span>⌄</span></a>
                <a href="katalogu.php">📚 Regjistri i Dokumenteve</a>
                <a href="te_arkivuara.php" class="active">
                    <span style="display:inline-flex; align-items:center; gap:9px;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <rect x="3" y="4" width="18" height="5" rx="1.5" stroke="#67e8f9" stroke-width="2"/>
                            <path d="M5 9V18.5C5 19.3284 5.67157 20 6.5 20H17.5C18.3284 20 19 19.3284 19 18.5V9"
                                  stroke="#c4b5fd" stroke-width="2" stroke-linecap="round"/>
                            <path d="M10 13.5H14" stroke="#ffffff" stroke-width="2" stroke-linecap="round"/>
                        </svg>
                        <span>Dokumentet e Arkivuara</span>
                    </span>
                </a>
                <?php if ($isAdmin): ?>
                    <a href="admin_dashboard.php?page=categories"><span>📁 Kategoritë</span><span>›</span></a>
                    <a href="users.php">👥 Përdoruesit</a>
                    <a href="history.php">🕒 Historiku</a>
                <?php endif; ?>
                <a href="settings.php">⚙️ Cilësimet</a>
                <a href="about.php">ℹ️ Rreth Nesh</a>
                <a href="contact.php">✉️ Kontakti</a>
            </nav>
        </div>

        <a href="logout.php" class="ta-logout">↪ Dil nga llogaria</a>
    </aside>

    <main class="ta-main-panel">
        <header class="ta-header">
            <div>
                <div class="ta-title-wrap">
                    <h1 class="ta-title">Dokumentet e Arkivuara</h1>
                    <span class="ta-count-pill"><?= count($dokumentet) ?> TË ARKIVUARA</span>
                </div>
                <p class="ta-subtitle">Pamje e dedikuar vetëm për dokumentet me statusin "I arkivuar".</p>
            </div>

            <div class="ta-chip">
                <div class="ta-avatar">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <circle cx="12" cy="8" r="4" fill="#ffffff"/>
                        <path d="M4 20C4 16.6863 7.13401 14 11 14H13C16.866 14 20 16.6863 20 20" stroke="#ffffff" stroke-width="2.2" stroke-linecap="round"/>
                    </svg>
                </div>
                <span>DigiArchive</span>
            </div>
        </header>

        <?php if ($flashOk !== ""): ?>
            <div class="ta-alert-ok"><?= htmlspecialchars($flashOk) ?></div>
        <?php endif; ?>
        <?php if ($flashErr !== ""): ?>
            <div class="ta-alert-err"><?= htmlspecialchars($flashErr) ?></div>
        <?php endif; ?>

        <section class="ta-filter-card">
            <form method="GET" action="te_arkivuara.php" class="ta-form-grid">
                <div class="ta-group">
                    <label for="q">Kërko në dokumentet e arkivuara (Titull / Protokoll / Përshkrim):</label>
                    <input type="text" id="q" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="p.sh. KTR-2026-01">
                </div>
                <div class="ta-btn-row">
                    <button type="submit" class="ta-btn-primary">Kërko</button>
                    <?php if ($q !== ""): ?>
                        <a href="te_arkivuara.php" class="ta-btn-sec" style="padding:10px 14px;">Pastro</a>
                    <?php endif; ?>
                </div>
            </form>
        </section>

        <?php if ($dbError !== ""): ?>
            <div class="ta-alert-err"><?= htmlspecialchars($dbError) ?></div>
        <?php elseif (count($dokumentet) === 0): ?>
            <div class="ta-filter-card">
                <p style="color:#cbd5e1;">Nuk ka dokumente të arkivuara që përputhen me kërkimin.</p>
            </div>
        <?php else: ?>
            <div class="ta-grid">
                <?php foreach ($dokumentet as $doc): ?>
                    <?php
                        $safeThumb = ta_safe_img($doc["foto_path"] ?? null);
                        $komentArkive = trim((string)($doc["komenti_arkives"] ?? ""));
                        $shfaqKomentin = ($isAdmin && $komentArkive !== "");
                    ?>
                    <article class="ta-doc-card">
                        <div>
                            <?php if ($safeThumb !== null): ?>
                                <img src="<?= htmlspecialchars($safeThumb) ?>" alt="<?= htmlspecialchars((string)$doc["titulli"]) ?>" class="ta-thumb">
                            <?php endif; ?>
                            <div class="ta-meta-top">
                                <span class="ta-proto-tag"><?= htmlspecialchars((string)$doc["numri_protokollit"]) ?> · <?= htmlspecialchars((string)$doc["kodi"]) ?></span>
                                <span class="ta-ver-tag"><?= htmlspecialchars((string)$doc["versioni"]) ?></span>
                            </div>
                            <h3 class="ta-doc-title"><?= htmlspecialchars((string)$doc["titulli"]) ?></h3>
                            <p class="ta-desc">
                                <?= htmlspecialchars((string)($doc["pershkrimi"] ?: "Pa përshkrim shtesë.")) ?>
                            </p>
                            <div class="ta-meta">Kategoria: <strong><?= htmlspecialchars((string)$doc["kategoria"]) ?></strong> | Autor: <?= htmlspecialchars((string)$doc["autori"]) ?></div>

                            <?php if ($shfaqKomentin): ?>
                                <div class="ta-admin-note">
                                    <strong>Koment arkivimi (Admin):</strong> <?= htmlspecialchars($komentArkive) ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
                            <span class="ta-badge-archived">I arkivuar</span>
                            <div style="display:flex; align-items:center; gap:6px;">
                                <a href="<?= htmlspecialchars($dashUrl) ?>" class="ta-btn-sec">Hap në Panel</a>
                                <?php if ($isAdmin): ?>
                                    <form method="POST" action="delete_document.php"
                                          onsubmit="return confirm('A jeni i sigurt që doni ta fshini këtë dokument të arkivuar?');"
                                          style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                                        <input type="hidden" name="document_id" value="<?= (int)$doc["id"] ?>">
                                        <button type="submit" class="ta-btn-del">Fshi</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>
</div>
</body>
</html>