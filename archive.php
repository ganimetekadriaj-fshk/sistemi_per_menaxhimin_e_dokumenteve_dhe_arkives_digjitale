<?php
// archive.php
require_once "auth_guard.php";
require_login();

$roleClean = current_user_role();
$isAdmin = ($roleClean === "admin");
$dashUrl = $isAdmin ? "admin_dashboard.php?page=dashboard" : "user_dashboard.php";

$kategorite = [];
$dbErr = "";

$flashOk = "";
$flashErr = "";
if (isset($_GET["deleted"]) && $_GET["deleted"] === "1") {
    $flashOk = "Dokumenti u fshi me sukses.";
}
if (isset($_GET["err"])) {
    $errCode = (string)$_GET["err"];
    $flashErr = match ($errCode) {
        "csrf" => "Token i pavlefshëm sigurie (CSRF).",
        "invalid_id" => "ID e dokumentit është e pavlefshme.",
        "not_found" => "Dokumenti nuk u gjet.",
        default => "Nuk u arrit të fshihet dokumenti.",
    };
}

try {
    $kategorite = $conn->query(
        "SELECT k.id, k.emri, k.kodi, k.pershkrimi, COUNT(d.id) AS nr_dok
         FROM kategorite k
         LEFT JOIN dokumentet d ON d.kategoria_id = k.id
         GROUP BY k.id, k.emri, k.kodi, k.pershkrimi
         ORDER BY k.id ASC"
    )->fetchAll();
} catch (Throwable $e) {
    $dbErr = "Nuk u arrit të lexohen kategoritë e arkivës nga databaza.";
}

$toLower = static function (string $s): string {
    return function_exists("mb_strtolower") ? mb_strtolower($s, "UTF-8") : strtolower($s);
};

$pal = ["blue", "amber", "cyan", "purple"];
$ico = ["folder_doc", "folder_contract", "folder_bill", "folder_hist"];

$totalDocsAll = 0;
foreach ($kategorite as $kSum) {
    $totalDocsAll += (int)($kSum["nr_dok"] ?? 0);
}

$cards = [];
foreach ($kategorite as $idx => $k) {
    $emriVal = (string)($k["emri"] ?? "");
    $kodiVal = strtoupper(trim((string)($k["kodi"] ?? "")));
    if ($kodiVal === "") {
        $kodiVal = "KAT-" . ($idx + 1);
    }
    $pershVal = trim((string)($k["pershkrimi"] ?? ""));
    $nrVal = (int)($k["nr_dok"] ?? 0);
    $sharePct = $totalDocsAll > 0 ? (int)round(($nrVal / $totalDocsAll) * 100) : 0;
    $searchText = $toLower(trim($emriVal . " " . $kodiVal . " " . $pershVal));

    $cards[] = [
        "id" => (int)($k["id"] ?? 0),
        "emri" => $emriVal,
        "kodi" => $kodiVal,
        "pershkrimi" => $pershVal !== "" ? $pershVal : "Koleksion i organizuar dokumentesh në arkivën digjitale.",
        "nr" => $nrVal,
        "pct" => $sharePct,
        "glow" => $pal[$idx % count($pal)],
        "icon" => $ico[$idx % count($ico)],
        "search" => $searchText,
    ];
}
?>
<!DOCTYPE html>
<html lang="sq">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DigiArchive — Arkiva Digjitale</title>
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

        .ar-outer-shell {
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

        .ar-sidebar {
            padding: 16px 12px 16px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            color: #ffffff;
        }

        .ar-brand {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            margin-bottom: 16px;
        }

        .ar-brand svg {
            filter: drop-shadow(0 0 16px rgba(56, 189, 248, 0.95));
        }

        .ar-brand-title {
            font-size: 1.45rem;
            font-weight: 800;
            margin-top: 4px;
            background: linear-gradient(95deg, #ffffff 0%, #67e8f9 52%, #e9d5ff 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            filter: drop-shadow(0 0 12px rgba(56, 189, 248, 0.4));
        }

        .ar-nav {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .ar-nav a {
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

        .ar-nav a:hover {
            background: rgba(56, 189, 248, 0.18);
            color: #ffffff;
            transform: translateX(3px);
        }

        .ar-nav a.active {
            background: linear-gradient(90deg, #06b6d4 0%, #2563eb 52%, #7c3aed 100%);
            border: 1.2px solid rgba(224, 242, 254, 0.95);
            color: #ffffff;
            font-weight: 700;
            box-shadow: 0 0 24px rgba(34, 211, 238, 0.72), inset 0 0 10px rgba(255, 255, 255, 0.24);
        }

        .ar-logout {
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

        .ar-logout:hover {
            color: #fda4af;
        }

        .ar-main-panel {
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
            padding: 20px 24px 24px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 18px;
        }

        .ar-header-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            padding-bottom: 12px;
            border-bottom: 1px solid rgba(125, 211, 252, 0.24);
        }

        .ar-title-wrap {
            display: flex;
            align-items: center;
            gap: 11px;
            flex-wrap: wrap;
        }

        .ar-title {
            font-size: 1.6rem;
            font-weight: 900;
            background: linear-gradient(90deg, #ffffff 0%, #7dd3fc 55%, #e9d5ff 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            filter: drop-shadow(0 0 12px rgba(56, 189, 248, 0.35));
        }

        .ar-summary-pill {
            font-size: 0.76rem;
            font-weight: 800;
            padding: 4px 11px;
            border-radius: 999px;
            color: #a5f3fc;
            background: rgba(8, 145, 178, 0.24);
            border: 1px solid rgba(103, 232, 249, 0.72);
            box-shadow: 0 0 14px rgba(34, 211, 238, 0.28);
        }

        .ar-subtitle {
            font-size: 0.9rem;
            color: #cbd5e1;
            margin-top: 3px;
        }

        .ar-search-pill {
            width: 265px;
            max-width: 100%;
            height: 39px;
            border-radius: 11px;
            background: rgba(10, 22, 72, 0.9);
            border: 1.3px solid rgba(125, 211, 252, 0.76);
            padding: 0 13px;
            display: flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 0 18px rgba(34, 211, 238, 0.28), inset 0 0 10px rgba(34, 211, 238, 0.12);
            transition: border-color 0.16s ease, box-shadow 0.16s ease;
        }

        .ar-search-pill:focus-within {
            border-color: #ffffff;
            box-shadow: 0 0 24px rgba(34, 211, 238, 0.48);
        }

        .ar-search-pill input {
            flex: 1;
            border: none;
            outline: none;
            background: transparent;
            color: #ffffff;
            font-size: 0.87rem;
        }

        .ar-search-pill input::placeholder {
            color: #94a3b8;
        }

        .ar-flash-ok {
            background: rgba(16, 185, 129, 0.22);
            border: 1.2px solid rgba(52, 211, 153, 0.78);
            color: #a7f3d0;
            padding: 10px 14px;
            border-radius: 11px;
            font-size: 0.86rem;
            font-weight: 600;
            box-shadow: 0 0 16px rgba(52, 211, 153, 0.22);
        }

        .ar-flash-err {
            background: rgba(239, 68, 68, 0.22);
            border: 1.2px solid rgba(248, 113, 113, 0.78);
            color: #fecaca;
            padding: 10px 14px;
            border-radius: 11px;
            font-size: 0.86rem;
            font-weight: 600;
            box-shadow: 0 0 16px rgba(248, 113, 113, 0.22);
        }

        .ar-cards-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            flex: 1;
        }

        .ar-cat-card {
            position: relative;
            border-radius: 19px;
            padding: 22px 22px 20px;
            text-decoration: none;
            color: #ffffff;
            background:
                radial-gradient(circle at 82% 18%, rgba(56, 189, 248, 0.2), transparent 52%),
                linear-gradient(155deg, rgba(16, 34, 100, 0.92) 0%, rgba(7, 15, 52, 0.97) 100%);
            border: 1.6px solid rgba(125, 211, 252, 0.85);
            box-shadow:
                0 14px 32px rgba(2, 6, 23, 0.72),
                0 0 26px rgba(56, 189, 248, 0.34),
                inset 0 0 18px rgba(56, 189, 248, 0.16);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 14px;
            min-height: 215px;
            transition: transform 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease;
        }

        .ar-cat-card:hover {
            transform: translateY(-4px);
            border-color: #ffffff;
            box-shadow:
                0 20px 40px rgba(2, 6, 23, 0.85),
                0 0 36px rgba(34, 211, 238, 0.62),
                inset 0 0 22px rgba(34, 211, 238, 0.25);
        }

        .ar-cat-card.glow-amber {
            background:
                radial-gradient(circle at 82% 18%, rgba(251, 191, 36, 0.22), transparent 52%),
                linear-gradient(155deg, rgba(24, 30, 88, 0.92) 0%, rgba(8, 15, 50, 0.97) 100%);
            border-color: rgba(251, 191, 36, 0.9);
            box-shadow:
                0 14px 32px rgba(2, 6, 23, 0.72),
                0 0 26px rgba(245, 158, 11, 0.38),
                inset 0 0 18px rgba(245, 158, 11, 0.18);
        }

        .ar-cat-card.glow-cyan {
            background:
                radial-gradient(circle at 82% 18%, rgba(34, 211, 238, 0.24), transparent 52%),
                linear-gradient(155deg, rgba(12, 36, 98, 0.92) 0%, rgba(7, 16, 52, 0.97) 100%);
            border-color: rgba(34, 211, 238, 0.9);
            box-shadow:
                0 14px 32px rgba(2, 6, 23, 0.72),
                0 0 26px rgba(34, 211, 238, 0.4),
                inset 0 0 18px rgba(34, 211, 238, 0.18);
        }

        .ar-cat-card.glow-purple {
            background:
                radial-gradient(circle at 82% 18%, rgba(192, 132, 252, 0.24), transparent 52%),
                linear-gradient(155deg, rgba(25, 22, 92, 0.92) 0%, rgba(8, 14, 48, 0.97) 100%);
            border-color: rgba(192, 132, 252, 0.92);
            box-shadow:
                0 14px 32px rgba(2, 6, 23, 0.72),
                0 0 28px rgba(168, 85, 247, 0.42),
                inset 0 0 18px rgba(168, 85, 247, 0.2);
        }

        .ar-card-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        .ar-code-badge {
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 0.7px;
            padding: 4px 10px;
            border-radius: 8px;
            color: #e0f2fe;
            background: rgba(30, 58, 138, 0.75);
            border: 1px solid rgba(125, 211, 252, 0.65);
            box-shadow: 0 0 12px rgba(56, 189, 248, 0.28);
        }

        .ar-cat-card.glow-amber .ar-code-badge {
            color: #fef3c7;
            background: rgba(146, 64, 14, 0.55);
            border-color: rgba(252, 211, 77, 0.75);
        }

        .ar-cat-card.glow-cyan .ar-code-badge {
            color: #cffafe;
            background: rgba(14, 116, 144, 0.55);
            border-color: rgba(103, 232, 249, 0.75);
        }

        .ar-cat-card.glow-purple .ar-code-badge {
            color: #f3e8ff;
            background: rgba(107, 33, 168, 0.55);
            border-color: rgba(216, 180, 254, 0.78);
        }

        .ar-doc-pill {
            font-size: 0.8rem;
            font-weight: 800;
            padding: 4px 11px;
            border-radius: 999px;
            color: #ffffff;
            background: rgba(15, 23, 42, 0.65);
            border: 1px solid rgba(255, 255, 255, 0.24);
        }

        .ar-card-center {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
        }

        .ar-icon-svg {
            width: 72px;
            height: 56px;
            margin-bottom: 10px;
            filter: drop-shadow(0 0 16px rgba(56, 189, 248, 0.82));
        }

        .ar-cat-card.glow-amber .ar-icon-svg {
            filter: drop-shadow(0 0 16px rgba(251, 191, 36, 0.85));
        }

        .ar-cat-card.glow-purple .ar-icon-svg {
            filter: drop-shadow(0 0 16px rgba(192, 132, 252, 0.88));
        }

        .ar-cat-name {
            font-size: 1.2rem;
            font-weight: 800;
            color: #ffffff;
            line-height: 1.25;
            text-shadow: 0 0 10px rgba(255, 255, 255, 0.16);
        }

        .ar-cat-desc {
            font-size: 0.8rem;
            color: #cbd5e1;
            margin-top: 4px;
            max-width: 92%;
        }

        .ar-card-footer {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .ar-progress-track {
            width: 100%;
            height: 6px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.12);
            overflow: hidden;
        }

        .ar-progress-fill {
            height: 100%;
            border-radius: 999px;
            background: linear-gradient(90deg, #22d3ee, #3b82f6, #a855f7);
            box-shadow: 0 0 10px rgba(34, 211, 238, 0.65);
        }

        .ar-cat-card.glow-amber .ar-progress-fill {
            background: linear-gradient(90deg, #fbbf24, #f59e0b);
        }

        .ar-cat-card.glow-cyan .ar-progress-fill {
            background: linear-gradient(90deg, #22d3ee, #06b6d4);
        }

        .ar-cat-card.glow-purple .ar-progress-fill {
            background: linear-gradient(90deg, #c084fc, #8b5cf6);
        }

        .ar-footer-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 0.78rem;
            font-weight: 700;
            color: #bae6fd;
        }

        .ar-empty-box {
            grid-column: 1 / -1;
            text-align: center;
            padding: 36px 20px;
            border-radius: 16px;
            border: 1.2px solid rgba(125, 211, 252, 0.45);
            background: rgba(8, 19, 64, 0.72);
            color: #cbd5e1;
            font-size: 0.96rem;
        }

        @media (max-width: 820px) {
            .ar-outer-shell {
                grid-template-columns: 1fr;
            }
            .ar-cards-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
<div class="ar-outer-shell">
    <aside class="ar-sidebar">
        <div>
            <div class="ar-brand">
                <svg width="56" height="40" viewBox="0 0 120 86" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M32 74H88C100.15 74 110 64.15 110 52C110 40.55 101.26 31.14 90.08 30.1C86.48 14.92 72.84 3.6 56.5 3.6C37.54 3.6 22.18 18.96 22.18 37.92C22.18 38.96 22.22 39.99 22.31 41C12.18 42.36 4.4 51.02 4.4 61.5C4.4 68.4 12.24 74 32 74Z"
                          fill="#38bdf8" fill-opacity="0.38" stroke="#7dd3fc" stroke-width="5"/>
                    <path d="M58 60V31M58 31L45 44M58 31L71 44" stroke="#ffffff" stroke-width="6.2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <div class="ar-brand-title">DigiArchive</div>
            </div>

            <nav class="ar-nav">
                <a href="<?= htmlspecialchars($dashUrl) ?>">🏠 Dashboard</a>
                <a href="documents.php"><span>📄 Dokumentet</span><span>⌄</span></a>
                <a href="archive.php" class="active">🗂️ Arkiva Digjitale</a>
                <?php if ($isAdmin): ?>
                    <a href="admin_dashboard.php?page=categories"><span>📁 Kategoritë</span><span>›</span></a>
                    <a href="users.php">👥 Përdoruesit</a>
                    <a href="history.php">🕒 Historiku</a>
                <?php endif; ?>
                <a href="settings.php">⚙️ Cilësimet</a>
                <?php if ($isAdmin): ?>
                    <a href="admin_dashboard.php?page=reports">📊 Raportet</a>
                <?php else: ?>
                    <a href="about.php">ℹ️ Rreth Nesh</a>
                    <a href="contact.php">✉️ Kontakti</a>
                <?php endif; ?>
            </nav>
        </div>

        <a href="logout.php" class="ar-logout">↪ Dil nga llogaria</a>
    </aside>

    <main class="ar-main-panel">
        <div class="ar-header-row">
            <div>
                <div class="ar-title-wrap">
                    <h1 class="ar-title">Arkiva Digjitale</h1>
                    <span class="ar-summary-pill"><?= count($cards) ?> KATEGORI · <?= $totalDocsAll ?> DOKUMENTE</span>
                </div>
                <p class="ar-subtitle">Shfletoni dokumentet sipas kategorive.</p>
            </div>

            <div class="ar-search-pill">
                <span style="color:#93c5fd; font-size:0.88rem;">🔍</span>
                <input type="text" id="archiveSearchInput" placeholder="Kërko në arkivë..." onkeyup="filterArchiveCards()">
            </div>
        </div>

        <?php if ($flashOk !== ""): ?>
            <div class="ar-flash-ok"><?= htmlspecialchars($flashOk) ?></div>
        <?php endif; ?>
        <?php if ($flashErr !== ""): ?>
            <div class="ar-flash-err"><?= htmlspecialchars($flashErr) ?></div>
        <?php endif; ?>

        <?php if ($dbErr !== ""): ?>
            <div class="ar-empty-box"><?= htmlspecialchars($dbErr) ?></div>
        <?php else: ?>
            <div class="ar-cards-grid" id="archiveCardsGrid">
                <?php if (count($cards) === 0): ?>
                    <div class="ar-empty-box">Nuk ka kategori të regjistruara në arkivë.</div>
                <?php else: ?>
                    <?php foreach ($cards as $c): ?>
                        <a href="documents.php?cat_id=<?= (int)$c["id"] ?>&category=<?= urlencode($c["emri"]) ?>"
                           class="ar-cat-card glow-<?= htmlspecialchars($c["glow"]) ?>"
                           data-search="<?= htmlspecialchars($c["search"]) ?>">
                            <div class="ar-card-top">
                                <span class="ar-code-badge"><?= htmlspecialchars($c["kodi"]) ?></span>
                                <span class="ar-doc-pill"><?= (int)$c["nr"] ?> dokumente</span>
                            </div>

                            <div class="ar-card-center">
                                <svg class="ar-icon-svg" viewBox="0 0 80 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <?php if ($c["icon"] === "folder_doc"): ?>
                                        <path d="M8 16C8 12.6863 10.6863 10 14 10H31L37 16H66C69.3137 16 72 18.6863 72 22V50C72 53.3137 69.3137 56 66 56H14C10.6863 56 8 53.3137 8 50V16Z"
                                              fill="#2563eb" fill-opacity="0.52" stroke="#7dd3fc" stroke-width="2.6"/>
                                        <rect x="28" y="24" width="24" height="22" rx="3" fill="#bae6fd" fill-opacity="0.95"/>
                                    <?php elseif ($c["icon"] === "folder_contract"): ?>
                                        <path d="M8 16C8 12.6863 10.6863 10 14 10H31L37 16H66C69.3137 16 72 18.6863 72 22V50C72 53.3137 69.3137 56 66 56H14C10.6863 56 8 53.3137 8 50V16Z"
                                              fill="#d97706" fill-opacity="0.48" stroke="#fcd34d" stroke-width="2.6"/>
                                        <rect x="28" y="23" width="24" height="24" rx="3" fill="#fef3c7"/>
                                        <line x1="33" y1="31" x2="47" y2="31" stroke="#b45309" stroke-width="2.4" stroke-linecap="round"/>
                                        <line x1="33" y1="38" x2="44" y2="38" stroke="#b45309" stroke-width="2.4" stroke-linecap="round"/>
                                    <?php elseif ($c["icon"] === "folder_bill"): ?>
                                        <path d="M8 16C8 12.6863 10.6863 10 14 10H31L37 16H66C69.3137 16 72 18.6863 72 22V50C72 53.3137 69.3137 56 66 56H14C10.6863 56 8 53.3137 8 50V16Z"
                                              fill="#0891b2" fill-opacity="0.52" stroke="#67e8f9" stroke-width="2.6"/>
                                        <rect x="29" y="24" width="22" height="22" rx="3" fill="#cffafe"/>
                                    <?php else: ?>
                                        <path d="M8 16C8 12.6863 10.6863 10 14 10H31L37 16H66C69.3137 16 72 18.6863 72 22V50C72 53.3137 69.3137 56 66 56H14C10.6863 56 8 53.3137 8 50V16Z"
                                              fill="#6d28d9" fill-opacity="0.52" stroke="#d8b4fe" stroke-width="2.6"/>
                                        <polygon points="40,22 56,29 40,36 24,29" fill="#e0f2fe" stroke="#ffffff" stroke-width="1.5"/>
                                    <?php endif; ?>
                                </svg>
                                <div class="ar-cat-name"><?= htmlspecialchars($c["emri"]) ?></div>
                                <div class="ar-cat-desc"><?= htmlspecialchars($c["pershkrimi"]) ?></div>
                            </div>

                            <div class="ar-card-footer">
                                <div class="ar-progress-track">
                                    <div class="ar-progress-fill" style="width:<?= (int)$c["pct"] ?>%;"></div>
                                </div>
                                <div class="ar-footer-meta">
                                    <span>Pesha në arkivë: <?= (int)$c["pct"] ?>%</span>
                                    <span>Shfleto →</span>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
                <div class="ar-empty-box" id="archiveNoMatch" style="display:none;">Nuk u gjet asnjë kategori që përputhet me kërkimin.</div>
            </div>
        <?php endif; ?>
    </main>
</div>

<script>
    function filterArchiveCards() {
        const q = (document.getElementById("archiveSearchInput")?.value || "").trim().toLowerCase();
        let visibleCount = 0;
        document.querySelectorAll("#archiveCardsGrid .ar-cat-card").forEach(card => {
            const hay = (card.getAttribute("data-search") || "").toLowerCase();
            const show = (q === "" || hay.includes(q));
            card.style.display = show ? "" : "none";
            if (show) visibleCount++;
        });
        const noMatch = document.getElementById("archiveNoMatch");
        if (noMatch) {
            noMatch.style.display = (visibleCount === 0 && q !== "") ? "" : "none";
        }
    }
</script>
</body>
</html>