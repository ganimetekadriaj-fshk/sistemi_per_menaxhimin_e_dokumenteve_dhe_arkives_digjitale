<?php
// admin_dashboard.php
require_once "auth_guard.php";
require_role("admin");

$csrf = ensure_csrf_token();
$adminId = (int)($_SESSION["user_id"] ?? 0);
$adminName = (string)($_SESSION["full_name"] ?? $_SESSION["user_name"] ?? "Arta Kadriaj");
$adminEmail = (string)($_SESSION["email"] ?? "admin@digarchive.com");
$adminDept = (string)($_SESSION["department"] ?? "Arkiv");

$adminInitials = "";
$nameParts = preg_split('/\s+/u', trim($adminName)) ?: [];
foreach (array_slice($nameParts, 0, 2) as $part) {
    if ($part !== "") {
        $ch = function_exists("mb_substr") ? mb_substr($part, 0, 1, "UTF-8") : substr($part, 0, 1);
        $adminInitials .= function_exists("mb_strtoupper") ? mb_strtoupper($ch, "UTF-8") : strtoupper($ch);
    }
}
if ($adminInitials === "") {
    $adminInitials = "AK";
}

$msg = "";
$err = "";
$activePage = (string)($_GET["page"] ?? "dashboard");
if (!in_array($activePage, ["dashboard", "categories", "reports"], true)) {
    $activePage = "dashboard";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token($_POST["csrf_token"] ?? null)) {
        $err = "Token i pavlefshëm sigurie (CSRF). Rifreskoni faqen.";
    } elseif (isset($_POST["add_category"])) {
        $activePage = "categories";
        $emri = trim((string)($_POST["emri"] ?? ""));
        $kodi = strtoupper(trim((string)($_POST["kodi"] ?? "")));
        $persh = trim((string)($_POST["pershkrimi"] ?? ""));

        if ($emri === "" || $kodi === "") {
            $err = "Ju lutem plotësoni emrin dhe kodin e kategorisë.";
        } else {
            try {
                $insCat = $conn->prepare(
                    "INSERT INTO kategorite (emri, kodi, pershkrimi) VALUES (:em_k, :kd_k, :pr_k)"
                );
                $insCat->execute([
                    ":em_k" => $emri,
                    ":kd_k" => $kodi,
                    ":pr_k" => $persh !== "" ? $persh : null,
                ]);
                $msg = "Kategoria '{$emri}' u shtua me sukses.";
            } catch (Throwable $e) {
                $err = "Nuk u arrit të shtohet kategoria (kontrolloni nëse kodi ose emri ekziston).";
            }
        }
    }
}

$docCols = [];
try {
    foreach ($conn->query("SHOW COLUMNS FROM dokumentet")->fetchAll() as $c) {
        $f = (string)($c["Field"] ?? $c["field"] ?? "");
        if ($f !== "") {
            $docCols[] = $f;
        }
    }
} catch (Throwable $e) {
    $docCols = [];
}
$pathSelectExpr = in_array("file_path", $docCols, true)
    ? "d.file_path AS foto_path"
    : (in_array("foto_path", $docCols, true) ? "d.foto_path AS foto_path" : "NULL AS foto_path");

$kategorite = [];
$dokumentet = [];
$perdoruesit = [];

try {
    $kategorite = $conn->query(
        "SELECT k.id, k.emri, k.kodi, k.pershkrimi, COUNT(d.id) AS nr_dok
         FROM kategorite k
         LEFT JOIN dokumentet d ON d.kategoria_id = k.id
         GROUP BY k.id, k.emri, k.kodi, k.pershkrimi
         ORDER BY k.id ASC"
    )->fetchAll();
} catch (Throwable $e) {
    $err = $err ?: "Nuk u arrit të lexohen kategoritë nga databaza.";
}

try {
    $dokumentet = $conn->query(
        "SELECT d.id, d.titulli, d.numri_protokollit, d.kategoria_id, d.owner_id, d.statusi, d.versioni, d.pershkrimi, {$pathSelectExpr}, d.created_at,
                k.emri AS kategoria, k.kodi, u.full_name AS autori
         FROM dokumentet d
         INNER JOIN kategorite k ON d.kategoria_id = k.id
         INNER JOIN users u ON d.owner_id = u.id
         ORDER BY d.id DESC"
    )->fetchAll();
} catch (Throwable $e) {
    $err = $err ?: "Nuk u arrit të lexohen dokumentet nga databaza.";
}

try {
    $perdoruesit = $conn->query(
        "SELECT id, full_name, username, email, department, role, created_at
         FROM users
         ORDER BY id ASC"
    )->fetchAll();
} catch (Throwable $e) {
    $err = $err ?: "Nuk u arrit të lexohen përdoruesit nga databaza.";
}

$totalDocs = count($dokumentet);
$totalArchived = count(array_filter($dokumentet, fn($x) => ($x["statusi"] ?? "") === "I arkivuar"));
$totalPending = count(array_filter($dokumentet, fn($x) => ($x["statusi"] ?? "") === "Ne shqyrtim"));
$totalUsers = count($perdoruesit);

$totalDocsSafe = max(0, (int)$totalDocs);
$archivedCount = $totalArchived;
$reviewCount = $totalPending;
$activeCount = max(0, $totalDocsSafe - $archivedCount - $reviewCount);
$catCount = count($kategorite);

$topCategoryName = "-";
$topCategoryCount = 0;
foreach ($kategorite as $kItem) {
    $cVal = (int)($kItem["nr_dok"] ?? 0);
    if ($cVal >= $topCategoryCount && $catCount > 0) {
        $topCategoryCount = $cVal;
        $topCategoryName = (string)$kItem["emri"];
    }
}

$pct = static function (int $part) use ($totalDocsSafe): float {
    if ($totalDocsSafe <= 0) {
        return 0.0;
    }
    return round(($part / $totalDocsSafe) * 100, 1);
};
?>
<!DOCTYPE html>
<html lang="sq">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DigiArchive — Dashboard</title>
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
                0 0 40px rgba(56, 189, 248, 0.55),
                0 0 56px rgba(168, 85, 247, 0.4);
            background: linear-gradient(180deg, #03071d 0%, #081446 55%, #160c4a 100%);
        }

        .side-nav {
            padding: 16px 12px 16px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            color: #ffffff;
            position: sticky;
            top: 0;
            height: 100vh;
        }

        .side-logo {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            margin-bottom: 16px;
        }

        .side-logo svg {
            filter: drop-shadow(0 0 16px rgba(56, 189, 248, 0.95));
        }

        .side-logo-title {
            font-size: 1.45rem;
            font-weight: 800;
            margin-top: 4px;
            color: #ffffff;
            text-shadow: 0 0 14px rgba(56, 189, 248, 0.4);
        }

        .nav-list {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .nav-btn {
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

        .nav-btn:hover {
            background: rgba(56, 189, 248, 0.18);
            color: #ffffff;
            text-decoration: none;
        }

        .nav-btn.active {
            background: linear-gradient(90deg, #1d6ff2 0%, #2563eb 55%, #3b82f6 100%);
            border: 1.2px solid rgba(186, 230, 253, 0.95);
            color: #ffffff;
            font-weight: 700;
            box-shadow: 0 0 22px rgba(56, 189, 248, 0.72), inset 0 0 10px rgba(255, 255, 255, 0.24);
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
            text-decoration: none;
            border-top: 1px solid rgba(125, 211, 252, 0.22);
            transition: all 0.16s ease;
        }

        .logout-link:hover {
            color: #fda4af;
            text-decoration: none;
        }

        .main-area {
            position: relative;
            margin: 6px;
            border-radius: 20px;
            border: 1.8px solid rgba(125, 211, 252, 0.88);
            background:
                radial-gradient(circle at 18% 25%, rgba(56, 189, 248, 0.28) 0%, transparent 45%),
                radial-gradient(circle at 88% 82%, rgba(192, 132, 252, 0.42) 0%, transparent 52%),
                linear-gradient(135deg, rgba(6, 16, 58, 0.95) 0%, rgba(11, 24, 78, 0.93) 55%, rgba(22, 12, 74, 0.96) 100%);
            box-shadow:
                0 0 32px rgba(56, 189, 248, 0.48),
                0 0 48px rgba(168, 85, 247, 0.35),
                inset 0 0 22px rgba(56, 189, 248, 0.18);
            padding: 16px 20px 24px;
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .top-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
        }

        .search-pill {
            flex: 1;
            max-width: 560px;
            height: 38px;
            border-radius: 999px;
            background: rgba(241, 246, 255, 0.97);
            border: 1.4px solid rgba(186, 230, 253, 0.9);
            padding: 0 14px;
            display: flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 6px 24px rgba(2, 6, 23, 0.55), 0 0 18px rgba(56, 189, 248, 0.25);
        }

        .search-pill input {
            flex: 1;
            border: none;
            outline: none;
            background: transparent;
            color: #0f172a;
            font-size: 0.86rem;
            font-weight: 500;
        }

        .search-pill input::placeholder {
            color: #475569;
        }

        .shortcut-tag {
            font-size: 0.72rem;
            color: #334155;
            background: rgba(203, 213, 225, 0.65);
            padding: 2px 7px;
            border-radius: 6px;
            font-weight: 600;
        }

        .top-right {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .bell-wrap {
            position: relative;
            cursor: pointer;
            color: #f8fafc;
            display: flex;
            align-items: center;
            filter: drop-shadow(0 0 8px rgba(251, 146, 60, 0.45));
        }

        .bell-dot {
            position: absolute;
            top: -5px;
            right: -6px;
            width: 15px;
            height: 15px;
            border-radius: 50%;
            background: #ef4444;
            color: #ffffff;
            font-size: 0.66rem;
            font-weight: 700;
            display: grid;
            place-items: center;
            box-shadow: 0 0 10px rgba(239, 68, 68, 0.85);
        }

        .profile-pill {
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
        }

        .profile-circle {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: linear-gradient(135deg, #38bdf8, #a855f7);
            border: 1.6px solid #bae6fd;
            display: grid;
            place-items: center;
            font-size: 0.76rem;
            font-weight: 800;
            color: #ffffff;
            box-shadow: 0 0 14px rgba(56, 189, 248, 0.65);
        }

        .page-view {
            display: none;
        }

        .page-view.active {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .hero-banner {
            position: relative;
            border-radius: 18px;
            border: 1.5px solid rgba(125, 211, 252, 0.72);
            background:
                radial-gradient(circle at 64% 48%, rgba(56, 189, 248, 0.56) 0%, transparent 44%),
                radial-gradient(circle at 88% 34%, rgba(192, 132, 252, 0.52) 0%, transparent 46%),
                linear-gradient(110deg, rgba(7, 19, 68, 0.94) 0%, rgba(17, 29, 92, 0.9) 55%, rgba(38, 17, 102, 0.88) 100%);
            padding: 20px 22px;
            display: grid;
            grid-template-columns: 1.15fr 0.95fr 0.52fr;
            align-items: center;
            gap: 14px;
            overflow: hidden;
            box-shadow:
                0 18px 44px rgba(2, 6, 23, 0.72),
                0 0 28px rgba(56, 189, 248, 0.28),
                inset 0 0 24px rgba(56, 189, 248, 0.18);
        }

        .hero-banner h1 {
            font-size: 1.72rem;
            font-weight: 800;
            margin-bottom: 6px;
            text-shadow: 0 0 18px rgba(56, 189, 248, 0.25);
        }

        .hero-banner p {
            font-size: 0.92rem;
            color: #cbd5e1;
            line-height: 1.42;
            max-width: 360px;
        }

        .hero-3d-art svg {
            width: 100%;
            max-height: 158px;
            display: block;
            margin: 0 auto;
            filter: drop-shadow(0 0 22px rgba(56, 189, 248, 0.65));
        }

        .clock-card {
            background: rgba(9, 20, 68, 0.84);
            border: 1.4px solid rgba(125, 211, 252, 0.75);
            border-radius: 14px;
            padding: 12px 14px;
            text-align: center;
            box-shadow:
                0 0 22px rgba(56, 189, 248, 0.35),
                inset 0 0 16px rgba(56, 189, 248, 0.2);
        }

        .clock-top-row {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-bottom: 4px;
        }

        .clock-date-lbl {
            font-size: 0.72rem;
            color: #e2e8f0;
            line-height: 1.25;
            text-align: left;
        }

        .clock-big-time {
            font-size: 1.52rem;
            font-weight: 800;
            letter-spacing: 0.5px;
            color: #ffffff;
            text-shadow: 0 0 14px rgba(125, 211, 252, 0.45);
        }

        .kpi-row {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 14px;
        }

        .kpi-card {
            border-radius: 15px;
            padding: 13px 15px;
            display: flex;
            align-items: center;
            gap: 12px;
            background: linear-gradient(155deg, rgba(13, 28, 86, 0.88) 0%, rgba(7, 15, 50, 0.94) 100%);
            border: 1.5px solid rgba(125, 211, 252, 0.75);
            box-shadow:
                0 12px 30px rgba(2, 6, 23, 0.65),
                0 0 20px rgba(56, 189, 248, 0.28),
                inset 0 0 16px rgba(56, 189, 248, 0.16);
        }

        .kpi-card.green-tone {
            border-color: rgba(52, 211, 153, 0.82);
            box-shadow:
                0 12px 30px rgba(2, 6, 23, 0.65),
                0 0 20px rgba(16, 185, 129, 0.28),
                inset 0 0 16px rgba(16, 185, 129, 0.18);
        }

        .kpi-card.amber-tone {
            border-color: rgba(251, 191, 36, 0.82);
            box-shadow:
                0 12px 30px rgba(2, 6, 23, 0.65),
                0 0 20px rgba(245, 158, 11, 0.28),
                inset 0 0 16px rgba(245, 158, 11, 0.18);
        }

        .kpi-card.purple-tone {
            border-color: rgba(192, 132, 252, 0.85);
            box-shadow:
                0 12px 30px rgba(2, 6, 23, 0.65),
                0 0 22px rgba(168, 85, 247, 0.34),
                inset 0 0 18px rgba(168, 85, 247, 0.2);
        }

        .kpi-icon-box {
            width: 42px;
            height: 42px;
            border-radius: 11px;
            display: grid;
            place-items: center;
            flex-shrink: 0;
            font-size: 1.15rem;
        }

        .kpi-num-line {
            display: flex;
            align-items: baseline;
            gap: 6px;
        }

        .kpi-num {
            font-size: 1.38rem;
            font-weight: 800;
            color: #ffffff;
        }

        .kpi-delta {
            font-size: 0.75rem;
            font-weight: 700;
            color: #34d399;
        }

        .kpi-delta.warn {
            color: #fbbf24;
        }

        .kpi-sub {
            font-size: 0.78rem;
            color: #cbd5e1;
            margin-top: 2px;
        }

        .bottom-row {
            display: grid;
            grid-template-columns: 1fr 248px;
            gap: 14px;
        }

        .glass-panel {
            background: linear-gradient(160deg, rgba(13, 27, 82, 0.86) 0%, rgba(7, 14, 48, 0.94) 100%);
            border: 1.5px solid rgba(125, 211, 252, 0.72);
            border-radius: 16px;
            padding: 14px 16px;
            box-shadow:
                0 16px 38px rgba(2, 6, 23, 0.68),
                0 0 24px rgba(56, 189, 248, 0.24),
                inset 0 0 18px rgba(56, 189, 248, 0.14);
        }

        .panel-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 8px;
            flex-wrap: wrap;
        }

        .panel-title {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.98rem;
            font-weight: 700;
            color: #ffffff;
        }

        .period-select {
            background: rgba(15, 29, 86, 0.9);
            border: 1px solid rgba(125, 211, 252, 0.6);
            color: #e2e8f0;
            padding: 5px 10px;
            border-radius: 8px;
            font-size: 0.78rem;
            outline: none;
        }

        .ai-box {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: space-between;
            text-align: center;
        }

        .ai-robot-wrap {
            margin: 6px auto 6px;
            width: 86px;
            height: 78px;
            display: grid;
            place-items: center;
            filter: drop-shadow(0 0 18px rgba(56, 189, 248, 0.75));
        }

        .btn-ask-now {
            width: 100%;
            margin-top: 10px;
            padding: 8px 14px;
            border-radius: 999px;
            border: 1.2px solid rgba(186, 230, 253, 0.85);
            background: linear-gradient(90deg, #1668f0 0%, #3b5bfd 55%, #7248ff 100%);
            color: #ffffff;
            font-size: 0.86rem;
            font-weight: 700;
            cursor: pointer;
            display: inline-block;
            box-shadow: 0 8px 22px rgba(59, 130, 246, 0.58), 0 0 18px rgba(114, 72, 255, 0.45);
        }

        .btn-ask-now:hover {
            filter: brightness(1.08);
            text-decoration: none;
        }

        .btn-primary-pill {
            background: linear-gradient(90deg, #1d6ff2 0%, #3b5bfd 55%, #6366f1 100%);
            border: 1.2px solid rgba(186, 230, 253, 0.82);
            color: #ffffff;
            padding: 8px 15px;
            border-radius: 10px;
            font-size: 0.85rem;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            box-shadow: 0 0 16px rgba(59, 130, 246, 0.45);
        }

        .cat-stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            margin: 12px 0 14px;
        }

        .cat-stat-card {
            border-radius: 14px;
            padding: 13px 15px;
            background: linear-gradient(155deg, rgba(16, 33, 98, 0.88) 0%, rgba(7, 15, 52, 0.96) 100%);
            border: 1.3px solid rgba(125, 211, 252, 0.65);
            box-shadow: 0 0 18px rgba(56, 189, 248, 0.22), inset 0 0 12px rgba(56, 189, 248, 0.12);
        }

        .cat-stat-val {
            font-size: 1.3rem;
            font-weight: 800;
            color: #ffffff;
        }

        .cat-stat-lbl {
            font-size: 0.78rem;
            color: #cbd5e1;
            margin-top: 2px;
        }

        .cat-form-box {
            border-radius: 14px;
            padding: 13px 14px;
            background: rgba(7, 16, 56, 0.76);
            border: 1.2px solid rgba(125, 211, 252, 0.42);
            margin-bottom: 14px;
        }

        .cat-filter-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 8px;
            flex-wrap: wrap;
        }

        .cat-filter-input {
            max-width: 300px;
            width: 100%;
            padding: 7px 12px;
            border-radius: 10px;
            border: 1px solid rgba(125, 211, 252, 0.45);
            background: rgba(6, 14, 44, 0.88);
            color: #ffffff;
            font-size: 0.84rem;
            outline: none;
        }

        .rep-header-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn-secondary-pill {
            background: rgba(15, 29, 86, 0.9);
            border: 1.2px solid rgba(125, 211, 252, 0.72);
            color: #e0f2fe;
            padding: 8px 14px;
            border-radius: 10px;
            font-size: 0.85rem;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.16s ease;
        }

        .btn-secondary-pill:hover {
            background: rgba(56, 189, 248, 0.22);
            border-color: #ffffff;
            color: #ffffff;
        }

        .rep-kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 12px;
            margin-top: 12px;
            margin-bottom: 14px;
        }

        .rep-mini-card {
            border-radius: 14px;
            padding: 13px 15px;
            background: linear-gradient(155deg, rgba(16, 33, 98, 0.88) 0%, rgba(7, 15, 52, 0.96) 100%);
            border: 1.3px solid rgba(125, 211, 252, 0.65);
            box-shadow: 0 0 18px rgba(56, 189, 248, 0.22), inset 0 0 12px rgba(56, 189, 248, 0.12);
        }

        .rep-mini-val {
            font-size: 1.35rem;
            font-weight: 800;
            color: #ffffff;
        }

        .rep-mini-lbl {
            font-size: 0.78rem;
            color: #cbd5e1;
            margin-top: 2px;
        }

        .rep-split-grid {
            display: grid;
            grid-template-columns: 1.35fr 0.85fr;
            gap: 14px;
            margin-top: 6px;
        }

        .rep-subpanel {
            border-radius: 15px;
            padding: 15px 16px;
            background: rgba(7, 16, 56, 0.78);
            border: 1.2px solid rgba(125, 211, 252, 0.45);
        }

        .rep-subpanel h3 {
            font-size: 0.98rem;
            font-weight: 700;
            color: #ffffff;
            margin-bottom: 12px;
        }

        .rep-bar-track {
            width: 100%;
            height: 8px;
            border-radius: 999px;
            background: rgba(148, 163, 184, 0.2);
            overflow: hidden;
            margin-top: 5px;
        }

        .rep-bar-fill {
            height: 100%;
            border-radius: 999px;
            background: linear-gradient(90deg, #38bdf8, #818cf8, #c084fc);
            box-shadow: 0 0 10px rgba(56, 189, 248, 0.65);
        }

        .rep-status-item {
            margin-bottom: 12px;
        }

        .rep-status-item:last-child {
            margin-bottom: 0;
        }

        .rep-status-top {
            display: flex;
            justify-content: space-between;
            font-size: 0.85rem;
            font-weight: 600;
            color: #e2e8f0;
        }

        .data-tbl {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
        }

        .data-tbl th {
            text-align: left;
            font-size: 0.8rem;
            color: #bae6fd;
            padding: 10px;
            background: rgba(15, 29, 82, 0.85);
            border-bottom: 1px solid rgba(96, 165, 250, 0.25);
        }

        .data-tbl td {
            padding: 10px;
            font-size: 0.86rem;
            color: #e2e8f0;
            border-bottom: 1px solid rgba(148, 163, 184, 0.14);
        }

        .data-tbl tbody tr:hover {
            background: rgba(56, 189, 248, 0.08);
        }

        .pill-badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 0.74rem;
            font-weight: 700;
            background: rgba(59, 130, 246, 0.24);
            border: 1px solid rgba(125, 211, 252, 0.65);
            color: #bae6fd;
            box-shadow: 0 0 10px rgba(56, 189, 248, 0.22);
        }

        .form-cols {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 12px;
            align-items: center;
        }

        .form-cols input,
        .form-cols select,
        .form-cols textarea {
            width: 100%;
            padding: 9px 12px;
            border-radius: 10px;
            border: 1px solid rgba(125, 211, 252, 0.42);
            background: rgba(6, 14, 44, 0.88);
            color: #ffffff;
            font-size: 0.88rem;
            outline: none;
        }

        .form-cols input:focus {
            border-color: #7dd3fc;
            box-shadow: 0 0 12px rgba(56, 189, 248, 0.3);
        }

        .msg-ok {
            background: rgba(16, 185, 129, 0.18);
            border: 1px solid rgba(52, 211, 153, 0.5);
            color: #6ee7b7;
            padding: 9px 14px;
            border-radius: 10px;
            font-size: 0.86rem;
        }

        .msg-err {
            background: rgba(239, 68, 68, 0.18);
            border: 1px solid rgba(248, 113, 113, 0.5);
            color: #fca5a5;
            padding: 9px 14px;
            border-radius: 10px;
            font-size: 0.86rem;
        }

        @media (max-width: 1080px) {
            .hero-banner,
            .kpi-row,
            .bottom-row,
            .cat-stats-grid,
            .rep-kpi-grid,
            .rep-split-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 820px) {
            .app-shell {
                grid-template-columns: 1fr;
            }
            .side-nav {
                position: relative;
                height: auto;
            }
        }

        @media print {
            .side-nav,
            .top-bar,
            .rep-header-actions {
                display: none !important;
            }
            .app-shell {
                grid-template-columns: 1fr !important;
            }
            body {
                background: #060f3a !important;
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
                    <path d="M32 74H88C100.15 74 110 64.15 110 52C110 40.55 101.26 31.14 90.08 30.1C86.48 14.92 72.84 3.6 56.5 3.6C37.54 3.6 22.18 18.96 22.18 37.92C22.18 38.96 22.22 39.99 22.31 41C12.18 42.36 4.4 51.02 4.4 61.5C4.4 68.4 12.24 74 32 74Z"
                          fill="#38bdf8" fill-opacity="0.38" stroke="#7dd3fc" stroke-width="5"/>
                    <path d="M58 60V31M58 31L45 44M58 31L71 44" stroke="#ffffff" stroke-width="6.2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <div class="side-logo-title">DigiArchive</div>
            </div>

            <nav class="nav-list">
                <a href="admin_dashboard.php?page=dashboard" class="nav-btn <?= $activePage === 'dashboard' ? 'active' : '' ?>">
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
                     <span class="nav-btn-left">📚 Regjistri i Dokumenteve</span>
                </a>
                <a href="te_arkivuara.php" class="nav-btn">
                    <span class="nav-btn-left">
                     <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                     <rect x="3" y="4" width="18" height="5" rx="1.5" stroke="#67e8f9" stroke-width="2"/>
                    <path d="M5 9V18.5C5 19.3284 5.67157 20 6.5 20H17.5C18.3284 20 19 19.3284 19 18.5V9"
                  stroke="#c4b5fd" stroke-width="2" stroke-linecap="round"/>
                    <path d="M10 13.5H14" stroke="#ffffff" stroke-width="2" stroke-linecap="round"/>
                </svg>
                <span>Dokumentet e Arkivuara</span>
                </span>
                </a>
                <a href="admin_dashboard.php?page=categories" class="nav-btn <?= $activePage === 'categories' ? 'active' : '' ?>">
                    <span class="nav-btn-left">📁 Kategoritë</span>
                    <span>›</span>
                </a>
                <a href="users.php" class="nav-btn">
                    <span class="nav-btn-left">👥 Përdoruesit</span>
                </a>
                <a href="history.php" class="nav-btn">
                    <span class="nav-btn-left">🕒 Historiku</span>
                </a>
                <a href="settings.php" class="nav-btn">
                    <span class="nav-btn-left">⚙️ Cilësimet</span>
                </a>
                <a href="admin_dashboard.php?page=reports" class="nav-btn <?= $activePage === 'reports' ? 'active' : '' ?>">
                    <span class="nav-btn-left">📊 Raportet</span>
                </a>
               
            </nav>
        </div>

        <a href="logout.php" class="logout-link">↪ Dil nga llogaria</a>
    </aside>

    <main class="main-area">
        <header class="top-bar">
            <div class="search-pill">
                <span style="color:#1e293b;">🔍</span>
                <input type="text" id="topSearch" placeholder="Kërko dokumente..." onkeyup="if (event.key === 'Enter' && this.value.trim()) window.location.href = 'katalogu.php?q=' + encodeURIComponent(this.value.trim());">
                <span class="shortcut-tag">Ctrl + K</span>
            </div>

            <div class="top-right">
                <a href="history.php" class="bell-wrap" title="Njoftimet">
                    <span style="font-size:1.15rem;">🔔</span>
                    <span class="bell-dot">2</span>
                </a>
                <a href="settings.php" class="profile-pill" style="color:#ffffff;">
                    <div class="profile-circle"><?= htmlspecialchars($adminInitials) ?></div>
                    <div>
                        <div style="font-size:0.84rem; font-weight:700; line-height:1.15;"><?= htmlspecialchars($adminName) ?></div>
                        <div style="font-size:0.72rem; color:#94a3b8; line-height:1.15;">Admin</div>
                    </div>
                    <span style="font-size:0.75rem; color:#cbd5e1;">⌄</span>
                </a>
            </div>
        </header>

        <?php if ($msg !== ""): ?><div class="msg-ok"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
        <?php if ($err !== ""): ?><div class="msg-err"><?= htmlspecialchars($err) ?></div><?php endif; ?>

        <section id="view-dashboard" class="page-view <?= $activePage === 'dashboard' ? 'active' : '' ?>">
            <div class="hero-banner">
                <div>
                    <h1>Mirë se vini në DigiArchive!</h1>
                    <p>Menaxhoni dokumentet tuaj në mënyrë të thjeshtë, të sigurt dhe efikase.</p>
                </div>

                <div class="hero-3d-art">
                    <svg viewBox="0 0 360 170" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <defs>
                            <radialGradient id="pedGlow2" cx="50%" cy="55%" r="50%">
                                <stop offset="0%" stop-color="#38bdf8" stop-opacity="0.92"/>
                                <stop offset="55%" stop-color="#2563eb" stop-opacity="0.45"/>
                                <stop offset="100%" stop-color="#2563eb" stop-opacity="0"/>
                            </radialGradient>
                            <linearGradient id="towerBlue" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="#7dd3fc"/>
                                <stop offset="100%" stop-color="#1d4ed8"/>
                            </linearGradient>
                            <linearGradient id="towerPurple" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="#d8b4fe"/>
                                <stop offset="100%" stop-color="#6d28d9"/>
                            </linearGradient>
                        </defs>
                        <ellipse cx="180" cy="134" rx="142" ry="30" fill="url(#pedGlow2)"/>
                        <ellipse cx="180" cy="136" rx="102" ry="23" fill="#071859" stroke="#7dd3fc" stroke-width="2.8"/>
                        <ellipse cx="180" cy="128" rx="82" ry="17" fill="#17389c" stroke="#e0f2fe" stroke-width="1.8"/>

                        <rect x="128" y="52" width="24" height="64" rx="4" fill="url(#towerBlue)" stroke="#e0f2fe" stroke-width="1.4"/>
                        <rect x="156" y="32" width="26" height="86" rx="5" fill="url(#towerBlue)" stroke="#ffffff" stroke-width="1.6"/>
                        <rect x="186" y="46" width="24" height="74" rx="4" fill="url(#towerPurple)" stroke="#f3e8ff" stroke-width="1.4"/>

                        <rect x="102" y="74" width="21" height="29" rx="3.5" transform="rotate(-12 102 74)" fill="#bae6fd" fill-opacity="0.95" stroke="#ffffff" stroke-width="1"/>
                        <rect x="218" y="62" width="27" height="33" rx="4" transform="rotate(10 218 62)" fill="#ddd6fe" fill-opacity="0.95" stroke="#ffffff" stroke-width="1"/>
                        <circle cx="169" cy="64" r="7.5" fill="#38bdf8" stroke="#ffffff" stroke-width="1.2"/>
                        <path d="M169 68V60M169 60L166 63M169 60L172 63" stroke="#ffffff" stroke-width="1.8" stroke-linecap="round"/>
                    </svg>
                </div>

                <div class="clock-card">
                    <div class="clock-top-row">
                        <svg width="26" height="26" viewBox="0 0 28 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <circle cx="14" cy="14" r="11.5" fill="#1e3a8a" fill-opacity="0.55" stroke="#ffffff" stroke-width="2"/>
                            <path d="M14 8.5V14L18 16.5" stroke="#ffffff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        <div class="clock-date-lbl" id="clockDateStr"><?= date("d.m.Y") ?></div>
                    </div>
                    <div class="clock-big-time" id="clockTimeStr"><?= date("H:i:s") ?></div>
                </div>
            </div>

            <div class="kpi-row">
                <div class="kpi-card">
                    <div class="kpi-icon-box" style="background:rgba(59,130,246,0.28); border:1.2px solid rgba(147,197,253,0.7); color:#7dd3fc;">📄</div>
                    <div>
                        <div class="kpi-num-line">
                            <span class="kpi-num"><?= $totalDocs ?></span>
                            <span class="kpi-delta">↗ +12%</span>
                        </div>
                        <div class="kpi-sub">Totali Dokumenteve</div>
                    </div>
                </div>

                <div class="kpi-card green-tone">
                    <div class="kpi-icon-box" style="background:rgba(16,185,129,0.28); border:1.2px solid rgba(110,231,183,0.75); color:#6ee7b7;">✅</div>
                    <div>
                        <div class="kpi-num-line">
                            <span class="kpi-num"><?= $totalArchived ?></span>
                            <span class="kpi-delta">↗ +8%</span>
                        </div>
                        <div class="kpi-sub">Të Arkivuara</div>
                    </div>
                </div>

                <div class="kpi-card amber-tone">
                    <div class="kpi-icon-box" style="background:rgba(245,158,11,0.28); border:1.2px solid rgba(253,230,138,0.75); color:#fcd34d;">👥</div>
                    <div>
                        <div class="kpi-num-line">
                            <span class="kpi-num"><?= $totalPending ?></span>
                            <span class="kpi-delta warn">↗ +5%</span>
                        </div>
                        <div class="kpi-sub">Në Pritje</div>
                    </div>
                </div>

                <div class="kpi-card purple-tone">
                    <div class="kpi-icon-box" style="background:rgba(168,85,247,0.3); border:1.2px solid rgba(233,213,255,0.78); color:#e9d5ff;">🕒</div>
                    <div>
                        <div class="kpi-num-line">
                            <span class="kpi-num"><?= $totalUsers ?></span>
                            <span class="kpi-delta">↗ +10%</span>
                        </div>
                        <div class="kpi-sub">Përdorues Aktivë</div>
                    </div>
                </div>
            </div>

            <div class="bottom-row">
                <div class="glass-panel">
                    <div class="panel-top">
                        <div class="panel-title">📈 Aktiviteti i Fundit</div>
                        <select class="period-select">
                            <option>6 Muajt e Fundit</option>
                            <option>12 Muajt e Fundit</option>
                        </select>
                    </div>

                    <svg viewBox="0 0 640 165" width="100%" height="165" xmlns="http://www.w3.org/2000/svg">
                        <defs>
                            <linearGradient id="actLineGrad" x1="0%" y1="0%" x2="100%" y2="0%">
                                <stop offset="0%" stop-color="#7dd3fc"/>
                                <stop offset="55%" stop-color="#38bdf8"/>
                                <stop offset="100%" stop-color="#d8b4fe"/>
                            </linearGradient>
                            <linearGradient id="actFillGrad" x1="0%" y1="0%" x2="0%" y2="100%">
                                <stop offset="0%" stop-color="#38bdf8" stop-opacity="0.48"/>
                                <stop offset="100%" stop-color="#6366f1" stop-opacity="0.04"/>
                            </linearGradient>
                        </defs>

                        <text x="8" y="28" fill="#cbd5e1" font-size="11">1.5k</text>
                        <text x="14" y="68" fill="#cbd5e1" font-size="11">1k</text>
                        <text x="10" y="108" fill="#cbd5e1" font-size="11">500</text>
                        <text x="20" y="138" fill="#cbd5e1" font-size="11">0</text>

                        <line x1="42" y1="24" x2="625" y2="24" stroke="rgba(148,163,184,0.18)"/>
                        <line x1="42" y1="64" x2="625" y2="64" stroke="rgba(148,163,184,0.18)"/>
                        <line x1="42" y1="104" x2="625" y2="104" stroke="rgba(148,163,184,0.18)"/>
                        <line x1="42" y1="134" x2="625" y2="134" stroke="rgba(148,163,184,0.26)"/>

                        <path d="M58 102 C 115 62, 145 58, 174 64 C 215 72, 248 92, 290 88 C 335 84, 368 54, 406 56 C 448 58, 480 86, 522 80 C 562 74, 588 46, 610 34 L 610 134 L 58 134 Z"
                              fill="url(#actFillGrad)"/>
                        <path d="M58 102 C 115 62, 145 58, 174 64 C 215 72, 248 92, 290 88 C 335 84, 368 54, 406 56 C 448 58, 480 86, 522 80 C 562 74, 588 46, 610 34"
                              fill="none" stroke="url(#actLineGrad)" stroke-width="3.6" stroke-linecap="round"/>

                        <g fill="#ffffff" stroke="#38bdf8" stroke-width="2">
                            <circle cx="58" cy="102" r="4.5"/>
                            <circle cx="174" cy="64" r="4.5"/>
                            <circle cx="290" cy="88" r="4.5"/>
                            <circle cx="406" cy="56" r="4.5"/>
                            <circle cx="522" cy="80" r="4.5"/>
                            <circle cx="610" cy="34" r="4.5"/>
                        </g>

                        <g fill="#cbd5e1" font-size="11" text-anchor="middle">
                            <text x="58" y="152">Jan</text>
                            <text x="174" y="152">Feb</text>
                            <text x="290" y="152">Mar</text>
                            <text x="406" y="152">Apr</text>
                            <text x="522" y="152">Maj</text>
                            <text x="610" y="152">Qer</text>
                        </g>
                    </svg>
                </div>

                <div class="glass-panel ai-box">
                    <div class="panel-title" style="justify-content:center; width:100%;">🤖 AI Assistant</div>
                    <div class="ai-robot-wrap">
                        <svg viewBox="0 0 90 82" width="84" height="78" xmlns="http://www.w3.org/2000/svg">
                            <line x1="45" y1="6" x2="45" y2="18" stroke="#bae6fd" stroke-width="3.2"/>
                            <circle cx="45" cy="6" r="4.5" fill="#7dd3fc"/>
                            <rect x="20" y="18" width="50" height="38" rx="14" fill="#2563eb" stroke="#bae6fd" stroke-width="2.6"/>
                            <rect x="26" y="25" width="38" height="22" rx="8" fill="#061240"/>
                            <circle cx="37" cy="36" r="4.8" fill="#7dd3fc"/>
                            <circle cx="53" cy="36" r="4.8" fill="#7dd3fc"/>
                            <path d="M40 42 Q45 45 50 42" stroke="#bae6fd" stroke-width="2.2" fill="none" stroke-linecap="round"/>
                            <rect x="28" y="58" width="34" height="16" rx="7" fill="#3b82f6" stroke="#bae6fd" stroke-width="2.2"/>
                        </svg>
                    </div>
                    <div style="font-size:0.9rem; font-weight:700;">Si mund t'ju ndihmoj sot?</div>
                    <a href="documents.php" class="btn-ask-now">Pyet tani →</a>
                </div>
            </div>
        </section>

        <section id="view-categories" class="page-view <?= $activePage === 'categories' ? 'active' : '' ?>">
            <div class="glass-panel">
                <div class="panel-top">
                    <div>
                        <h2 style="font-size:1.25rem; font-weight:800;">📁 Kategoritë e Dokumenteve</h2>
                        <p style="font-size:0.84rem; color:#cbd5e1; margin-top:2px;">
                            Shtoni, kërkoni dhe monitoroni kategoritë kryesore të arkivës digjitale.
                        </p>
                    </div>
                    <a href="archive.php" class="btn-primary-pill">Shiko në Arkivë →</a>
                </div>

                <div class="cat-stats-grid">
                    <div class="cat-stat-card">
                        <div class="cat-stat-val"><?= $catCount ?></div>
                        <div class="cat-stat-lbl">Kategori Totale</div>
                    </div>
                    <div class="cat-stat-card" style="border-color:rgba(52,211,153,0.72);">
                        <div class="cat-stat-val" style="color:#6ee7b7;"><?= $totalDocsSafe ?></div>
                        <div class="cat-stat-lbl">Dokumente të Klasifikuara</div>
                    </div>
                    <div class="cat-stat-card" style="border-color:rgba(192,132,252,0.75);">
                        <div class="cat-stat-val" style="color:#e9d5ff; font-size:1.05rem;"><?= htmlspecialchars($topCategoryName) ?></div>
                        <div class="cat-stat-lbl">Më e Ngarkuara (<?= $topCategoryCount ?> dok.)</div>
                    </div>
                </div>

                <div class="cat-form-box">
                    <div style="font-size:0.88rem; font-weight:700; color:#bae6fd; margin-bottom:8px;">
                        + Shto Kategori të Re
                    </div>
                    <form method="POST" action="admin_dashboard.php?page=categories" class="form-cols">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                        <input type="text" name="emri" placeholder="Emri i kategorisë" required>
                        <input type="text" name="kodi" placeholder="Kodi (p.sh. FIN)" required>
                        <input type="text" name="pershkrimi" placeholder="Përshkrimi">
                        <button type="submit" name="add_category" class="btn-primary-pill">+ Shto Kategori</button>
                    </form>
                </div>

                <div class="cat-filter-row">
                    <span style="font-size:0.95rem; font-weight:700; color:#ffffff;">Lista e Kategorive</span>
                    <input type="text" id="catFilterInput" class="cat-filter-input" placeholder="Filtro sipas emrit ose kodit..." oninput="filterCategoriesTable()">
                </div>

                <table class="data-tbl" id="categoriesDataTable">
                    <thead>
                        <tr>
                            <th>Kodi</th>
                            <th>Emri</th>
                            <th>Përshkrimi</th>
                            <th>Dokumente</th>
                            <th>Shpërndarja</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($kategorite as $k): ?>
                            <?php
                            $nrK = (int)($k["nr_dok"] ?? 0);
                            $pK = $pct($nrK);
                            ?>
                            <tr>
                                <td><span class="pill-badge"><?= htmlspecialchars((string)$k["kodi"]) ?></span></td>
                                <td><strong><?= htmlspecialchars((string)$k["emri"]) ?></strong></td>
                                <td><?= htmlspecialchars((string)($k["pershkrimi"] ?? "-")) ?></td>
                                <td><strong><?= $nrK ?></strong></td>
                                <td style="min-width:120px;">
                                    <div style="font-size:0.76rem; color:#bae6fd; font-weight:700;"><?= $pK ?>%</div>
                                    <div class="rep-bar-track">
                                        <div class="rep-bar-fill" style="width:<?= min(100, $pK) ?>%;"></div>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section id="view-reports" class="page-view <?= $activePage === 'reports' ? 'active' : '' ?>">
            <div class="glass-panel">
                <div class="panel-top">
                    <div>
                        <h2 style="font-size:1.25rem; font-weight:800;">📊 Raportet e Arkivës</h2>
                        <p style="font-size:0.84rem; color:#cbd5e1; margin-top:2px;">
                            Përmbledhje analitike e dokumenteve sipas kategorive dhe statusit në sistem.
                        </p>
                    </div>
                    <div class="rep-header-actions">
                        <button type="button" class="btn-secondary-pill" onclick="exportReportCsv()">⬇ Eksporto CSV</button>
                        <button type="button" class="btn-primary-pill" onclick="window.print()">🖨️ Printo</button>
                    </div>
                </div>

                <div class="rep-kpi-grid">
                    <div class="rep-mini-card">
                        <div class="rep-mini-val"><?= $totalDocsSafe ?></div>
                        <div class="rep-mini-lbl">Totali i Dokumenteve</div>
                    </div>
                    <div class="rep-mini-card" style="border-color:rgba(52,211,153,0.72);">
                        <div class="rep-mini-val" style="color:#6ee7b7;"><?= $archivedCount ?></div>
                        <div class="rep-mini-lbl">Të Arkivuara (<?= $pct($archivedCount) ?>%)</div>
                    </div>
                    <div class="rep-mini-card" style="border-color:rgba(251,191,36,0.72);">
                        <div class="rep-mini-val" style="color:#fcd34d;"><?= $reviewCount ?></div>
                        <div class="rep-mini-lbl">Në Pritje / Shqyrtim (<?= $pct($reviewCount) ?>%)</div>
                    </div>
                    <div class="rep-mini-card" style="border-color:rgba(192,132,252,0.75);">
                        <div class="rep-mini-val" style="color:#e9d5ff;"><?= $catCount ?></div>
                        <div class="rep-mini-lbl">Kategori Aktive</div>
                    </div>
                </div>

                <div class="rep-split-grid">
                    <div class="rep-subpanel">
                        <h3>📁 Shpërndarja sipas Kategorive</h3>
                        <table class="data-tbl" id="reportsCategoryTable">
                            <thead>
                                <tr>
                                    <th>Kategoria</th>
                                    <th>Kodi</th>
                                    <th>Dokumente</th>
                                    <th>Pesha</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($kategorite as $k): ?>
                                    <?php
                                    $nrK = (int)($k["nr_dok"] ?? 0);
                                    $pK = $pct($nrK);
                                    ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars((string)$k["emri"]) ?></strong></td>
                                        <td><span class="pill-badge"><?= htmlspecialchars((string)$k["kodi"]) ?></span></td>
                                        <td><strong><?= $nrK ?></strong></td>
                                        <td style="min-width:115px;">
                                            <div style="font-size:0.78rem; color:#bae6fd; font-weight:700;"><?= $pK ?>%</div>
                                            <div class="rep-bar-track">
                                                <div class="rep-bar-fill" style="width:<?= min(100, $pK) ?>%;"></div>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="rep-subpanel">
                        <h3>📌 Gjendja e Dokumenteve</h3>

                        <div class="rep-status-item">
                            <div class="rep-status-top">
                                <span>✅ Të arkivuara</span>
                                <span><?= $archivedCount ?> (<?= $pct($archivedCount) ?>%)</span>
                            </div>
                            <div class="rep-bar-track">
                                <div class="rep-bar-fill" style="width:<?= min(100, $pct($archivedCount)) ?>%; background:linear-gradient(90deg,#10b981,#34d399);"></div>
                            </div>
                        </div>

                        <div class="rep-status-item">
                            <div class="rep-status-top">
                                <span>⏳ Në shqyrtim</span>
                                <span><?= $reviewCount ?> (<?= $pct($reviewCount) ?>%)</span>
                            </div>
                            <div class="rep-bar-track">
                                <div class="rep-bar-fill" style="width:<?= min(100, $pct($reviewCount)) ?>%; background:linear-gradient(90deg,#f59e0b,#fbbf24);"></div>
                            </div>
                        </div>

                        <div class="rep-status-item">
                            <div class="rep-status-top">
                                <span>📄 Të tjera / Aktive</span>
                                <span><?= $activeCount ?> (<?= $pct($activeCount) ?>%)</span>
                            </div>
                            <div class="rep-bar-track">
                                <div class="rep-bar-fill" style="width:<?= min(100, $pct($activeCount)) ?>%; background:linear-gradient(90deg,#38bdf8,#818cf8);"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>
</div>

<script>
    function tickClock() {
        const now = new Date();
        const timeEl = document.getElementById("clockTimeStr");
        const dateEl = document.getElementById("clockDateStr");
        if (timeEl) {
            timeEl.textContent = now.toLocaleTimeString("sq-AL", { hour12: false });
        }
        if (dateEl) {
            const dStr = now.toLocaleDateString("sq-AL", {
                weekday: "long",
                day: "numeric",
                month: "long",
                year: "numeric"
            });
            dateEl.textContent = dStr.charAt(0).toUpperCase() + dStr.slice(1);
        }
    }
    tickClock();
    setInterval(tickClock, 1000);

    document.addEventListener("keydown", e => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "k") {
            e.preventDefault();
            const inp = document.getElementById("topSearch");
            if (inp) {
                inp.focus();
                inp.select();
            }
        }
    });

    function filterCategoriesTable() {
        const q = (document.getElementById("catFilterInput")?.value || "").toLowerCase().trim();
        document.querySelectorAll("#categoriesDataTable tbody tr").forEach(tr => {
            const txt = (tr.innerText || "").toLowerCase();
            tr.style.display = txt.includes(q) ? "" : "none";
        });
    }

    function exportReportCsv() {
        const rows = [["Kategoria", "Kodi", "Dokumente"]];
        document.querySelectorAll("#reportsCategoryTable tbody tr").forEach(tr => {
            const cells = tr.querySelectorAll("td");
            if (cells.length >= 3) {
                const cat = (cells[0].innerText || "").trim().replace(/"/g, '""');
                const code = (cells[1].innerText || "").trim().replace(/"/g, '""');
                const count = (cells[2].innerText || "").trim().replace(/"/g, '""');
                rows.push([`"${cat}"`, `"${code}"`, `"${count}"`]);
            }
        });
        const csvContent = "\uFEFF" + rows.map(r => r.join(",")).join("\n");
        const blob = new Blob([csvContent], { type: "text/csv;charset=utf-8;" });
        const url = URL.createObjectURL(blob);
        const a = document.createElement("a");
        a.href = url;
        a.download = "raporti_arkiva_digjitale.csv";
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
    }
</script>
</body>
</html>