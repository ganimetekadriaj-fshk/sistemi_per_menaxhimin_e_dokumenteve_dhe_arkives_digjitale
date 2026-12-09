<?php
// register.php
require_once "auth_guard.php";

if (!empty($_SESSION["user_id"])) {
    $loggedRole = current_user_role();
    header("Location: " . ($loggedRole === "admin" ? "admin_dashboard.php?page=dashboard" : "user_dashboard.php"));
    exit;
}

$csrf = ensure_csrf_token();
$error = "";
$success = "";

$full_name = "";
$username = "";
$email = "";
$department = "Administratë";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token($_POST["csrf_token"] ?? null)) {
        $error = "Kërkesa nuk u validua (CSRF). Rifreskoni faqen.";
    } else {
        $full_name = trim((string)($_POST["full_name"] ?? ""));
        $username = trim((string)($_POST["username"] ?? ""));
        $email = trim((string)($_POST["email"] ?? ""));
        $department = trim((string)($_POST["department"] ?? "Administratë"));
        $password = (string)($_POST["password"] ?? "");

        if ($full_name === "" || $username === "" || $email === "" || $password === "") {
            $error = "Plotësoni të gjitha fushat e detyrueshme.";
        } elseif (!preg_match('/^[a-zA-Z0-9._]{3,30}$/', $username)) {
            $error = "Username duhet të ketë 3–30 karaktere (vetëm shkronja, numra, '.' ose '_').";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Shkruani një adresë emaili të vlefshme.";
        } elseif (strlen($password) < 6) {
            $error = "Fjalëkalimi duhet të ketë të paktën 6 karaktere.";
        } else {
            try {
                $check = $conn->prepare("SELECT id FROM users WHERE username = :username OR email = :email LIMIT 1");
                $check->execute([
                    ":username" => $username,
                    ":email" => $email,
                ]);

                if ($check->fetch()) {
                    $error = "Ky username ose email ekziston tashmë.";
                } else {
                    $cols = [];
                    foreach ($conn->query("SHOW COLUMNS FROM users")->fetchAll() as $c) {
                        $field = $c["Field"] ?? $c["field"] ?? "";
                        if ($field !== "") {
                            $cols[] = $field;
                        }
                    }

                    $nameCol = in_array("full_name", $cols, true)
                        ? "full_name"
                        : (in_array("emri_plote", $cols, true) ? "emri_plote" : null);
                    $roleCol = in_array("role", $cols, true)
                        ? "role"
                        : (in_array("roli", $cols, true) ? "roli" : null);
                    $passCol = in_array("password_hash", $cols, true)
                        ? "password_hash"
                        : (in_array("fjalekalimi", $cols, true) ? "fjalekalimi" : (in_array("password", $cols, true) ? "password" : null));

                    if ($passCol === null || !in_array("username", $cols, true) || !in_array("email", $cols, true)) {
                        $error = "Struktura e tabelës users nuk ka kolonat e nevojshme.";
                    } else {
                        $hash = password_hash($password, PASSWORD_DEFAULT);
                        $insertCols = [];
                        $insertVals = [];
                        $params = [];

                        if ($nameCol !== null) {
                            $insertCols[] = $nameCol;
                            $insertVals[] = ":fn";
                            $params[":fn"] = $full_name;
                        }

                        $insertCols[] = "username";
                        $insertVals[] = ":un";
                        $params[":un"] = $username;

                        $insertCols[] = "email";
                        $insertVals[] = ":em";
                        $params[":em"] = $email;

                        $insertCols[] = $passCol;
                        $insertVals[] = ":pw";
                        $params[":pw"] = $hash;

                        if ($roleCol !== null) {
                            $insertCols[] = $roleCol;
                            $insertVals[] = ":rl";
                            $params[":rl"] = "user";
                        }

                        if (in_array("department", $cols, true)) {
                            $insertCols[] = "department";
                            $insertVals[] = ":dp";
                            $params[":dp"] = $department !== "" ? $department : "Administratë";
                        } elseif (in_array("departamenti", $cols, true)) {
                            $insertCols[] = "departamenti";
                            $insertVals[] = ":dp";
                            $params[":dp"] = $department !== "" ? $department : "Administratë";
                        }

                        if (in_array("status", $cols, true)) {
                            $insertCols[] = "status";
                            $insertVals[] = ":st";
                            $params[":st"] = "Aktiv";
                        } elseif (in_array("statusi", $cols, true)) {
                            $insertCols[] = "statusi";
                            $insertVals[] = ":st";
                            $params[":st"] = "Aktiv";
                        }

                        $sql = "INSERT INTO users (" . implode(", ", $insertCols) . ") VALUES (" . implode(", ", $insertVals) . ")";
                        $stmt = $conn->prepare($sql);
                        $stmt->execute($params);

                        $success = "Regjistrimi u krye me sukses. Tani mund të kyçeni.";
                        $full_name = "";
                        $username = "";
                        $email = "";
                        $department = "Administratë";
                    }
                }
            } catch (Throwable $e) {
                $error = "Ndodhi një gabim gjatë regjistrimit në bazën e të dhënave.";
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
    <title>DigiArchive — Regjistrimi</title>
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
            padding: 18px 12px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 14px;
        }

        .re-card {
            width: 100%;
            max-width: 520px;
            border-radius: 22px;
            border: 1.8px solid rgba(125, 211, 252, 0.88);
            background:
                radial-gradient(circle at 22% 20%, rgba(56, 189, 248, 0.26) 0%, transparent 48%),
                radial-gradient(circle at 86% 84%, rgba(192, 132, 252, 0.36) 0%, transparent 52%),
                linear-gradient(155deg, rgba(14, 30, 92, 0.9) 0%, rgba(7, 16, 56, 0.96) 100%);
            box-shadow:
                0 24px 64px rgba(2, 6, 23, 0.92),
                0 0 34px rgba(56, 189, 248, 0.48),
                0 0 50px rgba(168, 85, 247, 0.34),
                inset 0 0 20px rgba(56, 189, 248, 0.16);
            padding: 26px 26px 24px;
        }

        .re-brand {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            margin-bottom: 18px;
        }

        .re-brand svg {
            filter: drop-shadow(0 0 16px rgba(56, 189, 248, 0.95));
        }

        .re-brand-title {
            font-size: 1.5rem;
            font-weight: 800;
            margin-top: 4px;
            color: #ffffff;
            text-shadow: 0 0 14px rgba(56, 189, 248, 0.4);
        }

        .re-brand-sub {
            font-size: 0.9rem;
            color: #cbd5e1;
            margin-top: 2px;
        }

        .re-nav-pills {
            display: flex;
            gap: 8px;
            justify-content: center;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }

        .re-nav-pills a {
            padding: 6px 12px;
            border-radius: 9px;
            border: 1px solid rgba(125, 211, 252, 0.55);
            background: rgba(8, 19, 64, 0.82);
            color: #e2e8f0;
            font-size: 0.84rem;
            font-weight: 600;
            text-decoration: none;
        }

        .re-nav-pills a.active {
            background: linear-gradient(90deg, #1d6ff2 0%, #2563eb 60%, #3b82f6 100%);
            border-color: rgba(186, 230, 253, 0.95);
            color: #ffffff;
            box-shadow: 0 0 16px rgba(56, 189, 248, 0.6);
        }

        .re-alert-ok {
            background: rgba(22, 163, 74, 0.24);
            color: #dcfce7;
            border: 1px solid rgba(74, 222, 128, 0.78);
            padding: 10px 14px;
            border-radius: 11px;
            font-size: 0.88rem;
            font-weight: 600;
            margin-bottom: 14px;
        }

        .re-alert-ok a {
            color: #ffffff;
            text-decoration: underline;
            font-weight: 800;
        }

        .re-alert-err {
            background: rgba(220, 38, 38, 0.24);
            color: #fee2e2;
            border: 1px solid rgba(248, 113, 113, 0.78);
            padding: 10px 14px;
            border-radius: 11px;
            font-size: 0.88rem;
            font-weight: 600;
            margin-bottom: 14px;
        }

        .re-form {
            display: grid;
            gap: 12px;
        }

        .re-field label {
            display: block;
            font-size: 0.88rem;
            font-weight: 600;
            color: #e2e8f0;
            margin-bottom: 5px;
        }

        .re-field input {
            width: 100%;
            border-radius: 11px;
            border: 1.2px solid rgba(125, 211, 252, 0.65);
            background: rgba(5, 13, 45, 0.9);
            color: #ffffff;
            font-size: 0.92rem;
            padding: 10px 13px;
            outline: none;
        }

        .re-field input:focus {
            border-color: #38bdf8;
            box-shadow: 0 0 14px rgba(56, 189, 248, 0.35);
        }

        .re-submit {
            margin-top: 6px;
            width: 100%;
            padding: 11px 16px;
            border-radius: 12px;
            border: 1.3px solid rgba(186, 230, 253, 0.95);
            background: linear-gradient(90deg, #1d6ff2 0%, #3b5bfd 55%, #7e22ce 100%);
            color: #ffffff;
            font-size: 0.96rem;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 0 22px rgba(56, 189, 248, 0.62), 0 6px 18px rgba(15, 23, 42, 0.5);
            transition: transform 0.15s ease, filter 0.15s ease;
        }

        .re-submit:hover {
            filter: brightness(1.08);
            transform: translateY(-1px);
        }

        .re-foot-link {
            margin-top: 16px;
            text-align: center;
            font-size: 0.9rem;
            color: #cbd5e1;
        }

        .re-foot-link a {
            color: #7dd3fc;
            font-weight: 700;
            text-decoration: none;
        }

        .re-copy {
            font-size: 0.82rem;
            color: #cbd5e1;
            text-align: center;
        }
    </style>
</head>
<body>
<div class="re-card">
    <div class="re-brand">
        <svg width="56" height="40" viewBox="0 0 120 86" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M32 74H88C100.15 74 110 64.15 110 52C110 40.55 101.26 31.14 90.08 30.1C86.48 14.92 72.84 3.6 56.5 3.6C37.54 3.6 22.18 18.96 22.18 37.92C22.18 38.96 22.22 39.99 22.31 41C12.18 42.36 4.4 51.02 4.4 61.5C4.4 68.4 12.24 74 32 74Z"
                  fill="#38bdf8" fill-opacity="0.38" stroke="#7dd3fc" stroke-width="5"/>
            <path d="M58 60V31M58 31L45 44M58 31L71 44" stroke="#ffffff" stroke-width="6.2" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <div class="re-brand-title">DigiArchive</div>
        <div class="re-brand-sub">Krijim llogarie të re përdoruesi</div>
    </div>

    <div class="re-nav-pills">
        <a href="index.html">Ballina</a>
        <a href="katalogu.php">Arkivi Publik</a>
        <a href="login.php">Kyçu</a>
        <a href="register.php" class="active">Regjistrohu</a>
    </div>

    <?php if ($error !== ""): ?>
        <div class="re-alert-err"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if ($success !== ""): ?>
        <div class="re-alert-ok"><?= htmlspecialchars($success) ?> <a href="login.php">Kyçu këtu</a></div>
    <?php endif; ?>

    <form method="POST" action="register.php" class="re-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">

        <div class="re-field">
            <label for="full_name">Emri dhe Mbiemri:*</label>
            <input type="text" id="full_name" name="full_name" value="<?= htmlspecialchars($full_name) ?>" required>
        </div>

        <div class="re-field">
            <label for="username">Username:*</label>
            <input type="text" id="username" name="username" value="<?= htmlspecialchars($username) ?>" required>
        </div>

        <div class="re-field">
            <label for="email">Email:*</label>
            <input type="email" id="email" name="email" value="<?= htmlspecialchars($email) ?>" required>
        </div>

        <div class="re-field">
            <label for="department">Departamenti:</label>
            <input type="text" id="department" name="department" value="<?= htmlspecialchars($department) ?>" placeholder="p.sh. Arkiv, Juridik, Financa">
        </div>

        <div class="re-field">
            <label for="password">Fjalëkalimi (min. 6 karaktere):*</label>
            <input type="password" id="password" name="password" required>
        </div>

        <button type="submit" class="re-submit">Krijo Llogarinë</button>
    </form>

    <p class="re-foot-link">
        Keni llogari? <a href="login.php">Kyçuni këtu</a>
    </p>
</div>

<footer class="re-copy">
    <p>&copy; 2026 DigiArchive — Sistemi i Menaxhimit të Dokumenteve dhe Arkivës Digjitale</p>
</footer>
</body>
</html>