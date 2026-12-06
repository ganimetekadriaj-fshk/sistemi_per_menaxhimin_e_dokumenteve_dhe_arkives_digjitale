<?php
// upload_document.php
require_once "auth_guard.php";
require_login();

$csrf = ensure_csrf_token();
$userId = (int)($_SESSION["user_id"] ?? 0);
$userName = (string)($_SESSION["full_name"] ?? $_SESSION["user_name"] ?? "Përdorues");
$userRole = current_user_role();
$dashUrl = ($userRole === "admin") ? "admin_dashboard.php?page=dashboard" : "user_dashboard.php";

$userInitials = "";
$nameParts = preg_split('/\s+/', trim($userName)) ?: [];
foreach (array_slice($nameParts, 0, 2) as $part) {
    if ($part !== "") {
        $userInitials .= strtoupper(substr($part, 0, 1));
    }
}
if ($userInitials === "") {
    $userInitials = "DA";
}

$msg = "";
$err = "";

$kategorite = [];
try {
    $kategorite = $conn->query(
        "SELECT id, emri, kodi FROM kategorite ORDER BY emri ASC"
    )->fetchAll();
} catch (Throwable $e) {
    $err = "Nuk u arrit të ngarkohen kategoritë nga databaza.";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token($_POST["csrf_token"] ?? null)) {
        $err = "Token i pavlefshëm sigurie (CSRF). Rifreskoni faqen.";
    } else {
        $titulli = trim((string)($_POST["titulli"] ?? ""));
        $kategoriaId = (int)($_POST["kategoria_id"] ?? 0);
        $pershkrimi = trim((string)($_POST["pershkrimi"] ?? ""));
        $permbajtja = trim((string)($_POST["permbajtja"] ?? ""));

        $pershkrimiFinal = $pershkrimi;
        if ($permbajtja !== "") {
            $pershkrimiFinal = ($pershkrimiFinal !== "" ? $pershkrimiFinal . "\n\n" : "") . "Përmbajtja: " . $permbajtja;
        }

        if (!isset($_FILES["doc_file"]) || ($_FILES["doc_file"]["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $err = "Ju lutem zgjidhni ose tërhiqni një skedar për ngarkim.";
        } elseif (($_FILES["doc_file"]["error"] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $err = "Ndodhi një gabim gjatë ngarkimit të skedarit.";
        } elseif ((int)($_FILES["doc_file"]["size"] ?? 0) <= 0) {
            $err = "Skedari i zgjedhur është bosh.";
        } elseif ((int)($_FILES["doc_file"]["size"] ?? 0) > 50 * 1024 * 1024) {
            $err = "Madhësia maksimale e lejuar është 50MB.";
        } else {
            $origName = (string)($_FILES["doc_file"]["name"] ?? "");
            $tmpName = (string)($_FILES["doc_file"]["tmp_name"] ?? "");
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

            $allowedMimeByExt = [
                "pdf"  => ["application/pdf"],
                "doc"  => ["application/msword"],
                "docx" => ["application/vnd.openxmlformats-officedocument.wordprocessingml.document", "application/zip"],
                "xlsx" => ["application/vnd.openxmlformats-officedocument.spreadsheetml.sheet", "application/zip"],
                "jpg"  => ["image/jpeg"],
                "jpeg" => ["image/jpeg"],
                "png"  => ["image/png"],
            ];

            $mimeOk = true;
            if (is_file($tmpName) && function_exists("finfo_open")) {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                if ($finfo) {
                    $detectedMime = (string)finfo_file($finfo, $tmpName);
                    finfo_close($finfo);
                    if ($detectedMime !== "" && isset($allowedMimeByExt[$ext])) {
                        $mimeOk = in_array($detectedMime, $allowedMimeByExt[$ext], true);
                    }
                }
            }

            if (!array_key_exists($ext, $allowedMimeByExt) || !$mimeOk) {
                $err = "Formate të lejuara: PDF, DOC, DOCX, XLSX, JPG, PNG.";
            } elseif ($titulli === "" || $kategoriaId <= 0) {
                $err = "Ju lutem plotësoni emrin e dokumentit dhe zgjidhni kategorinë.";
            } else {
                $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . "uploads";
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0775, true);
                }
                $htaccessFile = $uploadDir . DIRECTORY_SEPARATOR . ".htaccess";
                if (!is_file($htaccessFile)) {
                    @file_put_contents($htaccessFile, "Options -ExecCGI\nAddHandler cgi-script .php .php3 .php4 .php5 .phtml .pl .py .jsp .asp .sh .cgi\n");
                }

                $safeName = "doc_" . date("Ymd_His") . "_" . bin2hex(random_bytes(4)) . "." . $ext;
                $targetFull = $uploadDir . DIRECTORY_SEPARATOR . $safeName;

                if (!is_uploaded_file($tmpName) || !move_uploaded_file($tmpName, $targetFull)) {
                    $err = "Nuk u arrit të ruhet skedari në dosjen uploads/.";
                } else {
                    $fotoPath = "uploads/" . $safeName;
                    $nrProt = "DOK-" . date("Y") . "-" . random_int(1000, 9999);

                    $chk = $conn->prepare("SELECT id FROM dokumentet WHERE numri_protokollit = :nr LIMIT 1");
                    $chk->execute([":nr" => $nrProt]);
                    if ($chk->fetch()) {
                        $nrProt .= "-" . random_int(10, 99);
                    }

                    $ins = $conn->prepare(
                        "INSERT INTO dokumentet (titulli, numri_protokollit, kategoria_id, owner_id, statusi, versioni, pershkrimi, foto_path)
                         VALUES (:tit, :nr, :kat, :own, 'Aktiv', 'v1.0', :persh, :fp)"
                    );
                    $ins->execute([
                        ":tit" => $titulli,
                        ":nr" => $nrProt,
                        ":kat" => $kategoriaId,
                        ":own" => $userId,
                        ":persh" => $pershkrimiFinal !== "" ? $pershkrimiFinal : null,
                        ":fp" => $fotoPath,
                    ]);

                    try {
                        $hist = $conn->prepare(
                            "INSERT INTO historiku (user_id, veprimi, detajet)
                             VALUES (:uid, 'Ngarkim dokumenti', :det)"
                        );
                        $hist->execute([
                            ":uid" => $userId,
                            ":det" => "Ngarkoi dokumentin '{$titulli}' ({$nrProt})",
                        ]);
                    } catch (Throwable $e) {
                        // Injorohet nëse struktura e tabelës historiku është e ndryshme
                    }

                    $msg = "Dokumenti '{$titulli}' ({$nrProt}) u ngarkua me sukses.";
                }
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
    <title>DigiArchive — Ngarko Dokument</title>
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
                radial-gradient(ellipse 55% 48% at 66% 24%, rgba(56, 189, 248, 0.62) 0%, rgba(37, 99, 235, 0.25) 50%, transparent 76%),
                radial-gradient(ellipse 52% 56% at 92% 30%, rgba(192, 132, 252, 0.62) 0%, rgba(126, 34, 206, 0.25) 54%, transparent 80%),
                radial-gradient(ellipse 64% 48% at 52% 90%, rgba(99, 102, 241, 0.48) 0%, transparent 74%),
                linear-gradient(125deg, #020412 0%, #060f3a 42%, #130c4d 74%, #240b5b 100%);
            background-attachment: fixed;
        }

        a {
            color: #7dd3fc;
            text-decoration: none;
        }

        .app-shell {
            display: grid;
            grid-template-columns: 224px 1fr;
            min-height: 100vh;
        }

        .side-nav {
            background:
                radial-gradient(circle at 28% 12%, rgba(56, 189, 248, 0.36), transparent 46%),
                radial-gradient(circle at 80% 88%, rgba(168, 85, 247, 0.32), transparent 48%),
                linear-gradient(180deg, #03071d 0%, #081345 50%, #170c4a 100%);
            border-right: 1px solid rgba(125, 211, 252, 0.32);
            padding: 18px 12px 16px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: sticky;
            top: 0;
            height: 100vh;
        }

        .side-logo {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            padding-bottom: 16px;
            margin-bottom: 12px;
            border-bottom: 1px solid rgba(125, 211, 252, 0.22);
        }

        .side-logo svg {
            filter: drop-shadow(0 0 16px rgba(56, 189, 248, 0.9)) drop-shadow(0 0 28px rgba(168, 85, 247, 0.55));
        }

        .side-logo-title {
            font-size: 1.44rem;
            font-weight: 800;
            letter-spacing: 0.65px;
            margin-top: 6px;
            background: linear-gradient(95deg, #ffffff 0%, #7dd3fc 48%, #e9d5ff 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            filter: drop-shadow(0 0 12px rgba(56, 189, 248, 0.45));
        }

        .nav-list {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .nav-btn {
            width: 100%;
            border: 1px solid transparent;
            background: transparent;
            color: #e0f2fe;
            padding: 10px 13px;
            border-radius: 11px;
            font-size: 0.95rem;
            font-weight: 600;
            letter-spacing: 0.35px;
            text-shadow: 0 0 8px rgba(125, 211, 252, 0.16);
            display: flex;
            align-items: center;
            justify-content: space-between;
            cursor: pointer;
            text-align: left;
            transition: all 0.2s ease;
        }

        .nav-btn:hover {
            background: rgba(56, 189, 248, 0.16);
            border-color: rgba(125, 211, 252, 0.34);
            color: #ffffff;
            font-weight: 700;
            letter-spacing: 0.45px;
            transform: translateX(4px);
            text-shadow: 0 0 14px rgba(125, 211, 252, 0.72), 0 0 22px rgba(192, 132, 252, 0.35);
        }

        .nav-btn.active {
            background: linear-gradient(90deg, rgba(29, 78, 216, 0.96) 0%, rgba(56, 189, 248, 0.72) 100%);
            border-color: rgba(224, 242, 254, 0.92);
            color: #ffffff;
            font-weight: 700;
            letter-spacing: 0.45px;
            text-shadow: 0 0 14px rgba(255, 255, 255, 0.65), 0 0 22px rgba(56, 189, 248, 0.6);
            box-shadow: 0 0 22px rgba(56, 189, 248, 0.65), inset 0 0 12px rgba(255, 255, 255, 0.24);
        }

        .nav-btn-left {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .logout-link {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 14px 12px 4px;
            border-radius: 10px;
            color: #f8fafc;
            font-size: 0.94rem;
            font-weight: 700;
            letter-spacing: 0.35px;
            text-shadow: 0 0 10px rgba(125, 211, 252, 0.2);
            border-top: 1px solid rgba(125, 211, 252, 0.24);
            transition: all 0.18s ease;
        }

        .logout-link:hover {
            color: #fda4af;
            transform: translateX(3px);
            text-shadow: 0 0 14px rgba(251, 113, 133, 0.65);
        }

        .main-area {
            padding: 16px 22px 24px;
            display: grid;
            grid-template-columns: 1fr 248px;
            gap: 18px;
            align-items: stretch;
        }

        .upload-card {
            position: relative;
            background:
                radial-gradient(circle at 88% 12%, rgba(192, 132, 252, 0.18), transparent 45%),
                radial-gradient(circle at 18% 85%, rgba(56, 189, 248, 0.18), transparent 50%),
                linear-gradient(155deg, rgba(13, 28, 88, 0.88) 0%, rgba(7, 15, 52, 0.95) 100%);
            border: 1.5px solid rgba(125, 211, 252, 0.78);
            border-radius: 20px;
            padding: 20px 24px 24px;
            box-shadow:
                0 20px 50px rgba(2, 6, 23, 0.78),
                0 0 30px rgba(56, 189, 248, 0.28),
                inset 0 0 22px rgba(56, 189, 248, 0.16);
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .card-header-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 6px;
            border-bottom: 1px solid rgba(125, 211, 252, 0.18);
        }

        .card-title-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .title-icon-glow {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            background: linear-gradient(135deg, rgba(56, 189, 248, 0.28), rgba(168, 85, 247, 0.28));
            border: 1px solid rgba(186, 230, 253, 0.65);
            display: grid;
            place-items: center;
            font-size: 1.1rem;
            box-shadow: 0 0 16px rgba(56, 189, 248, 0.45);
        }

        .card-title-group h1 {
            font-size: 1.38rem;
            font-weight: 800;
            letter-spacing: 0.2px;
            background: linear-gradient(90deg, #ffffff 0%, #e0f2fe 65%, #e9d5ff 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .back-list-link {
            font-size: 0.84rem;
            font-weight: 700;
            color: #bae6fd;
            padding: 5px 11px;
            border-radius: 999px;
            border: 1px solid rgba(125, 211, 252, 0.35);
            background: rgba(15, 29, 86, 0.65);
            transition: all 0.16s ease;
        }

        .back-list-link:hover {
            color: #ffffff;
            border-color: #7dd3fc;
            background: rgba(37, 99, 235, 0.45);
            box-shadow: 0 0 14px rgba(56, 189, 248, 0.4);
        }

        .dropzone-box {
            border: 2px dashed rgba(125, 211, 252, 0.82);
            background:
                radial-gradient(circle at 50% 35%, rgba(56, 189, 248, 0.28) 0%, rgba(168, 85, 247, 0.08) 45%, transparent 72%),
                rgba(8, 19, 64, 0.78);
            border-radius: 16px;
            padding: 24px 18px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s ease;
            box-shadow: inset 0 0 22px rgba(56, 189, 248, 0.14);
        }

        .dropzone-box:hover,
        .dropzone-box.dragover {
            border-color: #ffffff;
            transform: translateY(-2px);
            background:
                radial-gradient(circle at 50% 35%, rgba(56, 189, 248, 0.42) 0%, rgba(192, 132, 252, 0.14) 50%, transparent 76%),
                rgba(14, 31, 94, 0.9);
            box-shadow: 0 0 28px rgba(56, 189, 248, 0.42), inset 0 0 24px rgba(186, 230, 253, 0.22);
        }

        .cloud-upload-badge {
            width: 52px;
            height: 42px;
            margin: 0 auto 10px;
            border-radius: 13px;
            background: linear-gradient(135deg, #1d4ed8 0%, #38bdf8 60%, #a855f7 100%);
            border: 1.4px solid rgba(224, 242, 254, 0.9);
            display: grid;
            place-items: center;
            color: #ffffff;
            font-size: 1.25rem;
            font-weight: 800;
            box-shadow: 0 0 22px rgba(56, 189, 248, 0.75);
        }

        .dz-main-text {
            font-size: 1rem;
            font-weight: 800;
            color: #ffffff;
            text-shadow: 0 0 12px rgba(125, 211, 252, 0.35);
        }

        .dz-sub-text {
            font-size: 0.84rem;
            color: #e2e8f0;
            margin-top: 2px;
        }

        .dz-formats {
            font-size: 0.74rem;
            color: #bae6fd;
            margin-top: 7px;
            font-weight: 500;
        }

        .picked-file-label {
            margin-top: 9px;
            font-size: 0.84rem;
            font-weight: 700;
            color: #6ee7b7;
        }

        .form-two-col {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            align-items: start;
        }

        .field-col {
            display: flex;
            flex-direction: column;
            gap: 11px;
        }

        .field-group {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .field-label {
            font-size: 0.83rem;
            font-weight: 700;
            color: #e0f2fe;
            letter-spacing: 0.15px;
        }

        .field-input,
        .field-select,
        .field-textarea {
            width: 100%;
            border-radius: 11px;
            border: 1.2px solid rgba(125, 211, 252, 0.5);
            background: rgba(6, 14, 46, 0.9);
            color: #ffffff;
            font-size: 0.87rem;
            font-family: inherit;
            outline: none;
            transition: border-color 0.16s ease, box-shadow 0.16s ease, background 0.16s ease;
        }

        .field-input,
        .field-select {
            height: 40px;
            padding: 0 13px;
        }

        .field-textarea {
            height: 82px;
            padding: 10px 13px;
            resize: none;
        }

        .field-input:focus,
        .field-select:focus,
        .field-textarea:focus {
            border-color: #bae6fd;
            background: rgba(10, 22, 68, 0.96);
            box-shadow: 0 0 18px rgba(56, 189, 248, 0.36);
        }

        .field-input::placeholder,
        .field-textarea::placeholder {
            color: #94a3b8;
        }

        .btn-upload-submit {
            width: 100%;
            height: 42px;
            border-radius: 11px;
            border: 1.3px solid rgba(224, 242, 254, 0.92);
            background: linear-gradient(90deg, #1668f0 0%, #3b5bfd 50%, #7c3aed 100%);
            color: #ffffff;
            font-size: 0.92rem;
            font-weight: 800;
            letter-spacing: 0.25px;
            cursor: pointer;
            box-shadow: 0 10px 26px rgba(59, 130, 246, 0.6), 0 0 22px rgba(124, 58, 237, 0.45);
            transition: filter 0.16s ease, transform 0.16s ease, box-shadow 0.16s ease;
        }

        .btn-upload-submit:hover {
            filter: brightness(1.1);
            transform: translateY(-1px);
            box-shadow: 0 12px 30px rgba(56, 189, 248, 0.7), 0 0 26px rgba(168, 85, 247, 0.55);
        }

        .right-info-col {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 14px;
        }

        .benefits-box {
            background:
                radial-gradient(circle at 80% 20%, rgba(192, 132, 252, 0.18), transparent 55%),
                linear-gradient(155deg, rgba(13, 27, 84, 0.88) 0%, rgba(7, 15, 50, 0.95) 100%);
            border: 1.5px solid rgba(125, 211, 252, 0.75);
            border-radius: 17px;
            padding: 16px 15px;
            display: flex;
            flex-direction: column;
            gap: 13px;
            box-shadow: 0 16px 38px rgba(2, 6, 23, 0.72), 0 0 22px rgba(56, 189, 248, 0.25);
        }

        .benefit-item {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 0.87rem;
            font-weight: 700;
            color: #f8fafc;
        }

        .check-circle {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            background: rgba(16, 185, 129, 0.25);
            border: 1.5px solid #34d399;
            color: #6ee7b7;
            display: grid;
            place-items: center;
            font-size: 0.78rem;
            font-weight: 800;
            flex-shrink: 0;
            box-shadow: 0 0 12px rgba(52, 211, 153, 0.45);
        }

        .right-3d-art {
            background:
                radial-gradient(circle at 55% 60%, rgba(56, 189, 248, 0.42) 0%, rgba(168, 85, 247, 0.16) 45%, transparent 72%),
                linear-gradient(160deg, rgba(12, 25, 78, 0.82) 0%, rgba(6, 13, 44, 0.94) 100%);
            border: 1.5px solid rgba(125, 211, 252, 0.68);
            border-radius: 17px;
            padding: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 16px 38px rgba(2, 6, 23, 0.74), 0 0 22px rgba(56, 189, 248, 0.24);
        }

        .right-3d-art svg {
            width: 100%;
            max-height: 190px;
            filter: drop-shadow(0 0 22px rgba(56, 189, 248, 0.68));
        }

        .alert-ok {
            background: rgba(16, 185, 129, 0.2);
            border: 1px solid rgba(52, 211, 153, 0.65);
            color: #a7f3d0;
            padding: 10px 14px;
            border-radius: 11px;
            font-size: 0.85rem;
            font-weight: 600;
        }

        .alert-err {
            background: rgba(239, 68, 68, 0.2);
            border: 1px solid rgba(248, 113, 113, 0.65);
            color: #fecaca;
            padding: 10px 14px;
            border-radius: 11px;
            font-size: 0.85rem;
            font-weight: 600;
        }

        @media (max-width: 1040px) {
            .main-area {
                grid-template-columns: 1fr;
            }
            .form-two-col {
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
    </style>
</head>
<body>
<div class="app-shell">
    <aside class="side-nav">
        <div>
            <div class="side-logo">
                <svg width="58" height="44" viewBox="0 0 120 86" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <defs>
                        <linearGradient id="upSideCloud" x1="6" y1="6" x2="114" y2="78" gradientUnits="userSpaceOnUse">
                            <stop offset="0%" stop-color="#e0f2fe"/>
                            <stop offset="50%" stop-color="#38bdf8"/>
                            <stop offset="100%" stop-color="#a855f7"/>
                        </linearGradient>
                    </defs>
                    <path d="M32 74H88C100.15 74 110 64.15 110 52C110 40.55 101.26 31.14 90.08 30.1C86.48 14.92 72.84 3.6 56.5 3.6C37.54 3.6 22.18 18.96 22.18 37.92C22.18 38.96 22.22 39.99 22.31 41C12.18 42.36 4.4 51.02 4.4 61.5C4.4 68.4 12.24 74 32 74Z"
                          fill="#38bdf8" fill-opacity="0.35" stroke="url(#upSideCloud)" stroke-width="4.8"/>
                    <path d="M58 60V31M58 31L45 44M58 31L71 44" stroke="#ffffff" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <div class="side-logo-title">DigiArchive</div>
            </div>

            <nav class="nav-list">
                <a href="<?= htmlspecialchars($dashUrl) ?>" class="nav-btn">
                    <span class="nav-btn-left">🏠 Dashboard</span>
                </a>
                <a href="documents.php" class="nav-btn active">
                    <span class="nav-btn-left">📄 Dokumentet</span>
                    <span>⌄</span>
                </a>
                <a href="archive.php" class="nav-btn">
                    <span class="nav-btn-left">🗂️ Arkiva Digjitale</span>
                </a>
                <?php if ($userRole === "admin"): ?>
                    <a href="admin_dashboard.php?page=categories" class="nav-btn">
                        <span class="nav-btn-left">📁 Kategoritë</span>
                        <span>›</span>
                    </a>
                    <a href="users.php" class="nav-btn">
                        <span class="nav-btn-left">👥 Përdoruesit</span>
                    </a>
                <?php endif; ?>
                <a href="history.php" class="nav-btn">
                    <span class="nav-btn-left">🕒 Historiku</span>
                </a>
                <a href="settings.php" class="nav-btn">
                    <span class="nav-btn-left">⚙️ Cilësimet</span>
                </a>
                <?php if ($userRole === "admin"): ?>
                    <a href="admin_dashboard.php?page=reports" class="nav-btn">
                        <span class="nav-btn-left">📊 Raportet</span>
                    </a>
                <?php endif; ?>
            </nav>
        </div>

        <a href="logout.php" class="logout-link">↪ Dil nga llogaria</a>
    </aside>

    <main class="main-area">
        <div class="upload-card">
            <div class="card-header-bar">
                <div class="card-title-group">
                    <span class="title-icon-glow">☁️</span>
                    <h1>Dokumentet</h1>
                </div>
                <a href="documents.php" class="back-list-link">← Kthehu te lista</a>
            </div>

            <?php if ($msg !== ""): ?>
                <div class="alert-ok">
                    <?= htmlspecialchars($msg) ?> — <a href="documents.php" style="text-decoration:underline;">Shiko te lista</a>
                </div>
            <?php endif; ?>
            <?php if ($err !== ""): ?>
                <div class="alert-err"><?= htmlspecialchars($err) ?></div>
            <?php endif; ?>

            <form method="POST" action="upload_document.php" enctype="multipart/form-data" id="uploadForm">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">

                <div class="dropzone-box" id="dropzoneBox" onclick="document.getElementById('docFileInput').click()">
                    <div class="cloud-upload-badge">↑</div>
                    <div class="dz-main-text">Tërhiq dokumentet këtu</div>
                    <div class="dz-sub-text">ose kliko për të zgjedhur skedarët</div>
                    <div class="dz-formats">Formate të lejuara: PDF, DOC, DOCX, XLSX, JPG, PNG | Madhësia maksimale: 50MB</div>
                    <div class="picked-file-label" id="pickedFileLabel"></div>
                    <input type="file" id="docFileInput" name="doc_file" accept=".pdf,.doc,.docx,.xlsx,.jpg,.jpeg,.png" style="display:none;" onchange="handleFileChange(this)">
                </div>

                <div class="form-two-col" style="margin-top:14px;">
                    <div class="field-col">
                        <div class="field-group">
                            <label class="field-label" for="titulliInp">Emri i Dokumentit</label>
                            <input type="text" id="titulliInp" name="titulli" class="field-input" placeholder="Shkruani emrin..." value="<?= htmlspecialchars($_POST["titulli"] ?? "") ?>" required>
                        </div>

                        <div class="field-group">
                            <label class="field-label" for="pershkrimiInp">Përshkrimi (opsionale)</label>
                            <textarea id="pershkrimiInp" name="pershkrimi" class="field-textarea" placeholder="Përshkrim i shkurtër..."><?= htmlspecialchars($_POST["pershkrimi"] ?? "") ?></textarea>
                        </div>
                    </div>

                    <div class="field-col">
                        <div class="field-group">
                            <label class="field-label" for="kategoriaSel">Kategoria</label>
                            <select id="kategoriaSel" name="kategoria_id" class="field-select" required>
                                <option value="">Zgjidh kategorinë...</option>
                                <?php foreach ($kategorite as $k): ?>
                                    <option value="<?= (int)$k["id"] ?>" <?= ((int)($_POST["kategoria_id"] ?? 0) === (int)$k["id"]) ? "selected" : "" ?>>
                                        <?= htmlspecialchars($k["emri"]) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field-group">
                            <label class="field-label" for="permbajtjaInp">Përmbajtja (opsionale)</label>
                            <input type="text" id="permbajtjaInp" name="permbajtja" class="field-input" placeholder="Përmbajtja e shkurtër" value="<?= htmlspecialchars($_POST["permbajtja"] ?? "") ?>">
                        </div>

                        <div style="margin-top:2px;">
                            <button type="submit" class="btn-upload-submit">Ngarko Dokumentin →</button>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <aside class="right-info-col">
            <div class="benefits-box">
                <div class="benefit-item">
                    <span class="check-circle">✓</span>
                    <span>Sigurt &amp; i shpejtë</span>
                </div>
                <div class="benefit-item">
                    <span class="check-circle">✓</span>
                    <span>Klasifikim automatik</span>
                </div>
                <div class="benefit-item">
                    <span class="check-circle">✓</span>
                    <span>Ruajtje në cloud</span>
                </div>
            </div>

            <div class="right-3d-art">
                <svg viewBox="0 0 220 190" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <defs>
                        <radialGradient id="upPedGlow" cx="50%" cy="60%" r="50%">
                            <stop offset="0%" stop-color="#38bdf8" stop-opacity="0.92"/>
                            <stop offset="55%" stop-color="#a855f7" stop-opacity="0.32"/>
                            <stop offset="100%" stop-color="#2563eb" stop-opacity="0"/>
                        </radialGradient>
                        <linearGradient id="upCardGrad" x1="0" y1="0" x2="1" y2="1">
                            <stop offset="0%" stop-color="#bae6fd"/>
                            <stop offset="55%" stop-color="#38bdf8"/>
                            <stop offset="100%" stop-color="#2563eb"/>
                        </linearGradient>
                    </defs>

                    <ellipse cx="115" cy="158" rx="88" ry="22" fill="url(#upPedGlow)"/>
                    <ellipse cx="115" cy="154" rx="60" ry="14" fill="#0b1e68" stroke="#bae6fd" stroke-width="2.2"/>

                    <rect x="62" y="40" width="68" height="88" rx="9" fill="#1d4ed8" fill-opacity="0.75" stroke="#bae6fd" stroke-width="2"/>
                    <line x1="75" y1="60" x2="113" y2="60" stroke="#e0f2fe" stroke-width="3.2" stroke-linecap="round"/>
                    <line x1="75" y1="75" x2="105" y2="75" stroke="#93c5fd" stroke-width="2.6" stroke-linecap="round"/>

                    <rect x="92" y="54" width="74" height="94" rx="10" fill="url(#upCardGrad)" fill-opacity="0.9" stroke="#ffffff" stroke-width="2.2"/>
                    <line x1="107" y1="76" x2="150" y2="76" stroke="#ffffff" stroke-width="3.4" stroke-linecap="round"/>
                    <line x1="107" y1="92" x2="140" y2="92" stroke="#e0f2fe" stroke-width="2.8" stroke-linecap="round"/>

                    <path d="M168 102L195 113V136C195 153 182 164 168 170C154 164 141 153 141 136V113L168 102Z"
                          fill="#0f297a" stroke="#e0f2fe" stroke-width="2.5"/>
                    <path d="M158 135L165 142L179 127" stroke="#34d399" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </div>
        </aside>
    </main>
</div>

<script>
    const dz = document.getElementById("dropzoneBox");
    const fileInp = document.getElementById("docFileInput");
    const pickedLbl = document.getElementById("pickedFileLabel");
    const titleInp = document.getElementById("titulliInp");

    function handleFileChange(input) {
        const f = input.files && input.files[0];
        if (!f) {
            pickedLbl.textContent = "";
            return;
        }
        const sizeMb = (f.size / (1024 * 1024)).toFixed(2);
        pickedLbl.textContent = "Skedari i zgjedhur: " + f.name + " (" + sizeMb + " MB)";
        if (titleInp && titleInp.value.trim() === "") {
            titleInp.value = f.name.replace(/\.[^/.]+$/, "");
        }
    }

    if (dz && fileInp) {
        ["dragenter", "dragover"].forEach(ev => {
            dz.addEventListener(ev, e => {
                e.preventDefault();
                dz.classList.add("dragover");
            });
        });
        ["dragleave", "drop"].forEach(ev => {
            dz.addEventListener(ev, e => {
                e.preventDefault();
                dz.classList.remove("dragover");
            });
        });
        dz.addEventListener("drop", e => {
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                fileInp.files = e.dataTransfer.files;
                handleFileChange(fileInp);
            }
        });
    }
</script>
</body>
</html>