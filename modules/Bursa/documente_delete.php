<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

$isAdmin = (($_SESSION['user']['role'] ?? '') === 'admin');
$userId  = (int)($_SESSION['user']['id'] ?? 0);

$bursa_id = (int)($_GET['id'] ?? 0);
$doc_id   = (int)($_GET['doc_id'] ?? 0);

if ($bursa_id <= 0 || $doc_id <= 0) {
    die("Parametri invalizi.");
}

$stmt = $conn->prepare("SELECT * FROM bursa_documente WHERE id = ? AND bursa_id = ? LIMIT 1");
$stmt->bind_param("ii", $doc_id, $bursa_id);
$stmt->execute();
$doc = $stmt->get_result()->fetch_assoc();

if (!$doc) {
    header("Location: /flotatrans/modules/Bursa/documente.php?id=" . $bursa_id);
    exit();
}

$uploadedBy = (int)($doc['uploaded_by'] ?? 0);
if (!$isAdmin && $uploadedBy !== $userId) {
    die("Nu ai dreptul să ștergi acest document.");
}

// șterge fișierul
$dirFs = __DIR__ . "/../../uploads/bursa_documente/" . $bursa_id;
$fileFs = $dirFs . "/" . ($doc['fisier'] ?? '');
if (is_file($fileFs)) {
    @unlink($fileFs);
}

// șterge înregistrarea
$del = $conn->prepare("DELETE FROM bursa_documente WHERE id = ? LIMIT 1");
$del->bind_param("i", $doc_id);
$del->execute();

// încearcă să șteargă folderul (dacă e gol)
if (is_dir($dirFs)) {
    $files = array_diff(scandir($dirFs), ['.','..']);
    if (empty($files)) {
        @rmdir($dirFs);
    }
}

addLog($conn, "Document sters bursa", "Bursa ID: $bursa_id, Doc ID: $doc_id");

header("Location: /flotatrans/modules/Bursa/documente.php?id=" . $bursa_id . "&deleted=1");
exit;
