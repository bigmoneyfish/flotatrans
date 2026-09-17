<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";

$role = strtolower(trim($_SESSION['user']['role'] ?? ''));
if (!in_array($role, ['admin', 'secretara'], true)) {
    header("Location: /flotatrans/public/no_access.php");
    exit();
}

$id = $_GET['id'] ?? 0;
$angajat_id = $_GET['angajat_id'] ?? 0;

if (!$id || !$angajat_id) {
    die("Parametri lipsă.");
}

// Verificăm existența documentului
$stmt = $conn->prepare("
    SELECT id, cale, nume_fisier 
    FROM angajati_documente 
    WHERE id = ? AND angajat_id = ?
    LIMIT 1
");
$stmt->bind_param("ii", $id, $angajat_id);
$stmt->execute();
$doc = $stmt->get_result()->fetch_assoc();

if (!$doc) {
    die("Documentul nu există.");
}

// Ștergere fișier fizic
$filePath = "../../" . $doc['cale'];
if (file_exists($filePath)) {
    unlink($filePath);
}

// Ștergere din DB
$stmt = $conn->prepare("DELETE FROM angajati_documente WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();

addLog(
    $conn,
    "Document angajat șters",
    "Angajat ID: $angajat_id, Document: " . $doc['nume_fisier']
);

header("Location: /flotatrans/Angajati/view.php?id=" . $angajat_id . "&tab=documente&deleted=1");
exit();
