<?php
// about.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once "config.php";

$userRole = strtolower(trim((string)($_SESSION["role"] ?? $_SESSION["roli"] ?? "user")));
if ($userRole === "administrator") {
    $userRole = "admin";
}
$dashUrl = ($userRole === "admin") ? "admin_dashboard.php?page=dashboard" : "user_dashboard.php";
?>
<!DOCTYPE html>
<html lang="sq">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DigiArchive — Rreth Nesh</title>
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

        .ab-outer-shell {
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

        .ab-sidebar {
            padding: 16px 12px 16px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            color: #ffffff;
        }

        .ab-brand {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            margin-bottom: 16px;
        }

        .ab-brand svg {
            filter: drop-shadow(0 0 16px rgba(56, 189, 248, 0.95));
        }

        .ab-brand-title {
            font-size: 1.45rem;
            font-weight: 800;
            margin-top: 4px;
            background: linear-gradient(95deg, #ffffff 0%, #67e8f9 52%, #e9d5ff 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            filter: drop-shadow(0 0 12px rgba(56, 189, 248, 0.4));
        }

        .ab-nav {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .ab-nav a {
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

        .ab-nav a:hover {
            background: rgba(56, 189, 248, 0.18);
            color: #ffffff;
            transform: translateX(3px);
        }

        .ab-nav a.active {
            background: linear-gradient(90deg, #06b6d4 0%, #2563eb 52%, #7c3aed 100%);
            border: 1.2px solid rgba(224, 242, 254, 0.95);
            color: #ffffff;
            font-weight: 700;
            box-shadow: 0 0 24px rgba(34, 211, 238, 0.72), inset 0 0 10px rgba(255, 255, 255, 0.24);
        }

        .ab-logout {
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

        .ab-logout:hover {
            color: #fda4af;
        }

        .ab-main-panel {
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
            padding: 22px 26px 24px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 20px;
        }

        .ab-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            padding-bottom: 12px;
            border-bottom: 1px solid rgba(125, 211, 252, 0.24);
        }

        .ab-title {
            font-size: 1.6rem;
            font-weight: 900;
            background: linear-gradient(90deg, #ffffff 0%, #7dd3fc 55%, #e9d5ff 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            filter: drop-shadow(0 0 12px rgba(56, 189, 248, 0.35));
        }

        .ab-subtitle {
            font-size: 0.92rem;
            color: #cbd5e1;
            margin-top: 3px;
        }

        .ab-badges-row {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .ab-tech-pill {
            font-size: 0.74rem;
            font-weight: 800;
            letter-spacing: 0.4px;
            padding: 4px 10px;
            border-radius: 999px;
            color: #e0f2fe;
            background: rgba(15, 29, 86, 0.85);
            border: 1px solid rgba(125, 211, 252, 0.68);
            box-shadow: 0 0 12px rgba(56, 189, 248, 0.22);
        }

        .ab-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(265px, 1fr));
            gap: 18px;
        }

        .ab-card {
            position: relative;
            border-radius: 19px;
            border: 1.5px solid rgba(125, 211, 252, 0.82);
            background:
                radial-gradient(circle at 85% 15%, rgba(56, 189, 248, 0.2), transparent 52%),
                linear-gradient(155deg, rgba(15, 33, 98, 0.92) 0%, rgba(7, 15, 52, 0.97) 100%);
            box-shadow:
                0 14px 32px rgba(2, 6, 23, 0.72),
                0 0 26px rgba(56, 189, 248, 0.28),
                inset 0 0 16px rgba(56, 189, 248, 0.14);
            padding: 20px 22px;
            display: flex;
            flex-direction: column;
            gap: 12px;
            transition: transform 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease;
        }

        .ab-card:hover {
            transform: translateY(-4px);
            border-color: #ffffff;
            box-shadow:
                0 20px 38px rgba(2, 6, 23, 0.84),
                0 0 34px rgba(34, 211, 238, 0.48),
                inset 0 0 20px rgba(56, 189, 248, 0.22);
        }

        .ab-card.tone-cyan {
            background:
                radial-gradient(circle at 85% 15%, rgba(34, 211, 238, 0.22), transparent 52%),
                linear-gradient(155deg, rgba(12, 36, 98, 0.92) 0%, rgba(7, 16, 52, 0.97) 100%);
            border-color: rgba(34, 211, 238, 0.88);
        }

        .ab-card.tone-purple {
            background:
                radial-gradient(circle at 85% 15%, rgba(192, 132, 252, 0.22), transparent 52%),
                linear-gradient(155deg, rgba(25, 22, 92, 0.92) 0%, rgba(8, 14, 48, 0.97) 100%);
            border-color: rgba(192, 132, 252, 0.9);
        }

        .ab-card-head {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .ab-card-icon {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            display: grid;
            place-items: center;
            font-size: 1rem;
            background: rgba(30, 58, 138, 0.65);
            border: 1px solid rgba(125, 211, 252, 0.72);
            box-shadow: 0 0 14px rgba(56, 189, 248, 0.3);
        }

        .ab-card h2 {
            font-size: 1.14rem;
            font-weight: 800;
            color: #e0f2fe;
        }

        .ab-card p, .ab-card li {
            font-size: 0.9rem;
            color: #e2e8f0;
            line-height: 1.55;
        }

        .ab-card ul {
            list-style: none;
            padding-left: 0;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .ab-card li {
            display: flex;
            align-items: flex-start;
            gap: 8px;
        }

        .ab-bullet {
            color: #67e8f9;
            font-weight: 900;
            line-height: 1.45;
        }

        .ab-card code {
            padding: 2px 6px;
            border-radius: 6px;
            background: rgba(15, 23, 42, 0.75);
            border: 1px solid rgba(125, 211, 252, 0.45);
            color: #a5f3fc;
            font-size: 0.84rem;
        }

        .ab-footer {
            text-align: center;
            font-size: 0.84rem;
            color: #cbd5e1;
            padding-top: 10px;
            border-top: 1px solid rgba(125, 211, 252, 0.2);
        }

        @media (max-width: 820px) {
            .ab-outer-shell {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
<div class="ab-outer-shell">
    <aside class="ab-sidebar">
        <div>
            <div class="ab-brand">
                <svg width="56" height="40" viewBox="0 0 120 86" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M32 74H88C100.15 74 110 64.15 110 52C110 40.55 101.26 31.14 90.08 30.1C86.48 14.92 72.84 3.6 56.5 3.6C37.54 3.6 22.18 18.96 22.18 37.92C22.18 38.96 22.22 39.99 22.31 41C12.18 42.36 4.4 51.02 4.4 61.5C4.4 68.4 12.24 74 32 74Z"
                          fill="#38bdf8" fill-opacity="0.38" stroke="#7dd3fc" stroke-width="5"/>
                    <path d="M58 60V31M58 31L45 44M58 31L71 44" stroke="#ffffff" stroke-width="6.2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <div class="ab-brand-title">DigiArchive</div>
            </div>

            <nav class="ab-nav">
                <a href="<?= htmlspecialchars($dashUrl) ?>">🏠 Dashboard</a>
                <a href="documents.php"><span>📄 Dokumentet</span><span>⌄</span></a>
                <a href="archive.php">🗂️ Arkiva Digjitale</a>
                <?php if ($userRole === "admin"): ?>
                    <a href="admin_dashboard.php?page=categories"><span>📁 Kategoritë</span><span>›</span></a>
                    <a href="users.php">👥 Përdoruesit</a>
                    <a href="history.php">🕒 Historiku</a>
                <?php endif; ?>
                <a href="settings.php">⚙️ Cilësimet</a>
                <a href="about.php" class="active">ℹ️ Rreth Nesh</a>
                <a href="contact.php">✉️ Kontakti</a>
            </nav>
        </div>

        <a href="logout.php" class="ab-logout">↪ Dil nga llogaria</a>
    </aside>

    <main class="ab-main-panel">
        <header class="ab-header">
            <div>
                <h1 class="ab-title">Rreth DigiArchive</h1>
                <p class="ab-subtitle">Sistemi për Menaxhimin e Dokumenteve dhe Arkivës Digjitale (DMS).</p>
            </div>
            <div class="ab-badges-row">
                <span class="ab-tech-pill">PHP PDO</span>
                <span class="ab-tech-pill">MySQL</span>
                <span class="ab-tech-pill">CSRF &amp; Role Auth</span>
            </div>
        </header>

        <div class="ab-grid">
            <section class="ab-card tone-cyan">
                <div class="ab-card-head">
                    <span class="ab-card-icon">🗂️</span>
                    <h2>Çfarë është DigiArchive?</h2>
                </div>
                <p>
                    DigiArchive është një platformë web e centralizuar e projektuar për digjitalizimin, protokollarea,
                    kategorizimin dhe arkivimin e sigurt të dokumenteve zyrtare si kontrata, fatura, vendime dhe raporte.
                </p>
            </section>

            <section class="ab-card">
                <div class="ab-card-head">
                    <span class="ab-card-icon">⚡</span>
                    <h2>Funksionalitetet Kryesore</h2>
                </div>
                <ul>
                    <li><span class="ab-bullet">✦</span><span>Regjistrimi i dokumenteve me numër unik protokolli dhe versionim.</span></li>
                    <li><span class="ab-bullet">✦</span><span>Ngarkimi i skanimeve dhe dokumenteve digjitale në arkiv.</span></li>
                    <li><span class="ab-bullet">✦</span><span>Kërkimi i shpejtë dhe filtrimi sipas kategorisë dhe statusit.</span></li>
                    <li><span class="ab-bullet">✦</span><span>Kontroll i qasjes sipas roleve (Administrator dhe Përdorues).</span></li>
                </ul>
            </section>

            <section class="ab-card tone-purple">
                <div class="ab-card-head">
                    <span class="ab-card-icon">🛡️</span>
                    <h2>Arkitektura &amp; Siguria</h2>
                </div>
                <p>
                    Sistemi është ndërtuar me PHP (PDO) dhe MySQL (<code>arkiva_digjitale_db</code>), duke zbatuar
                    mbrojtje të sesioneve, validim të hyrjeve, mbrojtje CSRF dhe pyetje të parametrizuara kundër SQL Injection.
                </p>
            </section>
        </div>

        <footer class="ab-footer">
            <p>&copy; 2026 DigiArchive — Universiteti “Ukshin Hoti” Prizren • Fakulteti i Shkencave Kompjuterike</p>
        </footer>
    </main>
</div>
</body>
</html>