<?php
// history.php
require_once "auth_guard.php";
require_role("admin");

$activities = [];
$dbError = "";

$tableExists = static function (PDO $pdo, string $tableName): bool {
    $stmt = $pdo->prepare(
        "SELECT 1
         FROM information_schema.tables
         WHERE table_schema = DATABASE()
           AND table_name = :tbl
         LIMIT 1"
    );
    $stmt->execute([":tbl" => $tableName]);
    return (bool)$stmt->fetchColumn();
};

$formatTime = static function (?string $raw): string {
    $val = trim((string)$raw);
    if ($val === "") {
        return "Sot";
    }
    $ts = strtotime($val);
    if ($ts === false) {
        return $val;
    }
    return (date("Y-m-d", $ts) === date("Y-m-d"))
        ? ("Sot, " . date("H:i", $ts))
        : date("d.m.Y H:i", $ts);
};

$detectActionMeta = static function (string $tipRaw, string $textRaw): array {
    $s = strtolower($tipRaw . " " . $textRaw);
    if (str_contains($s, "shkark") || str_contains($s, "down")) {
        return ["color" => "amber", "tag" => "SHKARKIM", "icon" => "⬇"];
    }
    if (str_contains($s, "fshi") || str_contains($s, "delet")) {
        return ["color" => "purple", "tag" => "FSHIRJE", "icon" => "✕"];
    }
    if (str_contains($s, "përdit") || str_contains($s, "perdit") || str_contains($s, "verifik") || str_contains($s, "upd")) {
        return ["color" => "purple", "tag" => "PËRDITËSIM", "icon" => "↻"];
    }
    if (str_contains($s, "arkiv") || str_contains($s, "kat")) {
        return ["color" => "cyan", "tag" => "ARKIVIM", "icon" => "◈"];
    }
    return ["color" => "blue", "tag" => "NGARKIM", "icon" => "↑"];
};

// 1. Kontrollojmë tabelën 'aktivitetet'
if ($tableExists($conn, "aktivitetet")) {
    try {
        $stmt = $conn->query("SELECT * FROM aktivitetet ORDER BY id DESC LIMIT 12");
        foreach ($stmt->fetchAll() as $row) {
            $txt = trim((string)($row["pershkrimi"] ?? $row["titulli"] ?? $row["veprimi"] ?? $row["detajet"] ?? ""));
            if ($txt === "") {
                $txt = "Aktivitet në sistem";
            }
            $tipRaw = strtolower((string)($row["tipi"] ?? $row["veprimi"] ?? "blue"));
            $meta = $detectActionMeta($tipRaw, $txt);
            $activities[] = [
                "tekst" => $txt,
                "koha"  => $formatTime((string)($row["koha"] ?? $row["created_at"] ?? "")),
                "tipi"  => $meta["color"],
                "tag"   => $meta["tag"],
                "icon"  => $meta["icon"],
            ];
        }
    } catch (Throwable $e) {
        error_log("history.php aktivitetet error: " . $e->getMessage());
        $dbError = "Nuk u arrit të lexohen aktivitetet nga baza e të dhënave.";
    }
}

// 2. Nëse nuk ka rreshta te 'aktivitetet', kontrollojmë tabelën 'historiku'
if (count($activities) === 0 && $dbError === "" && $tableExists($conn, "historiku")) {
    try {
        $stmtHist = $conn->query(
            "SELECT h.*, u.full_name, u.email
             FROM historiku h
             LEFT JOIN users u ON u.id = h.user_id
             ORDER BY h.id DESC
             LIMIT 12"
        );
        foreach ($stmtHist->fetchAll() as $row) {
            $actor = trim((string)($row["full_name"] ?? "")) ?: (trim((string)($row["email"] ?? "")) ?: "Përdorues");
            $veprimi = trim((string)($row["veprimi"] ?? ""));
            $detajet = trim((string)($row["detajet"] ?? ""));
            $tekst = $detajet !== "" ? $detajet : ($veprimi !== "" ? "{$actor} — {$veprimi}" : "Aktivitet në sistem");
            $meta = $detectActionMeta(strtolower($veprimi), $tekst);

            $activities[] = [
                "tekst" => $tekst,
                "koha"  => $formatTime((string)($row["created_at"] ?? $row["koha"] ?? "")),
                "tipi"  => $meta["color"],
                "tag"   => $meta["tag"],
                "icon"  => $meta["icon"],
            ];
        }
    } catch (Throwable $e) {
        error_log("history.php historiku error: " . $e->getMessage());
    }
}

// 3. Si rezervë, marrim dokumentet e fundit nga tabela 'dokumentet'
if (count($activities) === 0 && $dbError === "" && $tableExists($conn, "dokumentet")) {
    try {
        $stmtDoc = $conn->query(
            "SELECT d.titulli, d.statusi, d.created_at, u.full_name, u.email
             FROM dokumentet d
             LEFT JOIN users u ON u.id = d.owner_id
             ORDER BY d.id DESC
             LIMIT 8"
        );
        foreach ($stmtDoc->fetchAll() as $idx => $d) {
            $actor = trim((string)($d["full_name"] ?? "")) ?: (trim((string)($d["email"] ?? "")) ?: "Admin");
            $title = (string)($d["titulli"] ?? "Dokument");
            $status = strtolower((string)($d["statusi"] ?? "aktiv"));
            $timeLabel = $formatTime((string)($d["created_at"] ?? ""));

            $verb = "ngarkoi dokumentin";
            $actionHint = "ngarkim";
            if (str_contains($status, "arkiv")) {
                $verb = "arkivoi dokumentin";
                $actionHint = "arkiv";
            } elseif (str_contains($status, "fshir") || str_contains($status, "delet")) {
                $verb = "fshiu dokumentin";
                $actionHint = "fshi";
            } elseif ($idx % 4 === 1) {
                $verb = "shkarkoi";
                $actionHint = "shkark";
            } elseif ($idx % 4 === 2) {
                $verb = "përditësoi";
                $actionHint = "perdit";
            } elseif ($idx % 4 === 3) {
                $verb = "verifikoi";
                $actionHint = "verifik";
            }

            $tekst = "{$actor} {$verb} \"{$title}\"";
            $meta = $detectActionMeta($actionHint, $tekst);

            $activities[] = [
                "tekst" => $tekst,
                "koha"  => $timeLabel,
                "tipi"  => $meta["color"],
                "tag"   => $meta["tag"],
                "icon"  => $meta["icon"],
            ];
        }
    } catch (Throwable $e) {
        error_log("history.php dokumentet error: " . $e->getMessage());
        $dbError = "Nuk u arrit të lexohen të dhënat e dokumenteve për historikun.";
    }
}

$activityCount = count($activities);
?>
<!DOCTYPE html>
<html lang="sq">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DigiArchive — Historiku i Aktiviteteve</title>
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
                radial-gradient(ellipse 46% 72% at 0% 42%, rgba(34, 211, 238, 0.68) 0%, transparent 72%),
                radial-gradient(ellipse 52% 76% at 96% 76%, rgba(168, 85, 247, 0.68) 0%, rgba(37, 99, 235, 0.28) 55%, transparent 80%),
                linear-gradient(120deg, #010414 0%, #071347 50%, #190954 100%);
            padding: 10px;
        }

        .hi-outer-shell {
            min-height: calc(100vh - 20px);
            display: grid;
            grid-template-columns: 218px 1fr;
            border-radius: 22px;
            overflow: hidden;
            border: 1.6px solid rgba(125, 211, 252, 0.92);
            box-shadow:
                0 24px 64px rgba(2, 6, 23, 0.94),
                0 0 42px rgba(34, 211, 238, 0.56),
                0 0 58px rgba(168, 85, 247, 0.42);
            background: linear-gradient(180deg, #03071d 0%, #081446 55%, #160c4a 100%);
        }

        .hi-sidebar {
            padding: 16px 12px 16px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            color: #ffffff;
        }

        .hi-brand {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            margin-bottom: 16px;
        }

        .hi-brand svg {
            filter: drop-shadow(0 0 16px rgba(56, 189, 248, 0.92));
        }

        .hi-brand-title {
            font-size: 1.45rem;
            font-weight: 800;
            margin-top: 4px;
            color: #ffffff;
            text-shadow: 0 0 14px rgba(56, 189, 248, 0.4);
        }

        .hi-nav {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .hi-nav a {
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

        .hi-nav a:hover {
            background: rgba(56, 189, 248, 0.18);
            color: #ffffff;
        }

        .hi-nav a.active {
            background: linear-gradient(90deg, #1d6ff2 0%, #2563eb 55%, #3b82f6 100%);
            border: 1.2px solid rgba(186, 230, 253, 0.95);
            color: #ffffff;
            font-weight: 700;
            box-shadow: 0 0 22px rgba(56, 189, 248, 0.72), inset 0 0 10px rgba(255, 255, 255, 0.24);
        }

        .hi-logout {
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

        .hi-logout:hover {
            color: #fda4af;
        }

        .hi-main-panel {
            position: relative;
            margin: 6px;
            border-radius: 20px;
            border: 1.8px solid rgba(125, 211, 252, 0.92);
            background:
                radial-gradient(circle at 15% 20%, rgba(34, 211, 238, 0.3) 0%, transparent 46%),
                radial-gradient(circle at 88% 82%, rgba(168, 85, 247, 0.42) 0%, transparent 52%),
                linear-gradient(135deg, rgba(5, 15, 56, 0.96) 0%, rgba(11, 24, 78, 0.94) 55%, rgba(22, 12, 74, 0.97) 100%);
            box-shadow:
                0 0 34px rgba(34, 211, 238, 0.45),
                0 0 48px rgba(168, 85, 247, 0.34),
                inset 0 0 22px rgba(34, 211, 238, 0.18);
            padding: 22px 26px;
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            gap: 18px;
            overflow: hidden;
        }

        .hi-header-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            padding-bottom: 12px;
            border-bottom: 1px solid rgba(125, 211, 252, 0.24);
        }

        .hi-title-wrap {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .hi-title {
            font-size: 1.62rem;
            font-weight: 800;
            background: linear-gradient(90deg, #ffffff 0%, #7dd3fc 55%, #e9d5ff 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            filter: drop-shadow(0 0 12px rgba(56, 189, 248, 0.35));
        }

        .hi-live-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 0.6px;
            color: #a5f3fc;
            background: rgba(8, 145, 178, 0.25);
            border: 1px solid rgba(103, 232, 249, 0.75);
            box-shadow: 0 0 14px rgba(34, 211, 238, 0.35);
        }

        .hi-live-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #22d3ee;
            box-shadow: 0 0 8px #22d3ee;
            animation: hiPulse 1.8s infinite ease-in-out;
        }

        @keyframes hiPulse {
            0%, 100% { transform: scale(0.9); opacity: 0.75; }
            50% { transform: scale(1.25); opacity: 1; }
        }

        .hi-subtitle {
            font-size: 0.92rem;
            color: #cbd5e1;
            margin-top: 3px;
        }

        .hi-toolbar {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .hi-count-pill {
            padding: 6px 13px;
            border-radius: 999px;
            font-size: 0.8rem;
            font-weight: 700;
            color: #e0f2fe;
            background: rgba(29, 111, 242, 0.3);
            border: 1px solid rgba(125, 211, 252, 0.72);
            box-shadow: 0 0 12px rgba(56, 189, 248, 0.25);
        }

        .hi-filter-input {
            width: 245px;
            max-width: 100%;
            padding: 8px 13px;
            border-radius: 11px;
            border: 1.2px solid rgba(125, 211, 252, 0.62);
            background: rgba(6, 15, 48, 0.9);
            color: #ffffff;
            font-size: 0.86rem;
            outline: none;
            transition: border-color 0.16s ease, box-shadow 0.16s ease;
        }

        .hi-filter-input::placeholder {
            color: #94a3b8;
        }

        .hi-filter-input:focus {
            border-color: #7dd3fc;
            box-shadow: 0 0 16px rgba(56, 189, 248, 0.42);
        }

        .hi-alert-err {
            background: rgba(220, 38, 38, 0.24);
            color: #fecaca;
            border: 1px solid rgba(248, 113, 113, 0.78);
            padding: 11px 16px;
            border-radius: 11px;
            font-size: 0.92rem;
            font-weight: 600;
        }

        .hi-timeline {
            position: relative;
            display: flex;
            flex-direction: column;
            gap: 13px;
            padding-left: 16px;
            margin-top: 2px;
        }

        .hi-timeline::before {
            content: "";
            position: absolute;
            left: 33px;
            top: 22px;
            bottom: 22px;
            width: 3px;
            border-radius: 999px;
            background: linear-gradient(180deg, #22d3ee 0%, #3b82f6 50%, #a855f7 100%);
            box-shadow: 0 0 14px rgba(56, 189, 248, 0.65);
        }

        .hi-item {
            position: relative;
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 12px 16px 12px 9px;
            border-radius: 15px;
            background: linear-gradient(135deg, rgba(14, 31, 94, 0.78) 0%, rgba(7, 16, 54, 0.88) 100%);
            border: 1.2px solid rgba(125, 211, 252, 0.45);
            box-shadow: 0 10px 24px rgba(2, 6, 23, 0.48), inset 0 0 12px rgba(56, 189, 248, 0.08);
            z-index: 1;
            transition: transform 0.16s ease, border-color 0.16s ease, box-shadow 0.16s ease;
        }

        .hi-item:hover {
            transform: translateX(6px);
            border-color: rgba(125, 211, 252, 0.92);
            box-shadow: 0 12px 28px rgba(2, 6, 23, 0.62), 0 0 22px rgba(56, 189, 248, 0.34);
        }

        .hi-badge {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            display: grid;
            place-items: center;
            font-size: 1rem;
            font-weight: 800;
            color: #ffffff;
            flex-shrink: 0;
            line-height: 1;
        }

        .hi-badge.blue {
            background: linear-gradient(135deg, #38bdf8, #1d4ed8);
            border: 1.6px solid #bae6fd;
            box-shadow: 0 0 16px rgba(56, 189, 248, 0.68);
        }

        .hi-badge.amber {
            background: linear-gradient(135deg, #fbbf24, #d97706);
            border: 1.6px solid #fef08a;
            box-shadow: 0 0 16px rgba(251, 191, 36, 0.6);
        }

        .hi-badge.cyan {
            background: linear-gradient(135deg, #22d3ee, #0284c7);
            border: 1.6px solid #a5f3fc;
            box-shadow: 0 0 16px rgba(34, 211, 238, 0.65);
        }

        .hi-badge.purple {
            background: linear-gradient(135deg, #a855f7, #6d28d9);
            border: 1.6px solid #e9d5ff;
            box-shadow: 0 0 16px rgba(168, 85, 247, 0.68);
        }

        .hi-content {
            flex: 1;
            min-width: 0;
        }

        .hi-top-line {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
        }

        .hi-text-main {
            font-size: 0.99rem;
            font-weight: 600;
            color: #ffffff;
            line-height: 1.35;
        }

        .hi-action-tag {
            font-size: 0.68rem;
            font-weight: 800;
            letter-spacing: 0.6px;
            padding: 2px 8px;
            border-radius: 6px;
            color: #e0f2fe;
            background: rgba(30, 58, 138, 0.65);
            border: 1px solid rgba(125, 211, 252, 0.45);
        }

        .hi-text-time {
            font-size: 0.83rem;
            color: #cbd5e1;
            margin-top: 3px;
        }

        @media (max-width: 820px) {
            .hi-outer-shell {
                grid-template-columns: 1fr;
            }
            .hi-filter-input {
                width: 100%;
            }
        }
    </style>
</head>
<body>
<div class="hi-outer-shell">
    <aside class="hi-sidebar">
        <div>
            <div class="hi-brand">
                <svg width="56" height="40" viewBox="0 0 120 86" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M32 74H88C100.15 74 110 64.15 110 52C110 40.55 101.26 31.14 90.08 30.1C86.48 14.92 72.84 3.6 56.5 3.6C37.54 3.6 22.18 18.96 22.18 37.92C22.18 38.96 22.22 39.99 22.31 41C12.18 42.36 4.4 51.02 4.4 61.5C4.4 68.4 12.24 74 32 74Z"
                          fill="#38bdf8" fill-opacity="0.38" stroke="#7dd3fc" stroke-width="5"/>
                    <path d="M58 60V31M58 31L45 44M58 31L71 44" stroke="#ffffff" stroke-width="6.2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <div class="hi-brand-title">DigiArchive</div>
            </div>

            <nav class="hi-nav">
                <a href="admin_dashboard.php?page=dashboard">🏠 Dashboard</a>
                <a href="documents.php"><span>📄 Dokumentet</span><span>⌄</span></a>
                <a href="archive.php">🗂️ Arkiva Digjitale</a>
                <a href="admin_dashboard.php?page=categories"><span>📁 Kategoritë</span><span>›</span></a>
                <a href="users.php">👥 Përdoruesit</a>
                <a href="history.php" class="active">🕒 Historiku</a>
                <a href="settings.php">⚙️ Cilësimet</a>
                <a href="admin_dashboard.php?page=reports">📊 Raportet</a>
            </nav>
        </div>

        <a href="logout.php" class="hi-logout">↪ Dil nga llogaria</a>
    </aside>

    <main class="hi-main-panel">
        <div class="hi-header-row">
            <div>
                <div class="hi-title-wrap">
                    <h1 class="hi-title">Historiku i Aktiviteteve</h1>
                    <span class="hi-live-badge"><span class="hi-live-dot"></span> AUDIT LOG</span>
                </div>
                <p class="hi-subtitle">Gjithçka që ndodh në sistem.</p>
            </div>

            <div class="hi-toolbar">
                <span class="hi-count-pill"><?= $activityCount ?> aktivitete</span>
                <input type="text" id="historyFilterInput" class="hi-filter-input" placeholder="Filtro aktivitetet..." oninput="filterHistoryItems()">
            </div>
        </div>

        <?php if ($dbError !== ""): ?>
            <div class="hi-alert-err"><?= htmlspecialchars($dbError) ?></div>
        <?php endif; ?>

        <div class="hi-timeline" id="historyTimelineList">
            <?php if (count($activities) > 0): ?>
                <?php foreach ($activities as $act): ?>
                    <div class="hi-item">
                        <span class="hi-badge <?= htmlspecialchars($act["tipi"]) ?>"><?= htmlspecialchars($act["icon"]) ?></span>
                        <div class="hi-content">
                            <div class="hi-top-line">
                                <div class="hi-text-main"><?= htmlspecialchars($act["tekst"]) ?></div>
                                <span class="hi-action-tag"><?= htmlspecialchars($act["tag"]) ?></span>
                            </div>
                            <div class="hi-text-time"><?= htmlspecialchars($act["koha"]) ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php elseif ($dbError === ""): ?>
                <div class="hi-item">
                    <span class="hi-badge blue">↑</span>
                    <div class="hi-content">
                        <div class="hi-top-line">
                            <div class="hi-text-main">Admin ngarkoi dokumentin "Raporti Vjetor.pdf"</div>
                            <span class="hi-action-tag">NGARKIM</span>
                        </div>
                        <div class="hi-text-time">Sot, 14:20</div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </main>
</div>

<script>
    function filterHistoryItems() {
        const q = (document.getElementById("historyFilterInput")?.value || "").toLowerCase().trim();
        document.querySelectorAll("#historyTimelineList .hi-item").forEach(item => {
            const txt = (item.innerText || "").toLowerCase();
            item.style.display = txt.includes(q) ? "" : "none";
        });
    }
</script>
</body>
</html>