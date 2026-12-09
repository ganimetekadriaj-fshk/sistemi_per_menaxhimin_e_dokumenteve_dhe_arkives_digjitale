<?php
// archive_document.php
require_once "auth_guard.php";
require_login();

if (current_user_role() !== "admin") {
    http_response_code(403);
    exit("Nuk keni të drejtë për këtë veprim.");
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: katalogu.php");
    exit;
}

if (!verify_csrf_token($_POST["csrf_token"] ?? null)) {
    header("Location: katalogu.php?err=csrf");
    exit;
}

$docId = filter_input(INPUT_POST, "document_id", FILTER_VALIDATE_INT);
$komenti = trim((string)($_POST["komenti_arkives"] ?? ""));

if (!$docId || $docId <= 0) {
    header("Location: katalogu.php?err=invalid_id");
    exit;
}

try {
    $stmt = $conn->prepare("SELECT id, titulli, numri_protokollit FROM dokumentet WHERE id = :id LIMIT 1");
    $stmt->execute([":id" => $docId]);
    $doc = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$doc) {
        header("Location: katalogu.php?err=not_found");
        exit;
    }

    $upd = $conn->prepare(
        "UPDATE dokumentet
         SET statusi = 'I arkivuar', komenti_arkives = :kom
         WHERE id = :id"
    );
    $upd->execute([
        ":kom" => ($komenti !== "" ? $komenti : null),
        ":id" => $docId,
    ]);

    try {
        $uid = (int)($_SESSION["user_id"] ?? 0);
        $titulli = (string)($doc["titulli"] ?? "");
        $nrProt = (string)($doc["numri_protokollit"] ?? "");
        $hist = $conn->prepare(
            "INSERT INTO historiku (user_id, veprimi, detajet)
             VALUES (:uid, 'Arkivim dokumenti', :det)"
        );
        $hist->execute([
            ":uid" => $uid,
            ":det" => "Arkivoi dokumentin '{$titulli}' ({$nrProt})",
        ]);
    } catch (Throwable $e) {
        // Injorohet nëse tabela historiku ka struktura të tjera
    }

    header("Location: katalogu.php?archived=1");
    exit;
} catch (Throwable $e) {
    header("Location: katalogu.php?err=archive_failed");
    exit;
}