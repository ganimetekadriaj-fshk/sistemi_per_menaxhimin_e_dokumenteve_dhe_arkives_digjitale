<?php
// delete_document.php
require_once "auth_guard.php";
require_login();

// 1. Vetëm admini mund ta fshijë dokumentin
if (current_user_role() !== "admin") {
    http_response_code(403);
    exit("Nuk keni të drejtë për këtë veprim.");
}

// 2. Pranohet vetëm kërkesë POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: katalogu.php");
    exit;
}

// 3. Kontrollo CSRF token-in
if (!verify_csrf_token($_POST["csrf_token"] ?? null)) {
    header("Location: katalogu.php?err=csrf");
    exit;
}

// 4. Valido ID-në e dokumentit
$docId = filter_input(INPUT_POST, "document_id", FILTER_VALIDATE_INT);
if (!$docId || $docId <= 0) {
    header("Location: katalogu.php?err=invalid_id");
    exit;
}

try {
    // Gjej kolonën e rrugës së skedarit (file_path ose foto_path)
    $docCols = [];
    foreach ($conn->query("SHOW COLUMNS FROM dokumentet")->fetchAll() as $c) {
        $f = (string)($c["Field"] ?? $c["field"] ?? "");
        if ($f !== "") {
            $docCols[] = $f;
        }
    }
    $pathCol = in_array("file_path", $docCols, true)
        ? "file_path"
        : (in_array("foto_path", $docCols, true) ? "foto_path" : "foto_path");

    // 5. Merr të dhënat e dokumentit përpara fshirjes
    $stmt = $conn->prepare("SELECT id, titulli, numri_protokollit, {$pathCol} AS fpath FROM dokumentet WHERE id = :id LIMIT 1");
    $stmt->execute([":id" => $docId]);
    $doc = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$doc) {
        header("Location: katalogu.php?err=not_found");
        exit;
    }

    // 6. Fshi rreshtin nga tabela 'dokumentet'
    $del = $conn->prepare("DELETE FROM dokumentet WHERE id = :id");
    $del->execute([":id" => $docId]);

    // 7. Fshi skedarin fizik nga dosja uploads/ nëse ekziston
    if (!empty($doc["fpath"])) {
        $uploadsDir = realpath(__DIR__ . DIRECTORY_SEPARATOR . "uploads");
        $fileName = basename((string)$doc["fpath"]);
        $targetFile = $uploadsDir ? realpath($uploadsDir . DIRECTORY_SEPARATOR . $fileName) : false;

        if (
            $uploadsDir &&
            $targetFile &&
            strpos($targetFile, $uploadsDir . DIRECTORY_SEPARATOR) === 0 &&
            is_file($targetFile)
        ) {
            @unlink($targetFile);
        }
    }

    // 8. Regjistro fshirjen te 'historiku' (nëse tabela ekziston)
    try {
        $userId = (int)($_SESSION["user_id"] ?? 0);
        $titulli = (string)($doc["titulli"] ?? "");
        $nrProt = (string)($doc["numri_protokollit"] ?? "");
        $hist = $conn->prepare(
            "INSERT INTO historiku (user_id, veprimi, detajet)
             VALUES (:uid, 'Fshirje dokumenti', :det)"
        );
        $hist->execute([
            ":uid" => $userId,
            ":det" => "Fshiu dokumentin '{$titulli}' ({$nrProt})",
        ]);
    } catch (Throwable $e) {
        // Injorohet nëse tabela historiku ka struktura të tjera
    }

    header("Location: katalogu.php?deleted=1");
    exit;
} catch (Throwable $e) {
    header("Location: katalogu.php?err=delete_failed");
    exit;
}