<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";

$role = strtolower(trim($_SESSION['user']['role'] ?? ''));
if (!in_array($role, ['admin', 'secretara'], true)) {
    header("Location: /flotatrans/public/no_access.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die("Acces invalid.");
}

$angajat_id = $_POST['angajat_id'] ?? 0;

$tip_document = isset($_POST['tip_document']) ? trim($_POST['tip_document']) : '';
$data_expirare = isset($_POST['data_expirare']) ? trim($_POST['data_expirare']) : '';

$tipuriPermise = [
    'ci' => 'C.I.',
    'permis' => 'Permis',
    'card_tahograf' => 'Card tahograf',
    'atestat' => 'Atestat',
    'fisa_medicala' => 'Fișă medicală',
    'cazier' => 'Cazier'
];

if ($tip_document === '' || !array_key_exists($tip_document, $tipuriPermise)) {
    die("Tip document invalid.");
}

$dataExp = null;
if ($data_expirare !== '') {
    // validare simpla YYYY-MM-DD
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data_expirare)) {
        die("Data expirare invalidă.");
    }
    $dataExp = $data_expirare;
}

if (!$angajat_id) {
    die("ID angajat lipsă.");
}

// Verificăm dacă angajatul există
$stmt = $conn->prepare("SELECT id FROM angajati WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $angajat_id);
$stmt->execute();
$exists = $stmt->get_result()->fetch_assoc();

if (!$exists) {
    die("Angajatul nu există.");
}

// Verificare fișier
if (!isset($_FILES['document']) || $_FILES['document']['error'] !== UPLOAD_ERR_OK) {
    die("Eroare la încărcarea fișierului.");
}

// Structură upload
$uploadDir = "../../uploads/angajati/" . $angajat_id . "/";
$uploadUrl = "uploads/angajati/" . $angajat_id . "/";

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

$originalName = basename($_FILES['document']['name']);
$ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
$allowed = ['pdf','jpg','jpeg','png','doc','docx','xls','xlsx'];

if (!in_array($ext, $allowed)) {
    die("Format fișier nepermis.");
}

// Nume unic fișier
$newName = time() . "_" . preg_replace("/[^a-zA-Z0-9._-]/", "_", $originalName);
$targetPath = $uploadDir . $newName;

// Salvare fișier
if (!move_uploaded_file($_FILES['document']['tmp_name'], $targetPath)) {
    die("Nu s-a putut salva fișierul.");
}

// Salvare în DB
$stmt = $conn->prepare("
    INSERT INTO angajati_documente (angajat_id, tip_document, nume_fisier, cale, data_expirare)
    VALUES (?, ?, ?, ?, ?)
");
$fullPath = $uploadUrl . $newName;
$stmt->bind_param("issss", $angajat_id, $tip_document, $originalName, $fullPath, $dataExp);
$stmt->execute();

addLog($conn, "Document angajat încărcat", "Angajat ID: $angajat_id, Fișier: $originalName");

header("Location: /flotatrans/Angajati/view.php?id=" . $angajat_id . "&tab=documente&uploaded=1");
exit();
