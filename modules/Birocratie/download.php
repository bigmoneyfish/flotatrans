<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$isAdmin = ($_SESSION['user']['role'] === 'admin');

$id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("
    SELECT fisier, nume, doar_admin 
    FROM birocratie_documente 
    WHERE id=? LIMIT 1
");
$stmt->bind_param("i", $id);
$stmt->execute();
$doc = $stmt->get_result()->fetch_assoc();

if (!$doc) {
    die("Document inexistent.");
}

// Restricție acces doar-admin
if ($doc['doar_admin'] && !$isAdmin) {
    die("Nu ai dreptul să accesezi acest document.");
}

$fullPath = $_SERVER['DOCUMENT_ROOT'] . $doc['fisier'];

if (!is_file($fullPath)) {
    die("Fișierul nu a fost găsit pe server.");
}

$filename = basename($fullPath);

header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="'.$filename.'"');
header('Expires: 0');
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Content-Length: ' . filesize($fullPath));

readfile($fullPath);
exit;
