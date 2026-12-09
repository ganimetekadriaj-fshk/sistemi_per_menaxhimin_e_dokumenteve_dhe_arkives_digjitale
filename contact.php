<?php
// contact.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once "config.php";

$csrf = ensure_csrf_token();
$userRole = strtolower(trim((string)($_SESSION["role"] ?? $_SESSION["roli"] ?? "user")));
if ($userRole === "administrator") {
    $userRole = "admin";
}
$dashUrl = ($userRole === "admin") ? "admin_dashboard.php?page=dashboard" : "user_dashboard.php";

$status_msg = "";
$is_success = false;

$emri = (string)($_SESSION["full_name"] ?? $_SESSION["user_name"] ?? "");
$email = (string)($_SESSION["email"] ?? "");
$departamenti = (string)($_SESSION["department"] ?? $_SESSION["departamenti"] ?? "");
$mesazhi = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $rawEmri = (string)($_POST["emri"] ?? $_POST["name"] ?? "");
    $rawEmail = (string)($_POST["email"] ?? "");
    $rawDept = (string)($_POST["departamenti"] ?? $_POST["Informations"] ?? "");
    $rawMsg = (string)($_POST["mesazhi"] ?? $_POST["message"] ?? "");

    $emri = trim((string)preg_replace('/[\r\n]+/', ' ', $rawEmri));
    $email = trim((string)preg_replace('/[\r\n]+/', ' ', $rawEmail));
    $departamenti = trim((string)preg_replace('/[\r\n]+/', ' ', $rawDept));
    $mesazhi = trim($rawMsg);

    if (!verify_csrf_token($_POST["csrf_token"] ?? null)) {
        $status_msg = "Token i pavlefshëm sigurie (CSRF). Rifreskoni faqen dhe provoni përsëri.";
    } elseif ($emri === "" || $email === "" || $mesazhi === "") {
        $status_msg = "Ju lutem plotësoni emrin, emailin dhe mesazhin.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $status_msg = "Ju lutem shkruani një adresë emaili të vlefshme.";
    } else {
        try {
            $stmt = $conn->prepare(
                "INSERT INTO kerkesat_kontakt (emri, email, departamenti, mesazhi)
                 VALUES (:emri, :email, :dept, :mesazhi)"
            );
            $ok = $stmt->execute([
                ":emri" => $emri,
                ":email" => $email,
                ":dept" => $departamenti !== "" ? $departamenti : null,
                ":mesazhi" => $mesazhi,
            ]);

            if ($ok) {
                $status_msg = "Kërkesa juaj u regjistrua me sukses në sistem.";
                $is_success = true;
                $mesazhi = "";
            } else {
                $status_msg = "Ndodhi një gabim gjatë ruajtjes së kërkesës.";
            }
        } catch (Throwable $e) {
            $status_msg = "Ndodhi një gabim gjatë ruajtjes së kërkesës në bazën e të dhënave.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="sq">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DigiArchive — Kontakti</title>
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

        .cp-outer-shell {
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

        .cp-sidebar {
            padding: 16px 12px 16px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            color: #ffffff;
        }

        .cp-brand {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            margin-bottom: 16px;
        }

        .cp-brand svg {
            filter: drop-shadow(0 0 16px rgba(56, 189, 248, 0.95));
        }

        .cp-brand-title {
            font-size: 1.45rem;
            font-weight: 800;
            margin-top: 4px;
            background: linear-gradient(95deg, #ffffff 0%, #67e8f9 52%, #e9d5ff 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            filter: drop-shadow(0 0 12px rgba(56, 189, 248, 0.4));
        }

        .cp-nav {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .cp-nav a {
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

        .cp-nav a:hover {
            background: rgba(56, 189, 248, 0.18);
            color: #ffffff;
            transform: translateX(3px);
        }

        .cp-nav a.active {
            background: linear-gradient(90deg, #06b6d4 0%, #2563eb 52%, #7c3aed 100%);
            border: 1.2px solid rgba(224, 242, 254, 0.95);
            color: #ffffff;
            font-weight: 700;
            box-shadow: 0 0 24px rgba(34, 211, 238, 0.72), inset 0 0 10px rgba(255, 255, 255, 0.24);
        }

        .cp-logout {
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

        .cp-logout:hover {
            color: #fda4af;
        }

        .cp-main-panel {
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
            gap: 18px;
        }

        .cp-header {
            padding-bottom: 10px;
            border-bottom: 1px solid rgba(125, 211, 252, 0.24);
        }

        .cp-title {
            font-size: 1.6rem;
            font-weight: 900;
            background: linear-gradient(90deg, #ffffff 0%, #7dd3fc 55%, #e9d5ff 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            filter: drop-shadow(0 0 12px rgba(56, 189, 248, 0.35));
        }

        .cp-subtitle {
            font-size: 0.92rem;
            color: #cbd5e1;
            margin-top: 3px;
        }

        .cp-card {
            max-width: 720px;
            width: 100%;
            margin: 6px auto;
            border-radius: 19px;
            border: 1.5px solid rgba(125, 211, 252, 0.85);
            background:
                radial-gradient(circle at 86% 14%, rgba(168, 85, 247, 0.2), transparent 50%),
                linear-gradient(155deg, rgba(15, 33, 98, 0.92) 0%, rgba(7, 15, 52, 0.97) 100%);
            box-shadow:
                0 14px 34px rgba(2, 6, 23, 0.72),
                0 0 26px rgba(34, 211, 238, 0.3),
                inset 0 0 16px rgba(56, 189, 248, 0.14);
            padding: 24px;
        }

        .cp-card h2 {
            font-size: 1.24rem;
            font-weight: 800;
            color: #e0f2fe;
            margin-bottom: 14px;
        }

        .cp-form {
            display: flex;
            flex-direction: column;
            gap: 13px;
        }

        .cp-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        .cp-field label {
            display: block;
            font-size: 0.85rem;
            font-weight: 700;
            color: #e0f2fe;
            margin-bottom: 5px;
        }

        .cp-field input,
        .cp-field textarea {
            width: 100%;
            border-radius: 11px;
            border: 1.3px solid rgba(125, 211, 252, 0.65);
            background: rgba(5, 13, 45, 0.92);
            color: #ffffff;
            font-size: 0.92rem;
            font-family: inherit;
            padding: 10px 12px;
            outline: none;
            transition: border-color 0.16s ease, box-shadow 0.16s ease;
        }

        .cp-field input:focus,
        .cp-field textarea:focus {
            border-color: #7dd3fc;
            box-shadow: 0 0 16px rgba(34, 211, 238, 0.38);
        }

        .cp-field textarea {
            min-height: 110px;
            resize: vertical;
        }

        .cp-alert-ok {
            margin-bottom: 14px;
            background: rgba(22, 163, 74, 0.24);
            color: #dcfce7;
            border: 1px solid rgba(74, 222, 128, 0.78);
            padding: 11px 16px;
            border-radius: 11px;
            font-size: 0.92rem;
            font-weight: 600;
        }

        .cp-alert-err {
            margin-bottom: 14px;
            background: rgba(220, 38, 38, 0.24);
            color: #fee2e2;
            border: 1px solid rgba(248, 113, 113, 0.78);
            padding: 11px 16px;
            border-radius: 11px;
            font-size: 0.92rem;
            font-weight: 600;
        }

        .cp-actions {
            display: flex;
            gap: 12px;
            margin-top: 6px;
            flex-wrap: wrap;
        }

        .cp-btn-primary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 22px;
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

        .cp-btn-primary:hover {
            transform: translateY(-2px);
            filter: brightness(1.08);
        }

        .cp-btn-secondary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 20px;
            border-radius: 12px;
            border: 1.2px solid rgba(125, 211, 252, 0.76);
            background: rgba(11, 24, 78, 0.88);
            color: #f8fafc;
            font-size: 0.92rem;
            font-weight: 700;
            text-decoration: none;
            transition: all 0.16s ease;
        }

        .cp-btn-secondary:hover {
            border-color: #ffffff;
            background: rgba(29, 78, 216, 0.72);
            box-shadow: 0 0 14px rgba(56, 189, 248, 0.35);
        }

        .cp-footer {
            text-align: center;
            font-size: 0.84rem;
            color: #cbd5e1;
            padding-top: 8px;
            border-top: 1px solid rgba(125, 211, 252, 0.2);
        }

        @media (max-width: 820px) {
            .cp-outer-shell,
            .cp-row {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
<div class="cp-outer-shell">
    <aside class="cp-sidebar">
        <div>
            <div class="cp-brand">
                <svg width="56" height="40" viewBox="0 0 120 86" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M32 74H88C100.15 74 110 64.15 110 52C110 40.55 101.26 31.14 90.08 30.1C86.48 14.92 72.84 3.6 56.5 3.6C37.54 3.6 22.18 18.96 22.18 37.92C22.18 38.96 22.22 39.99 22.31 41C12.18 42.36 4.4 51.02 4.4 61.5C4.4 68.4 12.24 74 32 74Z"
                          fill="#38bdf8" fill-opacity="0.38" stroke="#7dd3fc" stroke-width="5"/>
                    <path d="M58 60V31M58 31L45 44M58 31L71 44" stroke="#ffffff" stroke-width="6.2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <div class="cp-brand-title">DigiArchive</div>
            </div>

            <nav class="cp-nav">
                <a href="<?= htmlspecialchars($dashUrl) ?>">🏠 Dashboard</a>
                <a href="documents.php"><span>📄 Dokumentet</span><span>⌄</span></a>
                <a href="katalogu.php">🗂️ Arkiva Digjitale</a>
                <?php if ($userRole === "admin"): ?>
                    <a href="admin_dashboard.php?page=categories"><span>📁 Kategoritë</span><span>›</span></a>
                    <a href="users.php">👥 Përdoruesit</a>
                    <a href="history.php">🕒 Historiku</a>
                <?php endif; ?>
                <a href="settings.php">⚙️ Cilësimet</a>
                <a href="about.php">ℹ️ Rreth Nesh</a>
                <a href="contact.php" class="active">✉️ Kontakti</a>
            </nav>
        </div>

        <a href="logout.php" class="cp-logout">↪ Dil nga llogaria</a>
    </aside>

    <main class="cp-main-panel">
        <header class="cp-header">
            <h1 class="cp-title">Kontakti dhe Mbështetja</h1>
            <p class="cp-subtitle">Dërgoni pyetje, kërkesa ose sugjerime te administratori i arkivës.</p>
        </header>

        <section class="cp-card">
            <h2>Dërgo një kërkesë</h2>

            <?php if ($status_msg !== ""): ?>
                <div class="<?= $is_success ? "cp-alert-ok" : "cp-alert-err" ?>">
                    <?= htmlspecialchars($status_msg) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="contact.php" class="cp-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">

                <div class="cp-row">
                    <div class="cp-field">
                        <label for="emri">Emri dhe Mbiemri</label>
                        <input type="text" id="emri" name="emri" value="<?= htmlspecialchars($emri) ?>" placeholder="Shkruani emrin..." required>
                    </div>
                    <div class="cp-field">
                        <label for="email">Email-i</label>
                        <input type="email" id="email" name="email" value="<?= htmlspecialchars($email) ?>" placeholder="shembull@arkiva.com" required>
                    </div>
                </div>

                <div class="cp-field">
                    <label for="departamenti">Departamenti / Njësia (opsionale)</label>
                    <input type="text" id="departamenti" name="departamenti" value="<?= htmlspecialchars($departamenti) ?>" placeholder="p.sh. Financa, Arkiv, Administratë">
                </div>

                <div class="cp-field">
                    <label for="mesazhi">Mesazhi</label>
                    <textarea id="mesazhi" name="mesazhi" placeholder="Shkruani kërkesën ose pyetjen tuaj..." required><?= htmlspecialchars($mesazhi) ?></textarea>
                </div>

                <div class="cp-actions">
                    <button type="submit" class="cp-btn-primary">Dërgo Kërkesën</button>
                    <a href="katalogu.php" class="cp-btn-secondary">Kthehu te Arkiva</a>
                </div>
            </form>
        </section>

        <footer class="cp-footer">
            <p>&copy; 2026 DigiArchive — Sistemi i Menaxhimit të Dokumenteve dhe Arkivës Digjitale</p>
        </footer>
    </main>
</div>
</body>
</html>