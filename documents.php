<?php
// documents.php
require_once "auth_guard.php";
require_login();

$csrf = ensure_csrf_token();
$userId = (int)($_SESSION["user_id"] ?? 0);
$userName = (string)($_SESSION["full_name"] ?? $_SESSION["user_name"] ?? "Përdorues");
$userRole = current_user_role();
$dashUrl = ($userRole === "admin") ? "admin_dashboard.php?page=dashboard" : "user_dashboard.php";

$userInitials = "";
$nameParts = preg_split('/\s+/u', trim($userName)) ?: [];
foreach (array_slice($nameParts, 0, 2) as $part) {
    if ($part !== "") {
        $ch = function_exists("mb_substr") ? mb_substr($part, 0, 1, "UTF-8") : substr($part, 0, 1);
        $userInitials .= function_exists("mb_strtoupper") ? mb_strtoupper($ch, "UTF-8") : strtoupper($ch);
    }
}
if ($userInitials === "") {
    $userInitials = "DA";
}

$msg = "";
$err = "";

$kategorite = [];
try {
    $kategorite = $conn->query("SELECT id, emri, kodi FROM kategorite ORDER BY emri ASC")->fetchAll();
} catch (Throwable $e) {
    $err = "Nuk u arrit të ngarkohen kategoritë nga databaza.";
}

$selectedCatId = (int)($_POST["kategoria_id"] ?? 0);
if ($selectedCatId <= 0 && isset($_GET["category"])) {
    $catParam = trim((string)$_GET["category"]);
    foreach ($kategorite as $kRow) {
        if (strcasecmp((string)($kRow["emri"] ?? ""), $catParam) === 0 || strcasecmp((string)($kRow["kodi"] ?? ""), $catParam) === 0) {
            $selectedCatId = (int)$kRow["id"];
            break;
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
$pathCol = in_array("file_path", $docCols, true)
    ? "file_path"
    : (in_array("foto_path", $docCols, true) ? "foto_path" : "file_path");

$isValidOfficeZip = static function (string $tmpFile, string $ext): bool {
    if (!class_exists("ZipArchive")) {
        return true;
    }
    $zip = new ZipArchive();
    if ($zip->open($tmpFile) !== true) {
        return false;
    }
    $ok = false;
    if ($ext === "docx") {
        $ok = ($zip->locateName("word/document.xml") !== false);
    } elseif ($ext === "xlsx") {
        $ok = ($zip->locateName("xl/workbook.xml") !== false);
    }
    $zip->close();
    return $ok;
};

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token($_POST["csrf_token"] ?? null)) {
        $err = "Token i pavlefshëm sigurie (CSRF). Rifreskoni faqen.";
    } else {
        $titulli = trim((string)($_POST["titulli"] ?? ""));
        $kategoriaId = (int)($_POST["kategoria_id"] ?? 0);
        $selectedCatId = $kategoriaId;
        $pershkrimi = trim((string)($_POST["pershkrimi"] ?? ""));
        $permbajtja = trim((string)($_POST["permbajtja"] ?? ""));

        $pershkrimiFinal = $pershkrimi;
        if ($permbajtja !== "") {
            $pershkrimiFinal = ($pershkrimiFinal !== "" ? $pershkrimiFinal . "\n\n" : "") . "Përmbajtja: " . $permbajtja;
        }

        $fileErr = (int)($_FILES["doc_file"]["error"] ?? UPLOAD_ERR_NO_FILE);
        $fileSize = (int)($_FILES["doc_file"]["size"] ?? 0);

        if (!isset($_FILES["doc_file"]) || $fileErr === UPLOAD_ERR_NO_FILE) {
            $err = "Ju lutem zgjidhni ose tërhiqni një skedar për ngarkim.";
        } elseif ($fileErr !== UPLOAD_ERR_OK) {
            $err = "Ndodhi një gabim gjatë ngarkimit të skedarit.";
        } elseif ($fileSize <= 0) {
            $err = "Skedari i zgjedhur është bosh.";
        } elseif ($fileSize > 50 * 1024 * 1024) {
            $err = "Madhësia maksimale e lejuar është 50MB.";
        } else {
            $origName = (string)($_FILES["doc_file"]["name"] ?? "");
            $tmpName = (string)($_FILES["doc_file"]["tmp_name"] ?? "");
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

            $allowedMimeByExt = [
                "pdf"  => ["application/pdf"],
                "doc"  => ["application/msword", "application/x-msi"],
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

            if ($mimeOk && ($ext === "docx" || $ext === "xlsx") && is_file($tmpName)) {
                $mimeOk = $isValidOfficeZip($tmpName, $ext);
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
                    try {
                        $storedPath = "uploads/" . $safeName;
                        $nrProt = "DOK-" . date("Y") . "-" . random_int(1000, 9999);
                        $chk = $conn->prepare("SELECT id FROM dokumentet WHERE numri_protokollit = :nr LIMIT 1");
                        $chk->execute([":nr" => $nrProt]);
                        if ($chk->fetch()) {
                            $nrProt .= "-" . random_int(10, 99);
                        }

                        $ins = $conn->prepare(
                            "INSERT INTO dokumentet (titulli, numri_protokollit, kategoria_id, owner_id, statusi, versioni, pershkrimi, {$pathCol})
                             VALUES (:tit, :nr, :kat, :own, 'Aktiv', 'v1.0', :persh, :fp)"
                        );
                        $ins->execute([
                            ":tit" => $titulli,
                            ":nr" => $nrProt,
                            ":kat" => $kategoriaId,
                            ":own" => $userId,
                            ":persh" => $pershkrimiFinal !== "" ? $pershkrimiFinal : null,
                            ":fp" => $storedPath,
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
                        $selectedCatId = 0;
                        $_POST["titulli"] = "";
                        $_POST["pershkrimi"] = "";
                        $_POST["permbajtja"] = "";
                    } catch (Throwable $e) {
                        @unlink($targetFull);
                        $err = "Ndodhi një gabim gjatë regjistrimit të dokumentit në bazën e të dhënave.";
                    }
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
                radial-gradient(ellipse 46% 72% at 0% 42%, rgba(34, 211, 238, 0.66) 0%, transparent 72%),
                radial-gradient(ellipse 52% 76% at 96% 76%, rgba(168, 85, 247, 0.66) 0%, rgba(37, 99, 235, 0.28) 55%, transparent 80%),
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
            border: 1.5px solid rgba(125, 211, 252, 0.9);
            box-shadow:
                0 24px 64px rgba(2, 6, 23, 0.92),
                0 0 42px rgba(34, 211, 238, 0.52),
                0 0 58px rgba(168, 85, 247, 0.38);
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
            margin-bottom: 16px;
        }

        .side-logo svg {
            filter: drop-shadow(0 0 16px rgba(56, 189, 248, 0.92));
        }

        .side-logo-title {
            font-size: 1.45rem;
            font-weight: 800;
            margin-top: 4px;
            background: linear-gradient(95deg, #ffffff 0%, #67e8f9 52%, #e9d5ff 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            filter: drop-shadow(0 0 12px rgba(56, 189, 248, 0.4));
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
            transition: all 0.16s ease;
        }

        .nav-btn:hover {
            background: rgba(56, 189, 248, 0.18);
            color: #ffffff;
            transform: translateX(3px);
        }

        .nav-btn.active {
            background: linear-gradient(90deg, #06b6d4 0%, #2563eb 52%, #7c3aed 100%);
            border: 1.2px solid rgba(224, 242, 254, 0.95);
            color: #ffffff;
            font-weight: 700;
            box-shadow: 0 0 24px rgba(34, 211, 238, 0.72), inset 0 0 10px rgba(255, 255, 255, 0.24);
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
        }

        .main-area {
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
            padding: 18px 22px 24px;
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .top-bar {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 14px;
        }

        .profile-pill {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 5px 12px 5px 6px;
            border-radius: 999px;
            background: rgba(11, 24, 78, 0.78);
            border: 1.2px solid rgba(125, 211, 252, 0.58);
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

        .page-frame-card {
            position: relative;
            background:
                radial-gradient(circle at 86% 14%, rgba(168, 85, 247, 0.24), transparent 46%),
                radial-gradient(circle at 14% 88%, rgba(34, 211, 238, 0.22), transparent 52%),
                linear-gradient(150deg, rgba(13, 30, 92, 0.92) 0%, rgba(7, 15, 52, 0.96) 100%);
            border: 1.6px solid rgba(125, 211, 252, 0.88);
            border-radius: 18px;
            padding: 18px 22px 22px;
            box-shadow:
                0 18px 44px rgba(2, 6, 23, 0.76),
                0 0 30px rgba(34, 211, 238, 0.28),
                inset 0 0 18px rgba(56, 189, 248, 0.16);
        }

        .upload-split {
            display: grid;
            grid-template-columns: 1fr 252px;
            gap: 18px;
            align-items: stretch;
            margin-top: 14px;
        }

        .card-header-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 11px;
            border-bottom: 1px solid rgba(125, 211, 252, 0.28);
        }

        .card-title-group {
            display: flex;
            align-items: center;
            gap: 11px;
        }

        .title-icon-glow {
            width: 36px;
            height: 36px;
            border-radius: 11px;
            background: linear-gradient(135deg, rgba(34, 211, 238, 0.32), rgba(168, 85, 247, 0.34));
            border: 1.2px solid rgba(186, 230, 253, 0.85);
            display: grid;
            place-items: center;
            font-size: 1.15rem;
            box-shadow: 0 0 16px rgba(34, 211, 238, 0.45);
        }

        .card-title-group h1 {
            font-size: 1.42rem;
            font-weight: 900;
            background: linear-gradient(90deg, #ffffff 0%, #7dd3fc 55%, #e9d5ff 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            filter: drop-shadow(0 0 12px rgba(56, 189, 248, 0.35));
        }

        .back-list-link {
            font-size: 0.84rem;
            font-weight: 700;
            color: #e0f2fe;
            padding: 6px 13px;
            border-radius: 999px;
            border: 1.2px solid rgba(125, 211, 252, 0.58);
            background: rgba(15, 29, 86, 0.75);
            box-shadow: 0 0 14px rgba(56, 189, 248, 0.22);
            transition: all 0.16s ease;
        }

        .back-list-link:hover {
            border-color: #ffffff;
            box-shadow: 0 0 18px rgba(56, 189, 248, 0.42);
        }

        .dropzone-box {
            position: relative;
            border: 2px dashed rgba(103, 232, 249, 0.9);
            background:
                radial-gradient(circle at 50% 30%, rgba(34, 211, 238, 0.32) 0%, transparent 65%),
                radial-gradient(circle at 85% 80%, rgba(168, 85, 247, 0.24) 0%, transparent 65%),
                rgba(8, 19, 64, 0.82);
            border-radius: 17px;
            padding: 24px 18px;
            text-align: center;
            cursor: pointer;
            box-shadow: inset 0 0 24px rgba(34, 211, 238, 0.14), 0 0 24px rgba(34, 211, 238, 0.18);
            transition: all 0.2s ease;
        }

        .dropzone-box:hover, .dropzone-box.dragover {
            border-color: #ffffff;
            transform: translateY(-2px);
            background:
                radial-gradient(circle at 50% 30%, rgba(34, 211, 238, 0.42) 0%, transparent 68%),
                radial-gradient(circle at 85% 80%, rgba(168, 85, 247, 0.32) 0%, transparent 68%),
                rgba(14, 31, 94, 0.92);
            box-shadow: inset 0 0 28px rgba(34, 211, 238, 0.24), 0 0 32px rgba(34, 211, 238, 0.36);
        }

        .cloud-upload-badge {
            width: 54px;
            height: 44px;
            margin: 0 auto 10px;
            border-radius: 13px;
            background: linear-gradient(135deg, #06b6d4 0%, #2563eb 52%, #a855f7 100%);
            border: 1.5px solid rgba(224, 242, 254, 0.98);
            display: grid;
            place-items: center;
            color: #ffffff;
            font-size: 1.25rem;
            font-weight: 900;
            box-shadow: 0 0 22px rgba(34, 211, 238, 0.72), 0 0 28px rgba(168, 85, 247, 0.45);
        }

        .dz-main-text { font-size: 1.02rem; font-weight: 800; color: #ffffff; text-shadow: 0 0 10px rgba(125, 211, 252, 0.35); }
        .dz-sub-text { font-size: 0.84rem; color: #e2e8f0; margin-top: 2px; }
        .dz-formats { font-size: 0.74rem; color: #bae6fd; margin-top: 7px; }
        .picked-file-label { margin-top: 9px; font-size: 0.84rem; font-weight: 800; color: #6ee7b7; text-shadow: 0 0 10px rgba(52, 211, 153, 0.45); }

        .form-two-col {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
            margin-top: 15px;
        }

        .field-col { display: flex; flex-direction: column; gap: 11px; }
        .field-group { display: flex; flex-direction: column; gap: 5px; }
        .field-label { font-size: 0.82rem; font-weight: 700; color: #e0f2fe; }

        .field-input, .field-select, .field-textarea {
            width: 100%;
            border-radius: 11px;
            border: 1.3px solid rgba(125, 211, 252, 0.58);
            background: rgba(6, 14, 46, 0.92);
            color: #ffffff;
            font-size: 0.86rem;
            font-family: inherit;
            outline: none;
            transition: border-color 0.16s ease, box-shadow 0.16s ease;
        }

        .field-input:focus, .field-select:focus, .field-textarea:focus {
            border-color: #7dd3fc;
            box-shadow: 0 0 16px rgba(34, 211, 238, 0.38);
        }

        .field-input, .field-select { height: 40px; padding: 0 12px; }
        .field-textarea { height: 82px; padding: 9px 12px; resize: none; }

        .btn-upload-submit {
            width: 100%;
            height: 43px;
            border-radius: 12px;
            border: 1.4px solid rgba(224, 242, 254, 0.98);
            background: linear-gradient(90deg, #06b6d4 0%, #2563eb 48%, #8b5cf6 100%);
            color: #ffffff;
            font-size: 0.92rem;
            font-weight: 800;
            cursor: pointer;
            box-shadow: 0 0 24px rgba(34, 211, 238, 0.62), 0 0 32px rgba(139, 92, 246, 0.42);
            transition: transform 0.16s ease, filter 0.16s ease, box-shadow 0.16s ease;
        }

        .btn-upload-submit:hover {
            transform: translateY(-2px);
            filter: brightness(1.1);
            box-shadow: 0 0 30px rgba(34, 211, 238, 0.82), 0 0 40px rgba(139, 92, 246, 0.58);
        }

        .right-info-col {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 12px;
        }

        .benefits-box {
            background: linear-gradient(155deg, rgba(12, 28, 86, 0.88), rgba(7, 15, 50, 0.95));
            border: 1.3px solid rgba(125, 211, 252, 0.68);
            border-radius: 16px;
            padding: 14px;
            display: flex;
            flex-direction: column;
            gap: 11px;
            box-shadow: 0 10px 24px rgba(2, 6, 23, 0.5), 0 0 18px rgba(34, 211, 238, 0.18);
        }

        .benefit-item { display: flex; align-items: center; gap: 9px; font-size: 0.85rem; font-weight: 700; }

        .check-circle {
            width: 22px;
            height: 22px;
            border-radius: 50%;
            background: rgba(16, 185, 129, 0.25);
            border: 1.5px solid #34d399;
            color: #6ee7b7;
            display: grid;
            place-items: center;
            font-size: 0.75rem;
            font-weight: 800;
            box-shadow: 0 0 10px rgba(52, 211, 153, 0.35);
        }

        .right-3d-art {
            background:
                radial-gradient(circle at 50% 45%, rgba(34, 211, 238, 0.22), transparent 68%),
                linear-gradient(155deg, rgba(12, 28, 86, 0.88), rgba(7, 15, 50, 0.95));
            border: 1.3px solid rgba(125, 211, 252, 0.68);
            border-radius: 16px;
            padding: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 10px 24px rgba(2, 6, 23, 0.5), 0 0 22px rgba(168, 85, 247, 0.22);
        }

        .right-3d-art svg {
            width: 100%;
            max-height: 178px;
            filter: drop-shadow(0 0 14px rgba(56, 189, 248, 0.38));
        }

        .alert-ok {
            background: rgba(16, 185, 129, 0.22);
            border: 1.2px solid rgba(52, 211, 153, 0.78);
            color: #a7f3d0;
            padding: 10px 14px;
            border-radius: 11px;
            font-size: 0.85rem;
            font-weight: 600;
            margin-top: 10px;
            box-shadow: 0 0 16px rgba(52, 211, 153, 0.22);
        }

        .alert-err {
            background: rgba(239, 68, 68, 0.22);
            border: 1.2px solid rgba(248, 113, 113, 0.78);
            color: #fecaca;
            padding: 10px 14px;
            border-radius: 11px;
            font-size: 0.85rem;
            font-weight: 600;
            margin-top: 10px;
            box-shadow: 0 0 16px rgba(248, 113, 113, 0.22);
        }

        @media (max-width: 1040px) {
            .upload-split { grid-template-columns: 1fr; }
            .form-two-col { grid-template-columns: 1fr; }
        }

        @media (max-width: 820px) {
            .app-shell { grid-template-columns: 1fr; }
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
                <a href="<?= htmlspecialchars($dashUrl) ?>" class="nav-btn"><span class="nav-btn-left">🏠 Dashboard</span></a>
                <a href="documents.php" class="nav-btn active"><span class="nav-btn-left">📄 Dokumentet</span><span>⌄</span></a>
                <a href="archive.php" class="nav-btn"><span class="nav-btn-left">🗂️ Arkiva Digjitale</span></a>
                <?php if ($userRole === "admin"): ?>
                    <a href="admin_dashboard.php?page=categories" class="nav-btn"><span class="nav-btn-left">📁 Kategoritë</span><span>›</span></a>
                    <a href="users.php" class="nav-btn"><span class="nav-btn-left">👥 Përdoruesit</span></a>
                    <a href="history.php" class="nav-btn"><span class="nav-btn-left">🕒 Historiku</span></a>
                <?php endif; ?>
                <a href="settings.php" class="nav-btn"><span class="nav-btn-left">⚙️ Cilësimet</span></a>
                <?php if ($userRole === "admin"): ?>
                    <a href="admin_dashboard.php?page=reports" class="nav-btn"><span class="nav-btn-left">📊 Raportet</span></a>
                <?php endif; ?>
            </nav>
        </div>

        <a href="logout.php" class="logout-link">↪ Dil nga llogaria</a>
    </aside>

    <main class="main-area">
        <header class="top-bar">
            <a href="settings.php" class="profile-pill">
                <div class="profile-circle"><?= htmlspecialchars($userInitials) ?></div>
                <div>
                    <div style="font-size:0.84rem; font-weight:700; line-height:1.15;"><?= htmlspecialchars($userName) ?></div>
                    <div style="font-size:0.72rem; color:#94a3b8; line-height:1.15;"><?= $userRole === "admin" ? "Admin" : "Përdorues" ?></div>
                </div>
            </a>
        </header>

        <div class="page-frame-card">
            <div class="card-header-bar">
                <div class="card-title-group">
                    <span class="title-icon-glow">☁️</span>
                    <h1>Ngarko Dokument</h1>
                </div>
                <a href="archive.php" class="back-list-link">← Kthehu te arkiva</a>
            </div>

            <?php if ($msg !== ""): ?><div class="alert-ok"><?= htmlspecialchars($msg) ?> — <a href="archive.php" style="text-decoration:underline;">Shiko në arkivë</a></div><?php endif; ?>
            <?php if ($err !== ""): ?><div class="alert-err"><?= htmlspecialchars($err) ?></div><?php endif; ?>

            <div class="upload-split">
                <form method="POST" action="documents.php" enctype="multipart/form-data" id="uploadForm">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                    <div class="dropzone-box" id="dropzoneBox" onclick="document.getElementById('docFileInput').click()">
                        <div class="cloud-upload-badge">↑</div>
                        <div class="dz-main-text">Tërhiq dokumentet këtu</div>
                        <div class="dz-sub-text">ose kliko për të zgjedhur skedarët</div>
                        <div class="dz-formats">Formate të lejuara: PDF, DOC, DOCX, XLSX, JPG, PNG | Madhësia maksimale: 50MB</div>
                        <div class="picked-file-label" id="pickedFileLabel"></div>
                        <input type="file" id="docFileInput" name="doc_file" accept=".pdf,.doc,.docx,.xlsx,.jpg,.jpeg,.png" style="display:none;" onchange="handleFileChange(this)">
                    </div>

                    <div class="form-two-col">
                        <div class="field-col">
                            <div class="field-group">
                                <label class="field-label" for="titulliInp">Emri i Dokumentit</label>
                                <input type="text" id="titulliInp" name="titulli" class="field-input" placeholder="Shkruani emrin..." value="<?= htmlspecialchars((string)($_POST["titulli"] ?? "")) ?>" required>
                            </div>
                            <div class="field-group">
                                <label class="field-label" for="pershkrimiInp">Përshkrimi (opsionale)</label>
                                <textarea id="pershkrimiInp" name="pershkrimi" class="field-textarea" placeholder="Përshkrim i shkurtër..."><?= htmlspecialchars((string)($_POST["pershkrimi"] ?? "")) ?></textarea>
                            </div>
                        </div>
                        <div class="field-col">
                            <div class="field-group">
                                <label class="field-label" for="kategoriaSel">Kategoria</label>
                                <select id="kategoriaSel" name="kategoria_id" class="field-select" required>
                                    <option value="">Zgjidh kategorinë...</option>
                                    <?php foreach ($kategorite as $k): ?>
                                        <option value="<?= (int)$k["id"] ?>" <?= ($selectedCatId === (int)$k["id"]) ? "selected" : "" ?>>
                                            <?= htmlspecialchars((string)$k["emri"]) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field-group">
                                <label class="field-label" for="permbajtjaInp">Përmbajtja (opsionale)</label>
                                <input type="text" id="permbajtjaInp" name="permbajtja" class="field-input" placeholder="Përmbajtja e shkurtër" value="<?= htmlspecialchars((string)($_POST["permbajtja"] ?? "")) ?>">
                            </div>
                            <div>
                                <button type="submit" class="btn-upload-submit">Ngarko Dokumentin →</button>
                            </div>
                        </div>
                    </div>
                </form>

                <aside class="right-info-col">
                    <div class="benefits-box">
                        <div class="benefit-item"><span class="check-circle">✓</span><span>Sigurt &amp; i shpejtë</span></div>
                        <div class="benefit-item"><span class="check-circle">✓</span><span>Klasifikim automatik</span></div>
                        <div class="benefit-item"><span class="check-circle">✓</span><span>Ruajtje në cloud</span></div>
                    </div>
                    <div class="right-3d-art">
                        <svg viewBox="0 0 220 190" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <ellipse cx="115" cy="158" rx="88" ry="22" fill="#38bdf8" fill-opacity="0.32"/>
                            <rect x="74" y="42" width="76" height="98" rx="10" fill="#1d4ed8" fill-opacity="0.86" stroke="#bae6fd" stroke-width="2.4"/>
                            <path d="M168 102L195 113V136C195 153 182 164 168 170C154 164 141 153 141 136V113L168 102Z" fill="#0f297a" stroke="#e0f2fe" stroke-width="2.6"/>
                            <path d="M158 135L165 142L179 127" stroke="#34d399" stroke-width="3.8" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </div>
                </aside>
            </div>
        </div>
    </main>
</div>
<script>
    const dz = document.getElementById("dropzoneBox"), fileInp = document.getElementById("docFileInput"),
          pickedLbl = document.getElementById("pickedFileLabel"), titleInp = document.getElementById("titulliInp");
    function handleFileChange(input) {
        const f = input.files && input.files[0];
        if (!f) { pickedLbl.textContent = ""; return; }
        pickedLbl.textContent = "Skedari i zgjedhur: " + f.name + " (" + (f.size / (1024 * 1024)).toFixed(2) + " MB)";
        if (titleInp && titleInp.value.trim() === "") titleInp.value = f.name.replace(/\.[^/.]+$/, "");
    }
    if (dz && fileInp) {
        ["dragenter", "dragover"].forEach(ev => dz.addEventListener(ev, e => { e.preventDefault(); dz.classList.add("dragover"); }));
        ["dragleave", "drop"].forEach(ev => dz.addEventListener(ev, e => { e.preventDefault(); dz.classList.remove("dragover"); }));
        dz.addEventListener("drop", e => { if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) { fileInp.files = e.dataTransfer.files; handleFileChange(fileInp); } });
    }
</script>
</body>
</html>